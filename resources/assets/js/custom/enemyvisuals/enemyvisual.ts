import {c} from '../constants.ts';
import {DungeonMap} from '../dungeonmap.ts';
import {DeleteMapState} from '../mapstate/deletemapstate.ts';
import {EditMapState} from '../mapstate/editmapstate.ts';
import {EnemySelection} from '../mapstate/enemyselection/enemyselection.ts';
import {RaidMarkerSelectMapState} from '../mapstate/raidmarkerselectmapstate.ts';
import {Enemy} from '../models/enemy.ts';
import {KillZone} from '../models/killzone.ts';
import {MapObject} from '../models/mapobject.ts';
import {RouteOverlayRing} from '../routeoverlay/routeoverlayring.ts';
import type {RouteOverlayRingArc} from '../routeoverlay/routeoverlayring.ts';
import {Signalable, type SignalEvent} from '../signalable.ts';
import {getDistanceSquared, getEnemyMapObjectGroup, getHandlebarsDefaultVariables, removeStrayTooltips} from '../util.ts';
import {EnemyCanvasStyleProbe} from './canvas/enemycanvasstyleprobe.ts';
import type {EnemyCanvasSprite} from './canvas/enemycanvasspritecache.ts';
import type {EnemyPath, EnemyPathAppearance} from './canvas/enemypath.ts';
import type {EnemyVisualMain, EnemyVisualMainTemplateData} from './enemyvisualmain.ts';
import type {EnemyVisualModifier, EnemyVisualModifierTemplateData} from './modifiers/modifier.ts';

/** What map_enemy_visual_template takes; buildVisual() fills it in steps */
type EnemyVisualTemplateData = {
    root_classes: string;
    selection_classes_base: string;
    root_style?: string;
    outer_border?: string;
    route_overlay_ring_style?: string;
    margin?: number;
    modifiers?: EnemyVisualModifierTemplateData[];
} & Partial<EnemyVisualMainTemplateData>;

export class EnemyVisual extends Signalable {
    static SIGNALS = Object.freeze({
        ...Signalable.SIGNALS,
        CIRCLEMENU_OPEN: 'circlemenu:open',
        CIRCLEMENU_CLOSE: 'circlemenu:close',
        ENEMYVISUAL_BUILTVISUAL: 'enemyvisual:builtvisual',
    });

    declare map: DungeonMap;
    declare enemy: Enemy;
    declare layer: L.Marker;
    declare _highlighted: boolean;
    declare _managedBy: number;
    declare _divIcon: L.DivIcon | null;
    declare _modifiers: EnemyVisualModifier[];
    declare _$mainVisual: JQuery | null;
    declare _$mainVisualOuter: JQuery | null;
    declare _$mainVisualInner: JQuery | null;
    declare _$mainVisualParent: JQuery;
    declare visualType: string;
    declare mainVisual: EnemyVisualMain | null;
    declare cachedLayerPoint: L.Point | null;
    declare cachedRadius: number;
    declare _canvasClasses: {outer: string, inner: string, innerStyle: string};
    declare _canvasOpacity: number;
    declare _circleMenu: JQuery | null;
    declare _circleMenuClosing: boolean;
    declare _promotedToDom: boolean;
    declare _circleMenuDismissals: {keydown: (event: KeyboardEvent) => void, pointerdown: (event: PointerEvent) => void, zoomstart: () => void} | null;
    declare _forceBuildVisualOnShow: boolean;
    declare _hasRouteOverlayRing: boolean;

