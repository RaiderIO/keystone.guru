import {NUMBER_STYLE_ENEMY_FORCES, NUMBER_STYLE_PERCENTAGE} from '../../../constants.ts';
import {DungeonMap} from '../../../dungeonmap.ts';
import {MapContextDungeonRoute} from '../../../mapcontext/mapcontextdungeonroute.ts';
import {KillZoneMapObjectGroup} from '../../../mapobjectgroups/killzonemapobjectgroup.ts';
import {MapObjectGroup} from '../../../mapobjectgroups/mapobjectgroup.ts';
import {EditKillZoneEnemySelection} from '../../../mapstate/enemyselection/editkillzoneenemyselection.ts';
import {EnemySelection} from '../../../mapstate/enemyselection/enemyselection.ts';
import {ViewKillZoneEnemySelection} from '../../../mapstate/enemyselection/viewkillzoneenemyselection.ts';
import {KillZone} from '../../../models/killzone.ts';
import {MapObject} from '../../../models/mapobject.ts';
import {StateManager} from '../../../statemanager.ts';
import {InlineCode} from '../../inlinecode.ts';
import {PullWorkBench} from './editsidebar/pullworkbench.js';

/**
 * @typedef {Object} CommonMapsKillZonesSidebarOptions
 * @property {string} stateCookie
 * @property {number} defaultState
 * @property {boolean} hideOnMove
 * @property {string} sidebarSelector
 * @property {string} sidebarToggleSelector
 * @property {string} sidebarScrollSelector
 * @property {string} anchor
 * @property {string} newKillZoneSelector
 * @property {string} killZonesContainerSelector
 * @property {string} killZonesPullsSettingsMapNumberStyleSelector
 * @property {string} killZonesPullsSettingsNumberStyleSelector
 * @property {string} killZonesPullsSettingsDeleteAllSelector
 * @property {string} killZonesPullsSettingsPullsSidebarFloorSwitchVisibilitySelector
 * @property {boolean} edit
 */

/**
 * @property {CommonMapsKillZonesSidebarOptions} options
 */
export class CommonMapsKillZonesSidebar extends InlineCode {


    constructor(id, bladePath, options) {
        super(id, bladePath, options);

        this.sidebar = new Sidebar(options);
        this.pullWorkBench = new PullWorkBench(this);

        this._currentlyActiveColorPicker = null;
        this._newPullKillZone = null;
        this._draggable = null;

        /** @type RowElement[] */
        this.rowElements = [];
    }

    /**
     * Called when the 'new pull' button has been pressed
     * @private
     */
    _newPullClicked() {
        let killZoneMapObjectGroup = this.map.mapObjectGroupManager.getKillZoneMapObjectGroup();
        killZoneMapObjectGroup.createNewPull();
    }

    /**
     *
     * @param killZone
     * @returns {RowElementKillZone|null}
     * @private
     */
    _getRowElementKillZone(killZone) {
        console.assert(this instanceof CommonMapsKillZonesSidebar, 'this is not a CommonMapsKillZonesSidebar', this);
        console.assert(killZone instanceof KillZone, 'killZone is not a KillZone', this);

        let result = null;

        for (let index in this.rowElements) {
            let rowElement = this.rowElements[index];
            if (rowElement instanceof RowElementKillZone && rowElement.getKillZone().id === killZone.id) {
                result = rowElement;
                break;
            }
        }

        return result;
    }

    /**
     * Triggered whenever the user has selected a killzone
     * @param {KillZone} killZone
     * @param {Boolean} selected
     * @private
     */
    _selectKillZone(killZone, selected) {
        for (let index in this.rowElements) {
            let rowElement = this.rowElements[index];
            if (rowElement instanceof RowElementKillZone) {
                // Select if the killZones match, deselect otherwise
                rowElement.select(selected && killZone.id === rowElement.getKillZone().id);
            }
        }
    }