    constructor(map: DungeonMap, enemy: Enemy, layer: L.Marker) {
        super();
        console.assert(map instanceof DungeonMap, 'map was not a DungeonMap', map);
        console.assert(enemy instanceof Enemy, 'enemy was not an Enemy', enemy);
        console.assert(layer instanceof L.Layer, 'layer is not an L.Layer', layer);

        this.map = map;
        this.enemy = enemy;
        this.layer = layer;

        /** Override for showing fade or not **/
        this._highlighted = false;
        /** Used for managing mouse overs over our enemy pack. If one enemy is mouse overed, all are mouse overed */
        this._managedBy = this.enemy.id;

        this._divIcon = null;
        this._modifiers = [];
        this._$mainVisual = null;
        this._$mainVisualOuter = null;
        this._$mainVisualInner = null;

        this.visualType = '';
        this.mainVisual = null;

        this.cachedLayerPoint = null;
        this.cachedRadius = 0;

        this._canvasClasses = {outer: '', inner: '', innerStyle: ''};
        this._canvasOpacity = 1;

        this._circleMenu = null;
        // True for the entire 500ms fade-out queued by _cleanupCircleMenu(true) - the window in which
        // _circleMenu is still non-null (nothing else marks a menu that is on its way out rather than
        // open) but must not be treated as reopenable by buildVisual() (#3730).
        this._circleMenuClosing = false;
        // True while a canvas-drawn enemy is shown as its DOM marker for the circle menu
        this._promotedToDom = false;
        this._circleMenuDismissals = null;

        // Can be set to force the building of a visual when it's shown again
        this._forceBuildVisualOnShow = false;
        // Whether the DOM visual holds a route overlay ring, which refreshSize() keeps outside the border
        this._hasRouteOverlayRing = false;

        // Default visual (after modifiers!)
        this.setVisualType(getState().getEnemyDisplayType());

        let self = this;
        // Build and/or destroy the visual based on visibility
        this.enemy.register([MapObject.SIGNALS.SHOWN, MapObject.SIGNALS.HIDDEN], this, function (shownHiddenEvent) {
            if (shownHiddenEvent.data.visible && enemy.shouldBeVisible()) {
                if (self._divIcon === null || self._forceBuildVisualOnShow) {
                    self.buildVisual();
                } else {
                    self.refreshJQuerySelectors();
                    self.refreshSize();
                }
            } else {
                // When an object is hidden, its layer is removed from the parent, effectively rendering its display nil.
                // We don't need to do anything since if the visual is added again, we're going to re-create it anyways.
                // The circle menu is the exception: it lives inside that same (now removed) DOM, so nobody can close
                // it anymore, and RaidMarkerSelectMapState would stay active for the rest of the session - taking
                // enemy popups, the raid marker shortcut and (since #3703) every enemy tooltip with it. A floor
                // switch hides every enemy on the old floor, so this is not an edge case.
                self._cleanupCircleMenu(false);
            }
        });

        // Rebuild whenever these infrequently fired events are received (union covers all subclass state signals)
        this.enemy.register([Enemy.SIGNALS.OVERPULLED_CHANGED, Enemy.SIGNALS.OBSOLETE_CHANGED, Enemy.SIGNALS.KILLED_CHANGED, Enemy.SIGNALS.INCOMBAT_CHANGED, Enemy.SIGNALS.INCLUDED_CHANGED, Enemy.SIGNALS.EXCLUDED_CHANGED], this, function (changedEvent) {
            if (enemy.shouldBeVisible()) {
                self.buildVisual();
            }
        });

        // If it changed, refresh the entire visual
        this.enemy.register([Enemy.SIGNALS.ENEMY_SET_RAID_MARKER], this, function (raidMarkerChangedEvent) {
            self.buildVisual(false);
        });
        // Shift+right-click on the enemy (see Enemy#onLayerInit) opens the raid marker circle menu
        this.enemy.register(Enemy.SIGNALS.ENEMY_RAIDMARKER_CONTEXTMENU, this, function (raidMarkerContextMenuEvent) {
            self._openRaidMarkerMenu();
        });
        this.enemy.register(Enemy.SIGNALS.KILLZONE_ATTACHED, this, function (killZoneAttachedEvent) {
            // If the killzone we're attached to gets refreshed, register for its changes and rebuild our visual
            let killZone = self.enemy.getKillZone()!;
            killZone.register(MapObject.SIGNALS.OBJECT_CHANGED, self, self.buildVisual.bind(self));
            killZone.register(MapObject.SIGNALS.OBJECT_DELETED, self, self.buildVisual.bind(self));

            // Check if we can shortcut by updating just the border
            // if ((killZoneAttachedEvent.data.previousKillZone instanceof KillZone && !(killZone instanceof KillZone)) ||
            //     (!(killZoneAttachedEvent.data.previousKillZone instanceof KillZone) && killZone instanceof KillZone)) {
            //     // We cannot
            //     self.buildVisual();
            // } else {
            // From killzone to killzone we can, otherwise we can't
            self._updateBorder(killZone.color);
            // }
        });
        // Cleanup if it's detached
        this.enemy.register(Enemy.SIGNALS.KILLZONE_DETACHED, this, function (event) {
            // Only if it was attached to something
            if (event.data.previous instanceof KillZone) {
                event.data.previous.unregister(MapObject.SIGNALS.OBJECT_DELETED, self);
                event.data.previous.unregister(MapObject.SIGNALS.OBJECT_CHANGED, self);
            }
            self.buildVisual();
        });
        this.map.register(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, this, function (mapStateChangedEvent) {
            let prev = mapStateChangedEvent.data.previousMapState;
            let next = mapStateChangedEvent.data.newMapState;
            if ((prev !== null && prev.shouldRebuildEnemyVisuals()) ||
                (next !== null && next.shouldRebuildEnemyVisuals())) {
                self.buildVisual();
            }
        });
    }

    /**
     * @protected
     */
    _mouseOver() {
        console.assert(this instanceof EnemyVisual, 'this is not an EnemyVisual', this);
        if (this._managedBy === this.enemy.id && !this.isHighlighted()) {
            let visuals: EnemyVisual[] = [this];

            // If the enemy is part of a patrol, only highlight the other enemies assigned to that same
            // patrol - not the entire pack, which may contain enemies assigned to a different patrol.
            // Otherwise, add all the enemies in said pack to the toggle display (may be empty if not part of a pack)
            let relatedEnemies = this.enemy.enemyPatrol !== null ?
                this.enemy.enemyPatrol.enemies.filter((enemy) => enemy !== this.enemy) :
                this.enemy.getPackBuddies();
            relatedEnemies.push(this.enemy);
            $.each(relatedEnemies, function (index, enemy) {
                if (enemy !== null && enemy.visual !== null) {
                    visuals.push(enemy.visual);
                }
            });

            for (let i = 0; i < visuals.length; i++) {
                let visual = visuals[i];
                let wasHighlighted = visual.isHighlighted();

                visual._managedBy = this.enemy.id;
                visual._highlighted = true;

                if (!wasHighlighted) {
                    visual.setVisualType('enemy_forces', true);
                }
            }

            getEnemyMapObjectGroup()!.setFocusedEnemy(this.enemy);
        }
    }

    /**
     * Ends the mouse over of the enemy and of the enemies highlighted along with it.
     */
    _mouseOut() {
        console.assert(this instanceof EnemyVisual, 'this is not an EnemyVisual', this);
        // Only actually when we're highlighted do we want to undo ourselves of it
        if (this._highlighted && this._managedBy === this.enemy.id) {
            if (this._circleMenu === null) {
                let visuals: EnemyVisual[] = [this];

                // If the enemy is part of a patrol, only unhighlight the other enemies assigned to that same
                // patrol - not the entire pack, which may contain enemies assigned to a different patrol.
                // Otherwise, add all the enemies in said pack to the toggle display (may be empty if enemy not part of a pack)
                let relatedEnemies = this.enemy.enemyPatrol !== null ?
                    this.enemy.enemyPatrol.enemies.filter((enemy) => enemy !== this.enemy) :
                    this.enemy.getPackBuddies();
                relatedEnemies.push(this.enemy);
                $.each(relatedEnemies, function (index, enemy) {
                    // Some packs may contain Teeming enemies which may be hidden
                    if (enemy.isVisible() && enemy.visual !== null) {
                        visuals.push(enemy.visual);
                    }
                });

                for (let i = 0; i < visuals.length; i++) {
                    let visual = visuals[i];
                    // Return management state to their own enemy
                    visual._managedBy = visual.enemy.id;
                    visual._highlighted = false;
                    visual.setVisualType(getState().getEnemyDisplayType(), true);
                }

                getEnemyMapObjectGroup()!.setFocusedEnemy(null);
            }
        }

        this.layer.closeTooltip();
    }

    /**
     * Refreshes the modifier's visibility based on current map zoom level.
     * @private
     */
    _refreshModifierVisibility(width: number, height: number, margin: number) {
        let zoomLevel = getState().getMapZoomLevel();
        for (let i = 0; i < this._modifiers.length; i++) {
            this._modifiers[i].updateVisibility(zoomLevel, width, height, margin);
        }
    }

    /**
     * Creates modifiers that alter the display of the visual
     * @private
     */
    _createModifiers(): EnemyVisualModifier[] {
        console.assert(this instanceof EnemyVisual, 'this is not an EnemyVisual', this);

        let modifiers: EnemyVisualModifier[] = [];
        // Only add the modifiers if they're necessary; otherwise don't waste resources on adding hidden items
        if (typeof this.enemy.raid_marker_key === 'string' && this.enemy.raid_marker_key !== '') {
            modifiers.push(new EnemyVisualModifierRaidMarker(this, 0));
        }

        // Truesight marker
        if (this.enemy.npc !== null && this.enemy.npc.truesight) {
            modifiers.push(new EnemyVisualModifierTruesight(this, 2));
        }

        if (this.enemy.teeming === 'visible') {
            modifiers.push(new EnemyVisualModifierTeeming(this, 4));
        }

        return modifiers;
    }

    /**
     * Opens the raid marker circle menu in response to a shift+right-click on the enemy. Triggered
     * via a signal from Enemy#onLayerInit (a layer-level Leaflet event) rather than a DOM binding on
     * a specific visual sub-element, so it fires no matter which part of the enemy's icon - including
     * an already-assigned marker overlay rendered on top of it - was actually clicked.
     * @private
     */
    _openRaidMarkerMenu() {
        console.assert(this instanceof EnemyVisual, 'this is not an EnemyVisual!', this);
        if (this._circleMenu === null) {
            this._initCircleMenu();
        }
    }

    /**
     * @private
     */
    _initCircleMenu(fadeIn: boolean = true) {
        console.assert(this instanceof EnemyVisual, 'this is not an EnemyVisual!', this);

        let self = this;

        // The menu is DOM inside the enemy's marker, which a canvas-drawn enemy does not have
        self._promoteToDomMarker();

        let template = Handlebars.templates['map_enemy_raid_marker_template'];
        let id = self.enemy.id;

        let data = $.extend({}, getHandlebarsDefaultVariables(), {
            id: id
        });

        let $container = $(`#map_enemy_visual_${id}`);
        $container.append(template(data));

        let $circleMenu = $(`#map_enemy_raid_marker_radial_${id}`);

        let $enemyDiv = $container.find('.enemy_icon');

        let size = self.mainVisual!.getSize().iconSize[0];
        let margin = c.map.enemy.calculateMargin(size);

        // Force the circle menu to appear in the center of the enemy visual
        $circleMenu.css('position', 'absolute');
        // Compensate of the 24x24 square
        $circleMenu.css('left', ((size / 2) + margin - 12) + 'px');
        $circleMenu.css('top', ((size / 2) + margin - 12) + 'px');

        // Init circle menu and open it
        self._circleMenu = $circleMenu.circleMenu({
            direction: 'full',
            step_in: 5,
            step_out: 0,
            trigger: 'click',
            transition_function: 'linear',
            // Radius
            circle_radius: size + margin,
            // Positioning
            item_diameter: 24,
            speed: fadeIn ? 300 : 0,
            init: function () {
                refreshTooltips();
            },
            open: function () {
                self.signal(EnemyVisual.SIGNALS.CIRCLEMENU_OPEN);

                // Tooltips would cover the menu that is drawn on top of the enemy - suppressed for as
                // long as this state is active by RaidMarkerSelectMapState.disablesTooltips(), which
                // covers every enemy on the map rather than just this one (#3703). Unbinding this
                // enemy's Leaflet tooltip here instead is what #128 moved away from: every unbind
                // leaks a raw DOM 'focus' listener Leaflet never removes.
                self.map.setMapState(new RaidMarkerSelectMapState(self.map, self.enemy));
            },
            close: function () {
                // Delete ourselves again
                self._cleanupCircleMenu();
            },
            select: function (evt: JQuery.Event, index: HTMLElement) {
                // Assign the selected raid marker
                self.enemy.assignRaidMarker($(index).data('name'));

                // Delete ourselves again
                self._cleanupCircleMenu();
            }
        });

        // Force open the menu
        self._circleMenu.circleMenu('open');

        // Give the user a way to close the menu by clicking the enemy again
        $enemyDiv.unbind('click').bind('click', function () {
            self._circleMenu!.circleMenu('close', false);
            // Prevent multiple clicks triggering the close
            $enemyDiv.unbind('click');
        });

        if (self._promotedToDom) {
            self._bindCircleMenuDismissals();
        }
    }