    /**
     * Adds a killzone to the sidebar.
     * @param {KillZone} killZone
     * @private
     */
    _addKillZone(killZone) {
        console.assert(this instanceof CommonMapsKillZonesSidebar, 'this is not a CommonMapsKillZonesSidebar', this);

        if (killZone.id <= 0) {
            console.error(`Unable to add a killzone that hasn't synced yet!`, killZone);
            return;
        }

        let showFloorSwitches = getState().getPullsSidebarFloorSwitchVisibility();
        if (showFloorSwitches && this.rowElements.length === 0) {
            this._addFloorSwitch(killZone, getState().getMapContext().getDefaultFloor(), true);
        }

        /** @type KillZoneMapObjectGroup */
        let killZoneMapObjectGroup = this.map.mapObjectGroupManager.getKillZoneMapObjectGroup();

        let previousKillZoneRowElementVisual = null;
        let previousKillZone = killZoneMapObjectGroup.findKillZoneByIndex(killZone.index - 1);
        if (previousKillZone instanceof KillZone) {
            let previousKillZoneRowElement = this._getRowElementKillZone(previousKillZone);
            previousKillZoneRowElementVisual = previousKillZoneRowElement ? previousKillZoneRowElement.getVisual() : null;
        }

        let rowElementKillZone = new RowElementKillZone(this, killZone);
        rowElementKillZone.render($(this.options.killZonesContainerSelector), previousKillZoneRowElementVisual);
        this.rowElements.push(rowElementKillZone);

        $('#killzones_no_pulls').hide();

        // No need to refresh - synced will be set to true, then this function will be triggered (because we listen for it)
        rowElementKillZone.refresh();

        // Only do this when there is actually a previous killzone
        if (showFloorSwitches && killZone.index > 1) {
            let previousKillZone = killZoneMapObjectGroup.findKillZoneByIndex(killZone.index - 1);

            // If there's a difference in floors then we should display a floor switch row
            if (previousKillZone !== null) {
                let killZoneFloorIds = killZone.getFloorIds();
                let previousKillZoneFloorIds = previousKillZone.getFloorIds();
                // Only if they had enemies assigned to them
                if (killZoneFloorIds.length > 0 && previousKillZoneFloorIds.length > 0) {
                    let floorDifference = _.difference(killZoneFloorIds, previousKillZoneFloorIds);
                    if (floorDifference.length > 0) {
                        this._addFloorSwitch(killZone, getState().getMapContext().getFloorById(floorDifference[0]));
                    }
                }
            }
        }

        // A new pull was created; make sure it's selected by default
        if (this._newPullKillZone !== null && this._newPullKillZone.id > 0) {
            rowElementKillZone.select(true);

            this._newPullKillZone = null;
        }
    }

    /**
     *
     * @param {KillZone} killZone
     * @param {Object} targetFloor
     * @param {Boolean} start
     * @private
     */
    _addFloorSwitch(killZone, targetFloor, start = false) {
        console.assert(this instanceof CommonMapsKillZonesSidebar, 'this is not a CommonMapsKillZonesSidebar', this);

        let $killZoneElement = $(`#map_killzonessidebar_killzone_${killZone.id}`);
        let rowElementFloorSwitch = new RowElementFloorSwitch(this, killZone, targetFloor, start);
        // If it's the first element to be added..
        if (start && $killZoneElement.length === 0) {
            rowElementFloorSwitch.render($(this.options.killZonesContainerSelector));
        } else if ($killZoneElement.length !== 0) {
            rowElementFloorSwitch.renderBefore($killZoneElement);
        } else {
            console.error(`Unable to render floor switch - KillZone element was not found`);
        }

        this.rowElements.push(rowElementFloorSwitch);
    }