    /**
     * Shows this canvas-drawn enemy as its DOM marker until _demoteToCanvas(). A no-op on DOM markers.
     * @private
     */
    _promoteToDomMarker() {
        console.assert(this instanceof EnemyVisual, 'this is not an EnemyVisual!', this);

        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;
        if (this._promotedToDom || !enemyMapObjectGroup.promoteToDomMarker(this.layer)) {
            return;
        }

        this._promotedToDom = true;
        this.refreshJQuerySelectors();
        this.refreshSize();
    }

    /**
     * Draws a promoted enemy on the canvas again, removing its DOM marker.
     * @private
     */
    _demoteToCanvas() {
        console.assert(this instanceof EnemyVisual, 'this is not an EnemyVisual!', this);

        if (!this._promotedToDom) {
            return;
        }

        this._promotedToDom = false;
        this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!.demoteToCanvas(this.layer);
        this.refreshSize();
    }

    /**
     * Closes the circle menu of a promoted enemy on Escape, a press anywhere outside the enemy's marker
     * or a zoom, so its DOM marker cannot outlive the menu.
     * @private
     */
    _bindCircleMenuDismissals() {
        console.assert(this instanceof EnemyVisual, 'this is not an EnemyVisual!', this);

        let self = this;

        self._unbindCircleMenuDismissals();
        self._circleMenuDismissals = {
            keydown: function (keyboardEvent) {
                if (keyboardEvent.key === 'Escape') {
                    self._cleanupCircleMenu(false);
                }
            },
            pointerdown: function (pointerEvent) {
                let element = self.layer.getElement();
                if (!element || !element.contains(pointerEvent.target as Node)) {
                    self._cleanupCircleMenu(false);
                }
            },
            zoomstart: function () {
                self._cleanupCircleMenu(false);
            },
        };

        // Capture phase: Leaflet stops propagation of presses on the map's own layers
        document.addEventListener('keydown', self._circleMenuDismissals.keydown, true);
        document.addEventListener('pointerdown', self._circleMenuDismissals.pointerdown, true);
        self.map.leafletMap.on('zoomstart', self._circleMenuDismissals.zoomstart);
    }

    /**
     * @private
     */
    _unbindCircleMenuDismissals() {
        console.assert(this instanceof EnemyVisual, 'this is not an EnemyVisual!', this);

        if (!this._circleMenuDismissals) {
            return;
        }

        document.removeEventListener('keydown', this._circleMenuDismissals.keydown, true);
        document.removeEventListener('pointerdown', this._circleMenuDismissals.pointerdown, true);
        this.map.leafletMap.off('zoomstart', this._circleMenuDismissals.zoomstart);
        this._circleMenuDismissals = null;
    }

    /**
     * Cleans up the circle menu, removing it from the object completely.
     *
     * A no-op while the menu is already mid fade-out (a previous call already queued cleanupFn below):
     * without this, buildVisual() calling in here to tear down for a rebuild would see a menu the user
     * is actively closing as one that just got interrupted, and put it right back afterwards (#3730).
     * The already-queued cleanupFn is left alone to finish the teardown once its delay elapses.
     * @returns True if the menu was cleaned up, false if it was not
     * @private
     */
    _cleanupCircleMenu(fadeOut: boolean = true): boolean {
        console.assert(this instanceof EnemyVisual, 'this is not an EnemyVisual!', this);

        let self = this;

        let shouldCleanUp = self._circleMenu !== null && !self._circleMenuClosing;

        if (shouldCleanUp) {
            // Remove any stray tooltip bubbles left over from hovering the circle menu items.
            // Deliberately NOT going through refreshTooltips() here, which also disposes + recreates
            // the underlying Bootstrap Tooltip instances: disposing one while its own mouseenter-
            // triggered show transition is still in flight (e.g. right as the user clicks an item
            // they were just hovering) nulls out all of its internal state, so the transition-end
            // callback queued by that in-flight show() later crashes reading Object.values(null) in
            // Tooltip#_isWithActiveTrigger. The circle menu's own DOM (and tooltip instances) is
            // destroyed a moment later anyway, in cleanupFn below.
            removeStrayTooltips();

            // The radial as the circle menu plugin itself holds it, rather than re-resolving it by id:
            // this set stays valid once the enemy's icon has been removed from the DOM (Leaflet does
            // that natively, so the detached radial keeps all of its jQuery data), where the selector
            // matches nothing at all. Everything below depends on that (#3723).
            let $radial = self._circleMenu!;
            let cleanupFn = function () {
                // Dispose each item's Bootstrap Tooltip instance before removing its DOM. Safe to do
                // here (unlike eagerly above): by now any in-flight show/hide transition has settled,
                // either immediately (fadeOut = false) or after the 500ms delay below. Bootstrap keys
                // instances by element in a plain Map (not a WeakMap), so skipping this would leak a
                // Tooltip instance for every marker assigned/cleared this session.
                $radial.find('[data-bs-toggle="tooltip"]').each(function () {
                    let tooltip = bootstrap.Tooltip.getInstance(this);
                    if (tooltip !== null) {
                        tooltip.dispose();
                    }
                });

                // Also detaches the plugin's own jQuery handlers - among them the one that fires its
                // `open` hook, which is triggered from a setTimeout and would otherwise still start a
                // RaidMarkerSelectMapState for a menu that no longer exists. With _circleMenu already
                // nulled here, nothing could ever end that state again (#3723).
                $radial.remove().dequeue();
                self._circleMenu = null;
                self._circleMenuClosing = false;
                self._unbindCircleMenuDismissals();
                self._demoteToCanvas();

                // Only stop the map state at this point - and only if it is still ours. The menu can
                // only be opened while no map state is active, but the user can start one while it is
                // open (hitting "New pull" leaves the radial on screen), and this cleanup then runs
                // for reasons that have nothing to do with that state - the enemy being hidden by a
                // floor switch, or its visual being rebuilt. Clearing unconditionally would silently
                // cancel the selection the user is in the middle of.
                if (self.map.getMapState() instanceof RaidMarkerSelectMapState) {
                    self.map.setMapState(null);
                }
                self.signal(EnemyVisual.SIGNALS.CIRCLEMENU_CLOSE);
            };

            // Only fade out when the menu's DOM is still on screen. If it is already detached - the
            // enemy's layer was removed while the menu was open - there is nothing left to animate,
            // and sitting out the 500ms would leave the plugin's own handlers on that detached radial
            // for the duration: its `open` hook may still be pending, in which case it starts a
            // RaidMarkerSelectMapState for a menu nobody can see, suppressing every enemy tooltip
            // until this cleanup gets around to ending it again.
            //
            // Whether the radial is attached has to be asked explicitly: the set is the plugin's own,
            // so its length stays 1 either way (a selector would have gone empty, which is what the
            // length check used to stand in for), and jQuery's queue drains on a detached element
            // just fine - it is keyed off the element's data, not off the document tree.
            if (fadeOut && $radial.length > 0 && document.contains($radial[0])) {
                self._circleMenuClosing = true;
                $radial.delay(500).queue(cleanupFn);
            } else {
                cleanupFn();
            }
        }

        return shouldCleanUp;
    }

    /**
     * Whether a circle menu that was open before the visual got rebuilt may be put back on screen.
     * Re-opening it starts a RaidMarkerSelectMapState (see the plugin's open callback), so it must
     * honour the same invariant _cleanupCircleMenu() does at the other end: the user can start a map
     * state while the menu is open, and several of those rebuild the enemy visual (EditMapState,
     * DeleteMapState and the EnemySelection states). Re-opening regardless would replace the state
     * the user just started with a raid marker selection they did not ask for (#3723).
     *
     * Not to be confused with Enemy#canOpenRaidMarkerMenu(), which gates opening a menu from scratch
     * and requires no map state at all.
     * @private
     */
    _canReopenCircleMenu(): boolean {
        console.assert(this instanceof EnemyVisual, 'this is not an EnemyVisual!', this);

        let mapState = this.map.getMapState();

        return mapState === null || mapState instanceof RaidMarkerSelectMapState;
    }

    /**
     * Constructs the structure for the visuals and re-fetches the main visual's and modifier's data to re-apply to
     * the interface.
     * @param reopenCircleMenu If the circle menu was open, re-open it or keep it closed? A signal or an animation
     * frame that calls this passes its own argument, which counts as true.
     */
    buildVisual(reopenCircleMenu: boolean | SignalEvent | DOMHighResTimeStamp = true) {
        console.assert(this instanceof EnemyVisual, 'this is not an EnemyVisual', this);

        // If the object is invisible, don't build the visual
        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;
        // Determine which modifiers the visual should have
        // console.warn(`building visual`, enemyMapObjectGroup.isMapObjectVisible(this.enemy));

        if (enemyMapObjectGroup.isMapObjectVisible(this.enemy)) {

            // Runs synchronously, and ends RaidMarkerSelectMapState if that was ours. That does not
            // re-enter this method only because RaidMarkerSelectMapState#shouldRebuildEnemyVisuals()
            // is false (inherited from MapState) - the map:mapstatechanged handler above would
            // otherwise rebuild us from inside this call.
            let hadCircleMenu = this._cleanupCircleMenu(false);

            let template = Handlebars.templates['map_enemy_visual_template'];

            let data: EnemyVisualTemplateData = {
                root_classes: '',
                selection_classes_base: '',
            };

            let {isSelectable, isDeletable} = this._getSelectionState();

            // Set a default color which may be overridden by any visuals
            let borderThickness = getState().getMapZoomLevel();
            let border = `1px solid black`;

            let killZone = this.enemy.getKillZone() ?? this.enemy.getOverpulledKillZone();
            let hasKillZone = killZone instanceof KillZone;
            let routeOverlayRingArcs = this._getRouteOverlayRingArcs();
            let hasRouteOverlayRing = routeOverlayRingArcs.length > 0;
            if (hasKillZone) {
                // Either no border or a solid border in the color of the killzone
                border = `${borderThickness}px solid ${killZone!.color}`;
            } else if (!this._highlighted && !this.enemy.is_mdt && !isSelectable && !hasRouteOverlayRing) {
                // If not selected in a killzone, fade the enemy
                data.root_classes = 'map_enemy_visual_fade';
            }

            // if (this.enemy.getOverpulledKillZoneId() !== null) {
            //     border = `${borderThickness}px dashed red`;
            // }

            let opacity = 100;
            if (this.isHighlighted() || hasKillZone || hasRouteOverlayRing || this.enemy.getStateOverlay() !== null) {
                opacity = 100;
            } else if (this.enemy.isImportant()) {
                data.root_classes += ' important';

                opacity = getState().getUnkilledImportantEnemyOpacity();
            } else {
                opacity = getState().getUnkilledEnemyOpacity();
            }
            data.root_style = `opacity: ${opacity}%`;
            this._canvasOpacity = opacity / 100;

            data.outer_border = border;

            this._hasRouteOverlayRing = hasRouteOverlayRing;
            if (hasRouteOverlayRing) {
                data.route_overlay_ring_style = RouteOverlayRing.getDomStyle(routeOverlayRingArcs, c.map.routeOverlay.ringWidth);
            }

            if (isSelectable) {
                data.selection_classes_base += ' leaflet-edit-marker-selected selected_enemy_icon';
            }

            if (isDeletable) {
                data.selection_classes_base += ' delete';
            }

            data = $.extend(data, this.mainVisual!._getTemplateData());
            this._canvasClasses = {
                outer: data.main_visual_outer_classes!,
                inner: data.main_visual_inner_classes!,
                innerStyle: data.main_visual_inner_style!,
            };

            let size = this.mainVisual!.getSize();

            let width = size.iconSize[0];
            let height = size.iconSize[1];

            let margin = c.map.enemy.calculateMargin(width);

            data.id = this.enemy.id;

            data.margin = margin;

            // Build modifiers object
            data.modifiers = [];
            // Fetch the modifiers we're displaying on our visual
            this._modifiers = this._createModifiers();
            for (let i = 0; i < this._modifiers.length; i++) {
                data.modifiers.push(this._modifiers[i]._getTemplateData(width, height, margin));
            }

            // Create a new div icon (the entire structure)
            this._divIcon = L.divIcon({
                html: template(data),
                iconSize: [width + (margin * 2), height + (margin * 2)],
                tooltipAnchor: [0, ((height * -.5) - margin)],
                popupAnchor: [0, ((height * -.5) - margin)]
            });

            // Set the structure as HTML for the layer
            this.layer.setIcon(this._divIcon);

            this.refreshJQuerySelectors();

            // Apply current size to the icon
            this.refreshSize(false);

            // $(`#map_enemy_visual_${data.id}`).mouseover(this._mouseOver.bind(this));
            // $(`#map_enemy_visual_${data.id}`).mouseout(this._mouseOut.bind(this));

            // Restore circle menu
            if (hadCircleMenu && reopenCircleMenu && this._canReopenCircleMenu()) {
                this._initCircleMenu(false);
            }

            this.signal(EnemyVisual.SIGNALS.ENEMYVISUAL_BUILTVISUAL, {});
        }
    }