    /**
     *
     * @private
     */
    _rebuildFloorSwitches() {
        console.assert(this instanceof CommonMapsKillZonesSidebar, 'this is not a CommonMapsKillZonesSidebar', this);

        let toRemove = [];

        for (let i = 0; i < this.rowElements.length; i++) {
            if (this.rowElements[i] instanceof RowElementFloorSwitch) {
                toRemove.push(i);
            }
        }

        // Reverse the loop, we're removing multiple indices. If we start with smallest first,
        // we're going to remove the wrong indexes after the first one. Not good. Reverse preserves the proper order.
        for (let i = toRemove.length - 1; i >= 0; i--) {
            this.rowElements.splice(toRemove[i], 1);
        }

        // Remove all from the sidebar
        $('.map_killzonessidebar_floor_switch').remove();

        let state = getState();

        // Re-add them only if we should
        if (state.getPullsSidebarFloorSwitchVisibility()) {
            let mapContext = state.getMapContext();
            let killZoneMapObjectGroup = this.map.mapObjectGroupManager.getKillZoneMapObjectGroup();
            /** @type KillZone */
            let previousKillZone = null;
            let previousKillZoneFloorIds = [];
            let killZoneFloorIds = [];

            /** @type KillZone[] */
            let sortedObjects = _.sortBy(_.values(killZoneMapObjectGroup.objects), 'index');
            for (let i = 0; i < sortedObjects.length; i++) {
                let killZone = sortedObjects[i];


                if (i === 0) {
                    this._addFloorSwitch(killZone, mapContext.getDefaultFloor(), true);
                }
                // Completely ignore empty pulls, assume they're on the same floor as before
                else if (killZone.enemies.length === 0) {
                    continue;
                } else {
                    // Don't insert a floor switch if we happen to have an empty pull
                    killZoneFloorIds = killZone.getFloorIds();
                    if (killZoneFloorIds.length > 0 && previousKillZoneFloorIds.length > 0) {
                        let floorDifference = _.difference(killZoneFloorIds, previousKillZoneFloorIds);
                        if (floorDifference.length > 0) {
                            this._addFloorSwitch(killZone, mapContext.getFloorById(floorDifference[0]));
                        }
                    }
                }

                previousKillZone = killZone;
                previousKillZoneFloorIds = killZoneFloorIds;
            }
        }
    }

    /**
     * Should be called whenever something's changed in the killzone that warrants a UI update
     * @param {KillZone} killZone
     * @param {Boolean} cascadeRefresh True to cascade refreshes to all subsequent killzones, false to just update their pull texts instead
     * @private
     */
    _refreshKillZone(killZone, cascadeRefresh = false) {
        console.assert(this instanceof CommonMapsKillZonesSidebar, 'this is not a CommonMapsKillZonesSidebar', this);
        let self = this;

        // Update this particular row element to refresh enemy lists etc
        let rowElement = this._getRowElementKillZone(killZone);

        if (rowElement === null) {
            console.log(`Unable to refresh killzone - cannot find row element for it!`, killZone);
            return;
        }

        rowElement.refresh();

        if (cascadeRefresh) {
            let killZoneMapObjectGroup = this.map.mapObjectGroupManager.getKillZoneMapObjectGroup();
            $.each(/** @type {Object<string, KillZone>} */ (killZoneMapObjectGroup.objects), function (index, futureKillZone) {
                // Do not update pull texts for killzones that do not have
                if (futureKillZone.id > 0 && futureKillZone.getIndex() >= killZone.index) {
                    self._getRowElementKillZone(futureKillZone).refresh();
                }
            });
        }

        // Update everything after ourselves as well (cumulative enemy forces may be changed going forward).
        this._updatePullTexts(killZone.getIndex());
    }

    /**
     * @param {Number} minIndex
     */
    _updatePullTexts(minIndex = 0) {
        console.assert(this instanceof CommonMapsKillZonesSidebar, 'this is not a CommonMapsKillZonesSidebar', this);

        let self = this;

        let killZoneMapObjectGroup = this.map.mapObjectGroupManager.getKillZoneMapObjectGroup();
        $.each(/** @type {Object<string, KillZone>} */ (killZoneMapObjectGroup.objects), function (index, killZone) {
            // Do not update pull texts for killzones that do not have
            if (killZone.id > 0 && killZone.getIndex() >= minIndex) {
                self._updatePullText(killZone);
            }
        });

        if (this.pullWorkBench.isActive()) {
            this.pullWorkBench.refreshChainedButton();
        }
    }

    /**
     * Rebuilds the upper text of a killzone (${index}: ${x} enemies (${enemyForces})
     * @param {KillZone} killZone
     * @private
     */
    _updatePullText(killZone) {
        console.assert(this instanceof CommonMapsKillZonesSidebar, 'this is not a CommonMapsKillZonesSidebar', this);

        let rowElementKillZone = this._getRowElementKillZone(killZone);
        if (rowElementKillZone instanceof RowElement) {
            rowElementKillZone.updateText();
        } else {
            console.warn(`Unable to find RowElementKillZone for ${killZone.id}`);
        }
    }