    /**
     * @returns Whether the current map state draws the
     * selection halo around this enemy, and in its delete colour.
     * @private
     */
    _getSelectionState(): {isSelectable: boolean, isDeletable: boolean} {
        let mapState = this.map.getMapState();

        let isDeletable = mapState instanceof DeleteMapState && this.enemy.isDeletable();
        let isSelectable = (
            mapState instanceof EnemySelection && mapState.drawsEnemyEditBorder() && this.enemy.isSelectable()
        ) || (
            mapState instanceof EditMapState && this.enemy.isEditable()
        ) || isDeletable;

        return {isSelectable: isSelectable, isDeletable: isDeletable};
    }

    /**
     * Updates the color of the border for this visual
     * @private
     */
    _updateBorder(color: string, isFaded: boolean = false) {
        console.assert(this instanceof EnemyVisual, 'this is not an EnemyVisual', this);

        let canvasPath = this.getCanvasPath();
        if (canvasPath !== null) {
            if (!isFaded) {
                this._canvasOpacity = 1;
            } else if (this.enemy.isImportant()) {
                this._canvasOpacity = getState().getUnkilledImportantEnemyOpacity() / 100;
            } else {
                this._canvasOpacity = getState().getUnkilledEnemyOpacity() / 100;
            }
            this._refreshCanvasPath(canvasPath);
            return;
        }

        if (this._$mainVisual !== null && this._$mainVisual.length > 0) {
            this._$mainVisual.find('.outer').css('border-color', color);
            // Fade out or not depending on what the user wanted
            let $parent = $(this._$mainVisual.parent()).toggleClass('map_enemy_visual_fade', !isFaded);

            if (isFaded) {
                if (this.enemy.isImportant()) {
                    $parent.css('opacity', `${getState().getUnkilledImportantEnemyOpacity()}%`);
                } else {
                    $parent.css('opacity', `${getState().getUnkilledEnemyOpacity()}%`);
                }
            } else {
                $parent.css('opacity', `100%`);
            }
        }
    }

    /**
     * True if the visual should always be rebuilt on changes, false to allow for some caching.
     */
    shouldAlwaysRebuild(): boolean {
        return this.mainVisual !== null && this.mainVisual.shouldAlwaysRebuild();
    }

    /**
     * True if the visual was highlighted by the user, false if it was not
     */
    isHighlighted(): boolean {
        return this._highlighted;
    }

    /**
     * Refreshes all _$xxxVisual variables.
     */
    refreshJQuerySelectors() {
        this._$mainVisual = $(`#map_enemy_visual_${this.enemy.id}`);
        this._$mainVisualOuter = $(`#map_enemy_visual_${this.enemy.id}_outer`);
        this._$mainVisualInner = $(`#map_enemy_visual_${this.enemy.id}_inner`);
        this._$mainVisualParent = $(this._$mainVisual.closest('.leaflet-div-icon'));
    }