    /**
     * Removes a killzone from the sidebar.
     * @param killZone
     * @private
     */
    _removeKillZone(killZone) {
        console.assert(this instanceof CommonMapsKillZonesSidebar, 'this is not a CommonMapsKillZonesSidebar', this);

        let rowElementKillZone = this._getRowElementKillZone(killZone);
        if (rowElementKillZone instanceof RowElement) {
            // We deleted this pull, all other indices may be messed up because of it
            rowElementKillZone.remove(this._updatePullTexts.bind(this));

            for (let index in this.rowElements) {
                if (this.rowElements.hasOwnProperty(index) && this.rowElements[index] === rowElementKillZone) {
                    this.rowElements.splice(Number(index), 1);
                    break;
                }
            }
        } else {
            console.warn(`Unable to find RowElementKillZone for ${killZone.id}`);
        }
    }

    /**
     *
     * @param killZone
     * @private
     */
    _onKillZoneSaved(killZone) {
        console.assert(this instanceof CommonMapsKillZonesSidebar, 'this is not a CommonMapsKillZonesSidebar', this);

        // On save, add the row first time 'round
        if (this._getRowElementKillZone(killZone) === null) {
            let self = this;

            // Add the killzone to our list
            this._addKillZone(killZone);

            // Listen to changes in the killzone
            killZone.register([KillZone.SIGNALS.KILLZONE_ENEMYADDED, KillZone.SIGNALS.KILLZONE_ENEMYREMOVED, KillZone.SIGNALS.KILLZONE_ENEMIESCHANGED, KillZone.SIGNALS.KILLZONE_SPELLSCHANGED, MapObject.SIGNALS.OBJECT_CHANGED], this, function (killZoneChangedEvent) {
                // Ignore killzones that haven't saved yet
                if (killZoneChangedEvent.context.id <= 0) {
                    return;
                }

                // Don't perform this when mass-saving - that is handled already and causes a big slowdown
                let isMassSave = killZoneChangedEvent.data.hasOwnProperty('mass_save') && killZoneChangedEvent.data.mass_save;

                if (!isMassSave) {
                    self._onKillZoneStateChanged(killZoneChangedEvent.context);
                }
            });
        }
    }

    /**
     *
     * @param killZone
     * @private
     */
    _onKillZoneStateChanged(killZone) {
        console.assert(this instanceof CommonMapsKillZonesSidebar, 'this is not a CommonMapsKillZonesSidebar', this);

        // Do not change the sidebar as we're refreshing the map; that's pointless (lots of adds/removes going on)
        if (!this.map.isRefreshingMap()) {
            this._refreshKillZone(killZone);
        }
    }

    /**
     * User clicked on the "New pull" button in the sidebar
     * @private
     */
    _onNewKillZoneClicked() {
        let killZoneMapObjectGroup = this.map.mapObjectGroupManager.getKillZoneMapObjectGroup();
        let killZone = killZoneMapObjectGroup.createNewPull();
        if (killZone === null) {
            return;
        }

        this.map.setMapState(new EditKillZoneEnemySelection(this.map, killZone));
    }

    _draggedKillZoneRow() {
        console.assert(this instanceof CommonMapsKillZonesSidebar, 'this is not a CommonMapsKillZonesSidebar', this);

        this._dragHasSwitchedOrder = true;
    }

    _dragStop() {
        console.assert(this instanceof CommonMapsKillZonesSidebar, 'this is not a CommonMapsKillZonesSidebar', this);

        if (this._dragHasSwitchedOrder) {
            /** @type KillZoneMapObjectGroup */
            let killZoneMapObjectGroup = this.map.mapObjectGroupManager.getKillZoneMapObjectGroup();

            let $killZonesContainerChildren = $('#killzones_container').children('.map_killzonessidebar_killzone');
            let count = 1;
            for (let index in $killZonesContainerChildren) {
                if ($killZonesContainerChildren.hasOwnProperty(index)) {
                    let $killZoneRow = $($killZonesContainerChildren[index]);
                    let id = parseInt($killZoneRow.data('id'));

                    // NaN check, there's a mirror created and inserted in the container, this filters it out
                    if (id === id && !$killZoneRow.attr('class').includes('draggable-mirror') && !$killZoneRow.attr('class').includes('draggable--original')) {
                        let killZone = killZoneMapObjectGroup.findMapObjectById(id);
                        console.assert(killZone instanceof KillZone, 'Unable to find killZone!', $killZoneRow);

                        // Re-set the indices
                        killZone.setIndex(count);
                        count++;
                    }
                }
            }

            // Update after all indices are set, otherwise cumulative enemy forces will not be correct
            this._updatePullTexts();

            // As killzones are switched around, the floor switch indicators should be updated
            this._rebuildFloorSwitches();

            // If the gradient should be retained, do it
            if (/** @type {MapContextDungeonRoute} */ (getState().getMapContext()).getPullGradientApplyAlways()) {
                killZoneMapObjectGroup.applyPullGradient();
            }

            killZoneMapObjectGroup.massSave(['index', 'color'], function () {

            });
        }
        this._dragHasSwitchedOrder = false;
    }

    /**
     * Asks before deleting every pull of the route, naming the deletion on the confirm button.
     * @private
     */
    _confirmDeleteAllPulls() {
        let self = this;

        showConfirmYesCancel(lang.get('js.killzone_sidebar_delete_all_pulls_confirm_label'), function () {
            /** @type KillZoneMapObjectGroup */
            let killZoneMapObjectGroup = self.map.mapObjectGroupManager.getKillZoneMapObjectGroup();

            killZoneMapObjectGroup.deleteAll(() => self._rebuildFloorSwitches());
        }, null, {
            yesLabel: lang.get('js.killzone_sidebar_delete_all_pulls_confirm_yes'),
            yesClass: 'btn btn-danger me-1',
            cancelClass: 'btn btn-secondary',
        });
    }

    /**
     *
     * @returns {import('@simonwep/pickr').default|null}
     */
    getCurrentlyActiveColorPicker() {
        return this._currentlyActiveColorPicker;
    }

    /**
     *
     * @param {import('@simonwep/pickr').default|null} colorpicker
     */
    setCurrentlyActiveColorPicker(colorpicker) {
        this._currentlyActiveColorPicker = colorpicker;
    }

    /**
     *
     */
    activate() {
        super.activate();

        console.assert(this instanceof CommonMapsKillZonesSidebar, 'this is not a CommonMapsKillZonesSidebar', this);

        let mapContext = getState().getMapContext();

        this.map = getState().getDungeonMap();

        let self = this;

        this.sidebar.activate();

        if (this.map.options.edit) {
            this.pullWorkBench.activate();
        }

        // Setup new pull button
        $(this.options.newKillZoneSelector).unbind('click').bind('click', this._newPullClicked.bind(this));

        $(this.options.killZonesPullsSettingsMapNumberStyleSelector).bind('change', function () {
            getState().setMapNumberStyle($(this).is(':checked') ? NUMBER_STYLE_PERCENTAGE : NUMBER_STYLE_ENEMY_FORCES);
        });

        $(this.options.killZonesPullsSettingsNumberStyleSelector).bind('change', function () {
            getState().setKillZonesNumberStyle($(this).is(':checked') ? NUMBER_STYLE_PERCENTAGE : NUMBER_STYLE_ENEMY_FORCES);
        });

        $(this.options.killZonesPullsSettingsDeleteAllSelector).unbind('click').bind('click', this._confirmDeleteAllPulls.bind(this));

        // This must be the longest variable name I've ever made :)
        $(this.options.killZonesPullsSettingsPullsSidebarFloorSwitchVisibilitySelector).bind('change', function () {
            getState().setPullsSidebarFloorSwitchVisibility($(this).is(':checked'));
        });

        getState().register(StateManager.SIGNALS.KILLZONESNUMBERSTYLE_CHANGED, this, function () {
            self._updatePullTexts();
        });

        getState().register(StateManager.SIGNALS.PULLSSIDEBARFLOORSWITCHVISIBILITY_CHANGED, this, function () {
            self._rebuildFloorSwitches();
        });

        this.map.register(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, this, function (mapStateChangedEvent) {
            // Update the UI based on the new map states
            let previousMapState = mapStateChangedEvent.data.previousMapState;
            if (previousMapState instanceof EnemySelection) {
                self._selectKillZone(/** @type {KillZone} */ (previousMapState.getMapObject()), false);
            }

            let newMapState = mapStateChangedEvent.data.newMapState;
            if (newMapState instanceof EnemySelection) {
                self._selectKillZone(/** @type {KillZone} */ (newMapState.getMapObject()), true);
            }
        });

        let killZoneMapObjectGroup = this.map.mapObjectGroupManager.getKillZoneMapObjectGroup();
        // User interface action created a new killzone
        killZoneMapObjectGroup.register(KillZoneMapObjectGroup.SIGNALS.KILLZONE_NEW, this, function (killZoneCreatedEvent) {
            // We do not know the ID before this so we cannot scroll to the new killzone instantly
            self._newPullKillZone = killZoneCreatedEvent.data.newKillZone;
        });
        killZoneMapObjectGroup.register([MapObjectGroup.SIGNALS.OBJECT_ADD, MapObjectGroup.SIGNALS.SAVE_SUCCESS], this, function (killZoneSaveSuccessEvent) {
            // Ignore killzones that haven't saved yet
            if (killZoneSaveSuccessEvent.data.object.id <= 0) {
                return;
            }

            self._onKillZoneSaved(killZoneSaveSuccessEvent.data.object);
        });
        // If the killzone was deleted, get rid of our display too
        killZoneMapObjectGroup.register(MapObjectGroup.SIGNALS.OBJECT_DELETED, this, function (killZoneDeletedEvent) {
            let killZone = killZoneDeletedEvent.data.object;
            // Add the killzone to our list
            self._removeKillZone(killZone);

            // If the killzone switched floors, we gotta rebuild the floor switches.
            if (!killZoneDeletedEvent.data.mass_delete) {
                self._rebuildFloorSwitches();
            }

            // Stop listening to changes in the killzone
            killZone.unregister([KillZone.SIGNALS.KILLZONE_ENEMYADDED, KillZone.SIGNALS.KILLZONE_ENEMYREMOVED, KillZone.SIGNALS.KILLZONE_ENEMIESCHANGED, KillZone.SIGNALS.KILLZONE_SPELLSCHANGED, MapObject.SIGNALS.OBJECT_CHANGED], self);
        });

        killZoneMapObjectGroup.register([
            KillZoneMapObjectGroup.SIGNALS.KILLZONE_OBSOLETEENEMYCHANGED
        ], this, function (overpulledEnemyChangedEvent) {
            self._refreshKillZone(overpulledEnemyChangedEvent.data.killzone);
        });

        console.assert(killZoneMapObjectGroup.isInitialized(), 'KillZoneMapObjectGroup must be initialized!', this);

        if (mapContext instanceof MapContextDungeonRoute) {
            $('#killzones_description_container').show();
            $('#killzones_description').html(
                mapContext.getDescription()
            );
        }

        $('#killzones_loading').hide();
        if (_.size(killZoneMapObjectGroup.objects) === 0) {
            $('#killzones_no_pulls').show();
        } else {
            // Load all existing killzones
            for (let key in killZoneMapObjectGroup.objects) {
                self._onKillZoneSaved(killZoneMapObjectGroup.objects[key]);
            }
        }

        $('#killzones_new_pull').on('click', this._onNewKillZoneClicked.bind(this));

        if (this.map.options.edit) {
            this._draggable = new Draggable.Sortable(document.querySelectorAll('#killzones_container'), {
                draggable: '.map_killzonessidebar_killzone',
                distance: 5
            });
            this._draggable.on('drag:out', self._draggedKillZoneRow.bind(self));
            this._draggable.on('drag:stop', self._dragStop.bind(self));
            // let events = ['drag:start', 'drag:move', 'drag:over', 'drag:over:container', 'drag:out', 'drag:out:container', 'drag:stop', 'drag:pressure'];
            // for (let index in events) {
            //     this._draggable.on(events[index], function () {
            //         console.log(events[index]);
            //     });
            // }
        }

        if (this.options.defaultState > 1 && $('#map').width() > this.options.defaultState) {
            this.sidebar.showSidebar();
        }

        $(document).off('keydown.killzonessidebar').on('keydown.killzonessidebar', this._onDocumentKeyDown.bind(this));
    }