    /**
     * @param adjustParent An animation frame that calls this passes its time, which counts as true.
     */
    refreshSize(adjustParent: boolean | DOMHighResTimeStamp = true) {
        console.assert(this instanceof EnemyVisual, 'this is not an EnemyVisual', this);

        let canvasPath = this.getCanvasPath();
        if (canvasPath !== null && !this._promotedToDom) {
            this._refreshCanvasPath(canvasPath);
            return;
        }

        if (this._$mainVisual === null || this._$mainVisual.length === 0) {
            console.warn('Unable to refresh size of visual that no longer exists');
            return;
        }


        let {isSelectable} = this._getSelectionState();

        let size = this.mainVisual!.getSize();

        let width = size.iconSize[0];
        let height = size.iconSize[1];

        let margin = c.map.enemy.calculateMargin(width);
        let marginStr = '', innerSizeStr = '';
        if (getState().hasEnemyAggressivenessBorder()) {
            marginStr = `${margin}px`;
            innerSizeStr = `calc(100% - ${(margin * 2)}px)`;
        } else {
            marginStr = `0px`;
            innerSizeStr = `100%`;
        }

        let outerWidth = (width + (margin * 2));
        let outerHeight = (height + (margin * 2));

        let outerWidthStr = `${outerWidth}px`;
        let outerHeightStr = `${outerHeight}px`;

        let mainVisualWidthStr = outerWidthStr;
        let mainVisualHeightStr = outerHeightStr;

        if (isSelectable) {
            mainVisualWidthStr = `${outerWidth + 8}px`;
            mainVisualHeightStr = `${outerHeight + 8}px`;
        }

        // Compensate for a 2px border on the inner, 2x border on the outer
        this._$mainVisual[0].style.width = mainVisualWidthStr;
        this._$mainVisual[0].style.height = mainVisualHeightStr;

        this._$mainVisualOuter![0].style.width = outerWidthStr;
        this._$mainVisualOuter![0].style.height = outerHeightStr;
        let outerBorderWidth = this.enemy.getKillZone() instanceof KillZone || this.enemy.getOverpulledKillZoneId() !== null ?
            getState().getMapZoomLevel() : 1;
        this._$mainVisualOuter![0].style.borderWidth = `${outerBorderWidth}px`;
        if (this._hasRouteOverlayRing) {
            let ring: HTMLElement | null = this._$mainVisualOuter![0].querySelector('.route_overlay_ring');
            if (ring !== null) {
                ring.style.inset = RouteOverlayRing.getDomInset(c.map.routeOverlay.ringWidth, outerBorderWidth);
            }
        }

        this._$mainVisualInner![0].style.width = innerSizeStr;
        this._$mainVisualInner![0].style.height = innerSizeStr;
        this._$mainVisualInner![0].style.margin = marginStr;

        // this.$mainVisual.css('width', `${outerWidth}px`).css('height', `${outerHeight}px`);
        // this.$mainVisualOuter.css('width', `${outerWidth}px`).css('height', `${outerHeight}px`);
        // this.$mainVisualInner.css('width', innerWidth).css('height', innerHeight).css('margin', margin);

        if (adjustParent) {
            let parentMargin = outerWidth * -0.5;
            let parentMarginStr = `${parentMargin}px`;

            this._$mainVisualParent[0].style.marginLeft = parentMarginStr;
            this._$mainVisualParent[0].style.marginTop = parentMarginStr;
            this._$mainVisualParent[0].style.width = outerWidthStr;
            this._$mainVisualParent[0].style.height = outerHeightStr;

            // this._$mainVisualParent.css('margin-left', `${parentMargin}px`).css('margin-top', `${parentMargin}px`)
            //     .css('width', `${outerWidth}px`).css('height', `${outerHeight}px`);
        }

        this.mainVisual!.refreshSize();

        // Cache the layer point and radius for performance
        this.cachedLayerPoint = this.map.leafletMap.latLngToLayerPoint(this.layer.getLatLng());
        this.cachedRadius = (width / 2) + margin;

        // Hide/show modifiers based on zoom level
        this._refreshModifierVisibility(outerWidth, outerHeight, margin);
    }

    /**
     * @returns The path drawing this enemy, or null when enemies are DOM markers.
     */
    getCanvasPath(): EnemyPath | null {
        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;
        if (!enemyMapObjectGroup.isCanvasRendered()) {
            return null;
        }

        let canvasPath = enemyMapObjectGroup.getCanvasPath(this.layer);
        canvasPath.setProjectedCallback(this._onCanvasPathProjected.bind(this));

        return canvasPath;
    }

    /**
     * @private
     */
    _onCanvasPathProjected(layerPoint: L.Point, radius: number) {
        this.cachedLayerPoint = layerPoint;
        this.cachedRadius = radius;
    }

    /**
     * Hands the enemy's current size, borders, opacity, image, text, badges and selection halo to its
     * canvas path.
     * @private
     */
    _refreshCanvasPath(canvasPath: EnemyPath) {
        console.assert(this instanceof EnemyVisual, 'this is not an EnemyVisual', this);

        let width = this.mainVisual!.getSize().iconSize[0];
        let margin = c.map.enemy.calculateMargin(width);
        let outerDiameter = width + (margin * 2);

        let killZone = this.enemy.getKillZone();
        let hasKillZone = killZone instanceof KillZone;
        let borderWidth = hasKillZone || this.enemy.getOverpulledKillZoneId() !== null ? getState().getMapZoomLevel() : 1;

        let content = this.mainVisual!.getCanvasContent();
        let text = content === null ? null : (content.text ?? null);
        let styleProbe = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!.getCanvasStyleProbe();
        let style = styleProbe.read(
            this._canvasClasses.outer,
            this._canvasClasses.inner,
            content === null ? '' : content.classes,
            this._canvasClasses.innerStyle,
            text === null ? null : text.classes
        );

        let stateBorder = style.innerBorderWidth > 0 && style.innerBorderColor !== null ? {
            width: style.innerBorderWidth,
            color: style.innerBorderColor,
            dashed: style.innerBorderDashed,
        } : null;

        let sprite: EnemyCanvasSprite = content === null ? {
            backgroundColors: [style.innerBackgroundColor],
            imageUrl: style.innerImageUrl,
            imageFit: style.innerImageFit,
            blendMode: style.innerImageBlendMode,
        } : {
            backgroundColors: [style.innerBackgroundColor, style.contentBackgroundColor],
            imageUrl: content.imageUrl,
            imageFit: style.contentImageFit,
            blendMode: style.contentImageBlendMode,
        };
        let textValue = text === null ? null : (text.value ?? style.textGlyph);
        sprite.stateBorder = stateBorder;
        sprite.text = textValue === null || style.textColor === null ? null : {
            value: textValue,
            // Whole pixels: the text size follows the fractional zoom level, and it is part of the sprite's cache key
            font: EnemyCanvasStyleProbe.toCanvasFont(style, Math.round(text!.fontSize)),
            color: style.textColor,
        };

        let zoomLevel = getState().getMapZoomLevel();

        let badges: NonNullable<EnemyPathAppearance['badges']> = [];
        for (let i = 0; i < this._modifiers.length; i++) {
            // Placed by the outer size, as refreshSize() places the DOM modifiers
            let badge = this._modifiers[i].getCanvasBadge(zoomLevel, outerDiameter, outerDiameter, margin);
            if (badge !== null) {
                badges.push({box: styleProbe.readBox(badge.classes), left: badge.left, top: badge.top});
            }
        }

        let {isSelectable, isDeletable} = this._getSelectionState();
        let routeOverlayRingArcs = this._getRouteOverlayRingArcs();

        canvasPath.setAppearance({
            outerDiameter: outerDiameter,
            borderWidth: borderWidth,
            borderColor: hasKillZone ? killZone!.color : 'black',
            innerMargin: getState().hasEnemyAggressivenessBorder() ? margin : 0,
            outerBackgroundColor: style.outerBackgroundColor,
            opacity: this._canvasOpacity,
            sprite: sprite,
            badges: badges,
            ring: routeOverlayRingArcs.length > 0 ? {
                width: c.map.routeOverlay.ringWidth,
                arcs: routeOverlayRingArcs,
            } : null,
            selection: isSelectable ? {
                ...styleProbe.readBox(`selected_enemy_icon leaflet-edit-marker-selected${isDeletable ? ' delete' : ''}`),
                // Sized inline by refreshSize(): 4px of halo on every side of the enemy
                width: outerDiameter + 8,
                height: outerDiameter + 8,
            } : null,
        });
    }