    /**
     * Whether a keyboard event should be left alone because the user is typing, has a dialog open or is using a shortcut.
     * @param {KeyboardEvent|JQuery.KeyDownEvent} keyEvent
     * @returns {boolean}
     * @private
     */
    _shouldIgnoreKeyEvent(keyEvent) {
        if (keyEvent.ctrlKey || keyEvent.metaKey || keyEvent.altKey) {
            return true;
        }

        if ($(keyEvent.target).closest('input, textarea, select, [contenteditable]').length > 0) {
            return true;
        }

        return $('.modal.show').length > 0 || this.map.hasPopupOpen();
    }

    /**
     * Cycles through the pulls with A/D or [/].
     * @param {KeyboardEvent|JQuery.KeyDownEvent} keyEvent
     * @private
     */
    _onDocumentKeyDown(keyEvent) {
        console.assert(this instanceof CommonMapsKillZonesSidebar, 'this is not a CommonMapsKillZonesSidebar', this);

        if (typeof keyEvent.key !== 'string') {
            return;
        }

        let key = keyEvent.key.toLowerCase();
        let direction = null;
        if (key === 'a' || key === '[') {
            direction = -1;
        } else if (key === 'd' || key === ']') {
            direction = 1;
        }

        if (direction === null || this._shouldIgnoreKeyEvent(keyEvent)) {
            return;
        }

        this._selectAdjacentKillZone(direction);
    }

    /**
     * Finds the pull next to the given one, ordered by pull index.
     * @param {KillZone|null} currentKillZone The currently selected pull, if any.
     * @param {Number} direction 1 for the next pull, -1 for the previous pull.
     * @returns {KillZone|null}
     * @private
     */
    _getAdjacentKillZone(currentKillZone, direction) {
        let killZones = _.sortBy(_.values(this.map.mapObjectGroupManager.getKillZoneMapObjectGroup().objects), 'index');

        if (currentKillZone === null) {
            return (direction > 0 ? _.first(killZones) : _.last(killZones)) ?? null;
        }

        let result = null;
        if (direction > 0) {
            result = _.find(killZones, (killZone) => killZone.index > currentKillZone.index);
        } else {
            result = _.findLast(killZones, (killZone) => killZone.index < currentKillZone.index);
        }

        return result ?? null;
    }

    /**
     * Selects the pull next to the selected one, focuses the map on it and scrolls it into view in the sidebar.
     * @param {Number} direction 1 for the next pull, -1 for the previous pull.
     * @private
     */
    _selectAdjacentKillZone(direction) {
        let mapState = this.map.getMapState();

        let currentKillZone = null;
        if (mapState instanceof EditKillZoneEnemySelection ||
            mapState instanceof ViewKillZoneEnemySelection ||
            mapState instanceof SelectKillZoneEnemySelectionOverpull) {
            currentKillZone = mapState.getMapObject();
        } else if (mapState !== null) {
            // Some other tool is active (drawing, for example) - do not cancel it
            return;
        }

        let newSelectedKillZone = this._getAdjacentKillZone(currentKillZone, direction);
        if (!(newSelectedKillZone instanceof KillZone)) {
            return;
        }

        let newMapState = null;
        let mapContext = getState().getMapContext();
        if (mapContext instanceof MapContextLiveSession && mapContext.mayMarkOverpulls()) {
            newMapState = new SelectKillZoneEnemySelectionOverpull(this.map, newSelectedKillZone);
        } else if (this.map.options.edit) {
            newMapState = new EditKillZoneEnemySelection(this.map, newSelectedKillZone, mapState);
        } else {
            newMapState = new ViewKillZoneEnemySelection(this.map, newSelectedKillZone);
        }
        this.map.setMapState(newMapState);

        this.map.focusOnKillZone(newSelectedKillZone);

        let rowElement = document.getElementById(`map_killzonessidebar_killzone_${newSelectedKillZone.id}`);
        if (rowElement !== null) {
            rowElement.scrollIntoView({block: 'nearest'});
        }
    }

    /**
     *
     */
    cleanup() {
        console.assert(this instanceof CommonMapsKillZonesSidebar, 'this is not a CommonMapsKillZonesSidebar', this);

        this.map.unregister(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, this);
        // this.map.unregister(DungeonMap.SIGNALS.MAP_BEFOREREFRESH, this);
        let killZoneMapObjectGroup = this.map.mapObjectGroupManager.getKillZoneMapObjectGroup();
        killZoneMapObjectGroup.unregister([MapObjectGroup.SIGNALS.OBJECT_ADD, MapObjectGroup.SIGNALS.OBJECT_DELETED, KillZoneMapObjectGroup.SIGNALS.KILLZONE_NEW, KillZoneMapObjectGroup.SIGNALS.KILLZONE_OVERPULLEDENEMYADDED, KillZoneMapObjectGroup.SIGNALS.KILLZONE_OVERPULLEDENEMYREMOVED], this);

        getState().unregister(StateManager.SIGNALS.KILLZONESNUMBERSTYLE_CHANGED, this);

        $(document).off('keydown.killzonessidebar');
    }
}