    /**
     * Draws the route overlay ring anew: right away when the enemy is on the map, otherwise when it is shown again.
     */
    refreshRouteOverlayRing() {
        if (this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!.isMapObjectVisible(this.enemy)) {
            this.buildVisual();
        } else {
            this._forceBuildVisualOnShow = true;
        }
    }

    /**
     * @returns The arcs of the route overlays on the map that pull this enemy
     * @private
     */
    _getRouteOverlayRingArcs(): RouteOverlayRingArc[] {
        let routeOverlayManager = this.map.routeOverlayManager ?? null;

        return routeOverlayManager === null ? [] : routeOverlayManager.getEnemyRingArcs(this.enemy.id);
    }

    /**
     * Checks if we should be showing our mouse over state or not
     *
     * @returns Squared distance from the enemy to the mouse
     */
    checkMouseOver(mouseLayerPoint: L.Point, triggerEvents: boolean = true): number {
        console.assert(this instanceof EnemyVisual, 'this is not an EnemyVisual', this);

        // Sensible default for distance (approx 75% of the full map distance)
        let result = 1000000;

        if (this.cachedLayerPoint !== null) {
            result = getDistanceSquared([this.cachedLayerPoint.x, this.cachedLayerPoint.y], [mouseLayerPoint.x, mouseLayerPoint.y]);

            if (triggerEvents && this._managedBy === this.enemy.id) {
                if (result < this.cachedRadius * this.cachedRadius) {
                    this._mouseOver();
                } else {
                    this._mouseOut();
                }
            }
        }

        return result;
    }

    forceMouseOver() {
        this._mouseOver();

        // Jesus, take the wheel
        this._managedBy = 999999999;
    }

    forceMouseOut() {
        // Give the wheel back!
        this._managedBy = this.enemy.id;

        this._mouseOut();
    }

    refresh() {
        console.assert(this instanceof EnemyVisual, 'this is not an EnemyVisual', this);

        // Refresh the visual completely
        this.setVisualType(getState().getEnemyDisplayType(), true);
    }

    /**
     * Sets the visual type for this enemy.
     * @param force Force the recreation of the visual
     */
    setVisualType(name: string, force = false) {
        // Only when actually changed
        if (this.visualType !== name || force) {
            // Let them clean up their mess
            if (this.mainVisual !== null) {
                this.mainVisual.cleanup();
            }

            if (this.enemy.is_mdt) {
                this.mainVisual = new EnemyVisualMainMDT(this);
            } else {
                switch (name) {
                    case 'npc_type':
                        this.mainVisual = new EnemyVisualMainNpcType(this);
                        break;
                    case 'enemy_forces':
                        this.mainVisual = new EnemyVisualMainEnemyForces(this);
                        break;
                    case 'enemy_group':
                        this.mainVisual = new EnemyVisualMainEnemyGroup(this);
                        break;
                    case 'enemy_portrait':
                        this.mainVisual = new EnemyVisualMainEnemyPortrait(this);
                        break;
                    case 'enemy_skippable':
                        this.mainVisual = new EnemyVisualMainEnemySkippable(this);
                        break;
                    case 'enemy_worth':
                        this.mainVisual = new EnemyVisualMainEnemyWorth(this);
                        break;
                    default:
                        this.mainVisual = new EnemyVisualMainEnemyClass(this);
                        break;
                }
            }

            // Don't do this on page load - it's pointless since show/hidden events will do this again
            if (this.enemy.isVisible()) {
                this.buildVisual();
            } else {
                // Schedule the building of the visual to when this enemy is shown again
                this._forceBuildVisualOnShow = true;
            }

            this.visualType = name;
        }
    }

    getName(): string {
        return this.mainVisual !== null ? this.mainVisual.getName() : 'EnemyVisual';
    }

    cleanup() {
        this.enemy.unregister(Enemy.SIGNALS.KILLZONE_DETACHED, this);
        this.enemy.unregister(Enemy.SIGNALS.KILLZONE_ATTACHED, this);
        this.enemy.unregister(Enemy.SIGNALS.ENEMY_SET_RAID_MARKER, this);
        this.map.unregister(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, this);

        // Without fading out: this visual is being discarded, so there is nobody left to animate for,
        // and a queued cleanup would end up calling setMapState(null) half a second later on behalf
        // of an object that no longer exists. _cleanupCircleMenu() no-ops on its own when no menu is
        // open, so it needs no guard here.
        this._cleanupCircleMenu(false);

        super.cleanup();
    }
}
