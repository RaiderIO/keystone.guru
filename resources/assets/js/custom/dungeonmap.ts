import {c, DUNGEON_ALGETHAR_ACADEMY, DUNGEON_THE_NEXUS, MAP_OBJECT_GROUP_NAMES, MAP_OBJECT_GROUP_WALK_GRAPH} from './constants.ts';
import {EnemyForcesManager} from './enemyforces/enemyforcesmanager.ts';
import {LiveSessionEnemyForcesManager} from './enemyforces/livesessionenemyforcesmanager.ts';
import {EnemyVisualManager} from './enemyvisuals/enemyvisualmanager.ts';
import {LiveSessionStateManager} from './mapcontext/livesessionstatemanager.ts';
import {MapContextDungeonExplore} from './mapcontext/mapcontextdungeonexplore.ts';
import {MapContextLiveSession} from './mapcontext/mapcontextlivesession.ts';
import {KillZoneMapObjectGroup} from './mapobjectgroups/killzonemapobjectgroup.ts';
import {MapObjectGroup} from './mapobjectgroups/mapobjectgroup.ts';
import {MapObjectGroupManager} from './mapobjectgroups/mapobjectgroupmanager.ts';
import {FacadeFloorNavigationPlugin} from './mapplugins/facadefloornavigationplugin.ts';
import {HeatPlugin} from './mapplugins/heatplugin.ts';
import {PatherPlugin} from './mapplugins/patherplugin.ts';
import {Signalable} from './signalable.ts';
import {StateManager} from './statemanager.ts';
import {getHandlebarsDefaultVariables} from './util.ts';
import type {DrawEvents} from 'leaflet';
import type {Floor} from '../types/mapping.d.ts';
import {ajaxRequest} from './ajaxrequest.ts';
import type {MapControl} from './mapcontrols/mapcontrol.ts';
import type {MapPlugin} from './mapplugins/mapplugin.ts';
import type {SignalEvent} from './signalable.ts';

/** An entry of the faction and teeming selects in the mapping editor's popups */
export interface DungeonMapSelectOption {
    key: string;
    description: string;
}

/** What to show on the map; the Blade views pass more keys than the map itself reads */
export interface DungeonMapShowControls {
    draw: boolean;
    enemyForces: boolean;

    [key: string]: any;
}

/** The options as common/maps/map.blade.php passes them; the defaults that come from a cookie are its raw text */
export interface DungeonMapOptions {
    /** Mapping editor only */
    teemingOptions?: DungeonMapSelectOption[];
    /** Mapping editor only */
    factions?: DungeonMapSelectOption[];
    embed: boolean;
    edit: boolean;
    readonly: boolean;
    sandbox: boolean;
    defaultEnemyDisplayType: string;
    defaultHeatmapShowTooltips: string;
    defaultHeatmapShowOnTop: boolean;
    defaultUnkilledEnemyOpacity: string;
    defaultUnkilledImportantEnemyOpacity: string;
    /** 0 or 1 */
    defaultEnemyAggressivenessBorder: number;
    mapFacadeStyle: string;
    /** The style the page's mapping was converted to */
    mapFacadeStyleForMappingVersion: string;
    /** Whether mapFacadeStyle is forced for this page only (e.g. by an embed) */
    mapFacadeStyleForced: boolean;
    noUI: boolean;
    /** Null keeps the normal width of the lines between pulls */
    killZonePathWeightMultiplier: number | null;
    showControls: DungeonMapShowControls;
    gestureHandling: boolean;
    zoomToContents: boolean;
    hiddenMapObjectGroups: string[];
    defaultZoom: number;
    defaultZoomMax: number;
    showAttribution: boolean;
    assetsBaseUrl: string;
    tilesBaseUrl: string;
    floorId: number;
    /** Whether this page may draw its enemies on a canvas */
    canvasEnemyRenderer: boolean;
    /** How this map draws the walk graph map object group, null to not offer it */
    walkGraphLayerStyle: string | null;
}

/** The answer to applying or discarding an upgrade draft */
interface UpgradeDraftActionResponse {
    warning?: string;
    redirect_url: string;
}

export class DungeonMap extends Signalable {
    static SIGNALS = Object.freeze({
        ...Signalable.SIGNALS,
        MAP_MAPOBJECTGROUPSLOADED: 'map:mapobjectgroupsloaded',
        MAP_BEFOREREFRESH: 'map:beforerefresh',
        MAP_REFRESH: 'map:refresh',
        MAP_MAPSTATECHANGED: 'map:mapstatechanged',
        MAP_PATHERTOGGLED: 'map:pathertoggled',
        ENEMYFORCESCHECKPOINT_MEMBERSCHANGED: 'enemyforcescheckpoint:memberschanged',
    });

    declare _refreshingMap: boolean;
    declare _mapSizedRafId: number | null;
    declare options: DungeonMapOptions;
    /** Not set on a readonly map */
    declare hotkeys: Hotkeys | undefined;
    declare mapObjectGroupManager: MapObjectGroupManager;
    declare enemyVisualManager: EnemyVisualManager;
    declare enemyForcesManager: EnemyForcesManager;
    declare liveSessionStateManager: LiveSessionStateManager | null;
    declare routeOverlayManager: RouteOverlayManager | null;
    declare mapObjects: MapObject[];
    declare mapControls: MapControl[];
    declare mapPlugins: MapPlugin[];
    declare pluginPather: PatherPlugin;
    declare pluginHeat: HeatPlugin;
    declare pluginFacadeFloorNavigation: FacadeFloorNavigationPlugin;
    declare mapState: MapState | null;
    declare mapTileLayer: L.TileLayer | null;
    declare leafletMap: L.Map;
    /** Set by the first refreshLeafletMap(), like editableLayers */
    declare drawnLayers: L.FeatureGroup;
    declare editableLayers: L.FeatureGroup;

    constructor(mapid: string, options: DungeonMapOptions) { // floorID, edit, teeming
        super();
        let self = this;

        this._refreshingMap = false;
        /** requestAnimationFrame handle used while waiting for the map container to gain a non-zero size */
        this._mapSizedRafId = null;

        this.options = options;

        let state = getState();
        let mapContext = state.getMapContext();

        if (!(mapContext instanceof MapContextLiveSession)) {
            if (state.isMapAdmin()) {
                if (mapContext.getMappingVersion().version < mapContext.getDungeonLatestMappingVersion().version) {
                    let template = Handlebars.templates['map_controls_snackbar_mapping_version_outdated'];

                    let data = $.extend({}, getHandlebarsDefaultVariables(), {});

                    state.addSnackbar(template(data));
                }
            } else if (this.options.edit && mapContext.isUpgradeDraft()) {
                // Deliberately NOT gated on the outdated check: findOrCreateDraft() already upgraded the
                // draft, so it is on the newest mapping version and never reads as outdated
                let template = Handlebars.templates['map_controls_snackbar_mapping_version_upgrade_draft'];

                let data = $.extend({}, getHandlebarsDefaultVariables(), {
                    'upgrade_of_url': mapContext.getUpgradeOfDungeonRouteEditUrl(),
                    // The server renders the diff modal only for drafts that a mapping version upgrade produced
                    'has_upgrade_diff': $('#mapping_version_upgrade_diff_modal').length > 0
                });

                state.addSnackbar(template(data));

                this._bindUpgradeDraftSnackbarHandlers(mapContext as MapContextDungeonRoute);
            } else if (this.options.edit && mapContext.getMappingVersion().version < mapContext.getDungeonLatestMappingVersion().version) {
                let template = Handlebars.templates['map_controls_snackbar_mapping_version_upgrade'];

                let data = $.extend({}, getHandlebarsDefaultVariables(), {
                    'upgrade_url': mapContext.getMappingVersionUpgradeUrl(),
                    'has_draft': mapContext.hasUpgradeDraft()
                });

                state.addSnackbar(template(data));
            } else if( mapContext.getDungeon().key === DUNGEON_ALGETHAR_ACADEMY ) {
                let template = Handlebars.templates['map_controls_snackbar_algethar_dragonflight_warning'];

                let data = $.extend({}, getHandlebarsDefaultVariables(), {});

                state.addSnackbar(template(data));
            }
        }

        // Apply the map to our state first thing
        state.setDungeonMap(this);

        // Listen for floor changes
        state.register(StateManager.SIGNALS.FLOORID_CHANGED, this, function (floorIdChangedEvent: SignalEvent) {
            self.refreshLeafletMap(false, floorIdChangedEvent.data.center, floorIdChangedEvent.data.zoom);
        });
        state.register(StateManager.SIGNALS.MAPZOOMSPEED_CHANGED, this, function (mapZoomLevelChangedEvent: SignalEvent) {
            self._applyMapZoomSpeed();
        });

        // How many map objects have returned a success status
        if (!this.options.readonly) {
            this.hotkeys = this._getHotkeys();
        }
        this.mapObjectGroupManager = new MapObjectGroupManager(this, this._getMapObjectGroupNames());
        this.mapObjectGroupManager.register(MapObjectGroupManager.SIGNALS.LOADED, this, function () {
            self.signal(DungeonMap.SIGNALS.MAP_MAPOBJECTGROUPSLOADED);
        });
        this.enemyVisualManager = new EnemyVisualManager(this);
        this.enemyForcesManager = getState().getMapContext() instanceof MapContextLiveSession
            ? new LiveSessionEnemyForcesManager(this)
            : new EnemyForcesManager(this);
        this.liveSessionStateManager = getState().getMapContext() instanceof MapContextLiveSession
            ? new LiveSessionStateManager(this)
            : null;
        /** Set by the page when it draws other routes over the map */
        this.routeOverlayManager = null;

        // Keep track of all objects that are added to the groups through whatever means; put them in the mapObjects array
        for (let i = 0; i < this.mapObjectGroupManager.mapObjectGroups.length; i++) {
            let mapObjectGroup = this.mapObjectGroupManager.mapObjectGroups[i];

            mapObjectGroup.register(MapObjectGroup.SIGNALS.OBJECT_ADD, this, function (addEvent: SignalEvent) {
                let mapObject = addEvent.data.object;
                self.mapObjects.push(mapObject);

                if (mapObject instanceof Enemy && !(self instanceof AdminDungeonMap)) {
                    mapObject.register(Enemy.SIGNALS.ENEMY_CLICKED, self, self._enemyClicked.bind(self));
                }

                if (mapObject instanceof EnemyPack && !(self instanceof AdminDungeonMap)) {
                    mapObject.register(EnemyPack.SIGNALS.ENEMYPACK_CLICKED, self, self._enemyPackClicked.bind(self));
                }
            });

            // Add and remove layers as they are added to the layer
            mapObjectGroup.register(MapObjectGroup.SIGNALS.OBJECT_LAYERCHANGED, this, function (layerChangedEvent: SignalEvent) {
                let mapObject = layerChangedEvent.data.object;

                // Remove the old layer if there was any
                let oldLayer = layerChangedEvent.data.oldLayer;
                if (oldLayer !== null) {
                    if (self.drawnLayers.hasLayer(oldLayer)) {
                        self.drawnLayers.removeLayer(oldLayer);
                    }
                    if (self.editableLayers.hasLayer(oldLayer)) {
                        self.editableLayers.removeLayer(oldLayer);
                    }
                }

                // Add the new layer when we should
                let newLayer = layerChangedEvent.data.newLayer;
                if (newLayer !== null && !layerChangedEvent.data.objectgroup.isCanvasRendered()) {
                    if (mapObject.shouldBeVisible()) {
                        self.drawnLayers.addLayer(newLayer);

                        if (mapObject.isEditable() && layerChangedEvent.data.objectgroup.editable && self.options.edit) {
                            self.editableLayers.addLayer(newLayer);
                        }
                    }
                }
            });

            mapObjectGroup.register(MapObjectGroup.SIGNALS.OBJECT_DELETED, this, function (deletedEvent: SignalEvent) {
                let object = deletedEvent.data.object;
                for (let index in self.mapObjects) {
                    if (self.mapObjects.hasOwnProperty(index)) {
                        let mapObject = self.mapObjects[index];
                        if (mapObject === object) {
                            // Remove it from the list of tracked map objects
                            self.mapObjects.splice(Number(index), 1);
                        }
                    }
                }

                if (object.layer !== null) {
                    self.editableLayers.removeLayer(object.layer);
                    self.drawnLayers.removeLayer(object.layer);
                }

                // Provide functionality for when an enemy gets clicked and we need to create a new killzone for it
                if (object instanceof Enemy && !(self instanceof AdminDungeonMap)) {
                    object.unregister(Enemy.SIGNALS.ENEMY_CLICKED, self);
                }

                if (object instanceof EnemyPack && !(self instanceof AdminDungeonMap)) {
                    object.unregister(EnemyPack.SIGNALS.ENEMYPACK_CLICKED, self);
                }
            });

            // Make sure we don't try to edit layers that aren't visible because they're hidden
            // If we don't do this and we have a hidden object, editing layers will break the moment you try to use it
            mapObjectGroup.register([MapObjectGroup.SIGNALS.MAPOBJECT_SHOWN, MapObjectGroup.SIGNALS.MAPOBJECT_HIDDEN], this, function (visibilityEvent: SignalEvent) {
                let mapObject = visibilityEvent.data.object;
                // If it's visible now and the layer is not added already
                if (mapObject.layer !== null && !visibilityEvent.data.objectgroup.isCanvasRendered()) {
                    if (visibilityEvent.data.visible && !self.drawnLayers.hasLayer(mapObject.layer)) {
                        // Add it
                        self.drawnLayers.addLayer(mapObject.layer);
                        // Only if we may add the layer
                        if (mapObject.isEditable() && visibilityEvent.data.objectgroup.editable && self.options.edit) {
                            self.editableLayers.addLayer(mapObject.layer);
                        }
                    }
                    // If it should not be visible but it's visible now
                    else if (!visibilityEvent.data.visible && self.drawnLayers.hasLayer(mapObject.layer)) {
                        // Remove it from the layer
                        self.drawnLayers.removeLayer(mapObject.layer);
                        self.editableLayers.removeLayer(mapObject.layer);
                    }
                }
            });

            mapObjectGroup.register(MapObjectGroup.SIGNALS.VISIBILITY_CHANGED, this, function (visibilityChangedEvent: SignalEvent) {
                if (visibilityChangedEvent.data.visible) {
                    self.leafletMap.addLayer(visibilityChangedEvent.context.layerGroup);
                } else {
                    self.leafletMap.removeLayer(visibilityChangedEvent.context.layerGroup);
                }
            });
        }

        /** Stores all possible objects that are displayed on the map */
        this.mapObjects = [];
        /** @var Array Stores all UI elements that are drawn on the map */
        this.mapControls = [];

        /** @var Array Any map enhancement through 3rd-party javascript */
        this.mapPlugins = [
            this.pluginPather = new PatherPlugin(this),
            this.pluginHeat = new HeatPlugin(this),
            this.pluginFacadeFloorNavigation = new FacadeFloorNavigationPlugin(this)
        ];
        this.mapState = null;

        this.mapTileLayer = null;

        L.Map.addInitHook('addHandler', 'gestureHandling', GestureHandling.GestureHandling);

        // Create the map object
        this.leafletMap = L.map(mapid, $.extend({
            center: [0, 0] as [number, number],
            // We use a custom draw control, so don't use this
            // drawControl: true,
            // Simple 1:1 coordinates to meters, don't use Mercator or anything like that
            crs: L.CRS.Simple,
            gestureHandling: this.options.gestureHandling
        }, c.map.leafletSettings));
        this._applyMapZoomSpeed();

        // Make sure we can place things in the center of the map
        this._createAdditionalControlPlaceholders();
        // Top left is reserved for the sidebar
        // this.leafletMap.zoomControl.setPosition('topright');

        // Special handling for brush drawing
        this.leafletMap.on(L.Draw.Event.DRAWSTART + ' ' + L.Draw.Event.EDITSTART + ' ' + L.Draw.Event.DELETESTART, function () {
            // Disable pather if we were doing it
            self.togglePather(false);
        });
        this.leafletMap.on(L.Draw.Event.DRAWSTOP, function () {
            // After adding, there may be layers when there were none. Fix the edit/delete tooltips
            refreshTooltips();
        });
        // Set all edited layers to no longer be synced.
        this.leafletMap.on(L.Draw.Event.EDITED, function (e) {
            let layers = (e as DrawEvents.Edited).layers;
            layers.eachLayer(function (layer) {
                let mapObject = self.findMapObjectByLayer(layer) as MapObject;
                console.assert(mapObject instanceof MapObject, 'mapObject is not a MapObject', mapObject);

                // No longer synced
                mapObject.setSynced(false);
                mapObject.save();
            });
        });

        this.leafletMap.on(L.Draw.Event.DELETED, function (e) {
            let layers = (e as DrawEvents.Deleted).layers;
            let layersDeleted = 0;
            let layersLength = 0; // No default function for this

            let layerDeletedFn = function () {
                layersDeleted++;
                if (layersDeleted === layersLength) {
                    showSuccessNotification(lang.get('js.object.deleted'));
                }
            };

            layers.eachLayer(function (layer) {
                let mapObject = self.findMapObjectByLayer(layer) as MapObject;
                console.assert(mapObject instanceof MapObject, 'mapObject is not a MapObject', mapObject);

                if (typeof mapObject.delete === 'function') {
                    mapObject.register(MapObject.SIGNALS.OBJECT_DELETED, self, layerDeletedFn);
                    mapObject.delete();
                } else {
                    console.error(mapObject, ' does not have a delete() function!');
                }

                // Remove from both layers
                self.drawnLayers.removeLayer(layer);
                self.editableLayers.removeLayer(layer);

                layersLength++;
            });

            // After deleting, there may be no layers left. Fix the edit/delete tooltips
            refreshTooltips();
        });

        this.leafletMap.on(L.Draw.Event.DELETESTART, function () {
            self.setMapState(new DeleteMapState(self));
        });
        this.leafletMap.on(L.Draw.Event.DELETESTOP, function () {
            if (self.getMapState() instanceof DeleteMapState) {
                self.setMapState(null);
            }
        });

        this.leafletMap.on(L.Draw.Event.EDITSTART, function () {
            self.setMapState(new EditMapState(self));
        });
        this.leafletMap.on(L.Draw.Event.EDITSTOP, function () {
            if (self.getMapState() instanceof EditMapState) {
                self.setMapState(null);
            }
        });

        // If we created something
        this.leafletMap.on(L.Draw.Event.CREATED, function (event: DrawEvents.Created) {
            // Find the corresponding map object group
            let mapObjectGroup = self.mapObjectGroupManager.getByName(event.layerType);
            if (mapObjectGroup !== null) {
                let mapObject;
                // Catch creating a KillZone - we want to add a layer to an existing KillZone, not create a new KillZone object
                if (mapObjectGroup instanceof KillZoneMapObjectGroup) {
                    let mapState = self.getMapState() as AddKillZoneMapState;
                    console.assert(mapState instanceof AddKillZoneMapState, 'MapState was not in AddKillZoneMapState!', mapState);

                    // Get the killzone that we should add this layer to
                    mapObject = mapState.getMapObject();
                    console.assert(mapObject instanceof KillZone, 'object is not a KillZone!', mapObject);
                    // Apply the layer to the killzone
                    mapObjectGroup.setLayerToMapObject(event.layer, mapObject);

                    // The kill area is drawn - leave AddKillZoneMapState
                    self.setMapState(null);
                } else {
                    mapObject = mapObjectGroup.onNewLayerCreated(event.layer);
                }
                // Save it to server instantly, manually saving is meh
                mapObject.save();
            } else {
                console.warn('Unable to find MapObjectGroup after creating a ' + event.layerType);
            }
        } as L.LeafletEventHandlerFn);

        // Not very pretty but needed for debugging
        let verboseEvents = false;
        if (verboseEvents) {
            this.leafletMap.on('layeradd', function (e) {
                console.log('layeradd', e);
            });

            this.leafletMap.on(L.Draw.Event.CREATED, function (e) {
                console.log(L.Draw.Event.CREATED, e);
            });
            this.leafletMap.on(L.Draw.Event.EDITED, function (e) {
                console.log(L.Draw.Event.EDITED, e);
            });
            this.leafletMap.on(L.Draw.Event.DELETED, function (e) {
                console.log(L.Draw.Event.DELETED, e);
            });
            this.leafletMap.on(L.Draw.Event.DRAWSTART, function (e) {
                console.log(L.Draw.Event.DRAWSTART, e);
            });
            this.leafletMap.on(L.Draw.Event.DRAWSTOP, function (e) {
                console.log(L.Draw.Event.DRAWSTOP, e);
            });
            this.leafletMap.on(L.Draw.Event.DRAWVERTEX, function (e) {
                console.log(L.Draw.Event.DRAWVERTEX, e);
            });
            this.leafletMap.on(L.Draw.Event.EDITSTART, function (e) {
                console.log(L.Draw.Event.EDITSTART, e);
            });
            this.leafletMap.on(L.Draw.Event.EDITMOVE, function (e) {
                console.log(L.Draw.Event.EDITMOVE, e);
            });
            this.leafletMap.on(L.Draw.Event.EDITRESIZE, function (e) {
                console.log(L.Draw.Event.EDITRESIZE, e);
            });
            this.leafletMap.on(L.Draw.Event.EDITVERTEX, function (e) {
                console.log(L.Draw.Event.EDITVERTEX, e);
            });
            this.leafletMap.on(L.Draw.Event.EDITSTOP, function (e) {
                console.log(L.Draw.Event.EDITSTOP, e);
            });
            this.leafletMap.on(L.Draw.Event.DELETESTART, function (e) {
                console.log(L.Draw.Event.DELETESTART, e);
            });
            this.leafletMap.on(L.Draw.Event.DELETESTOP, function (e) {
                console.log(L.Draw.Event.DELETESTOP, e);
            });
            this.leafletMap.on(L.Draw.Event.TOOLBAROPENED, function (e) {
                console.log(L.Draw.Event.TOOLBAROPENED, e);
            });
            this.leafletMap.on(L.Draw.Event.TOOLBARCLOSED, function (e) {
                console.log(L.Draw.Event.TOOLBARCLOSED, e);
            });
            this.leafletMap.on(L.Draw.Event.MARKERCONTEXT, function (e) {
                console.log(L.Draw.Event.MARKERCONTEXT, e);
            });
        }

        this.leafletMap.on('zoomend', function () {
            if (typeof self.leafletMap !== 'undefined') {
                // Propagate to any other listeners
                getState().setMapZoomLevel(self.leafletMap.getZoom());
            }
        });
    }

    /**
     * Wires the Apply/Discard buttons of the upgrade draft snackbar. Both post over ajax - CSRF is
     * installed globally through $.ajaxSetup, so no hand rolled form (and no @csrf) is needed - and both
     * sit behind a confirm, since neither can be undone.
     *
     * @private
     */
    _bindUpgradeDraftSnackbarHandlers(mapContext: MapContextDungeonRoute) {
        let bindUpgradeDraftAction = function (selector: string, url: string | null, confirmMessage: string) {
            // The server emits these urls as null unless the route really is a draft, so a client that
            // somehow reaches this branch anyway still cannot post anything
            if (url === null) {
                return;
            }

            let posting = false;

            $(selector).unbind('click').bind('click', function () {
                // These are anchors, not buttons, so there is no disabled state to lean on
                if (posting || !confirm(confirmMessage)) {
                    return;
                }

                posting = true;

                ajaxRequest<UpgradeDraftActionResponse>({
                    type: 'POST',
                    url: url,
                    dataType: 'json',
                    success: function (json) {
                        // A refused action answers with a warning and a redirect back to this same draft;
                        // following it would reload the page and drop the warning unseen
                        if (typeof json.warning === 'string' && json.warning !== '') {
                            posting = false;
                            showWarningNotification(json.warning);
                            return;
                        }

                        window.location.href = json.redirect_url;
                    },
                    error: function () {
                        posting = false;
                    }
                });
            });
        };

        bindUpgradeDraftAction(
            '.upgrade_draft_apply',
            mapContext.getMappingVersionUpgradeApplyUrl(),
            lang.get('js.mapping_version_upgrade_apply_confirm')
        );
        bindUpgradeDraftAction(
            '.upgrade_draft_discard',
            mapContext.getMappingVersionUpgradeDiscardUrl(),
            lang.get('js.mapping_version_upgrade_discard_confirm')
        );
    }

    /**
     * Set the map to be interactive or not. https://gis.stackexchange.com/a/54925
     * @private
     */
    _setMapInteraction(enabled: boolean) {
        console.assert(this instanceof DungeonMap, 'this is not a DungeonMap', this);

        if (enabled) {
            this.leafletMap.dragging.enable();
            this.leafletMap.touchZoom.enable();
            this.leafletMap.doubleClickZoom.enable();
            this.leafletMap.scrollWheelZoom.enable();
            this.leafletMap.boxZoom.enable();
            this.leafletMap.keyboard.enable();
            if (this.leafletMap.tap) this.leafletMap.tap.enable();
            document.getElementById('map')!.style.cursor = 'grab';
        } else {
            this.leafletMap.dragging.disable();
            this.leafletMap.touchZoom.disable();
            this.leafletMap.doubleClickZoom.disable();
            this.leafletMap.scrollWheelZoom.disable();
            this.leafletMap.boxZoom.disable();
            this.leafletMap.keyboard.disable();
            if (this.leafletMap.tap) this.leafletMap.tap.disable();
            document.getElementById('map')!.style.cursor = 'default';
        }
    }

    _applyMapZoomSpeed() {
        console.assert(this instanceof DungeonMap, 'this is not a DungeonMap', this);

        if (this.leafletMap !== null) {
            L.setOptions(this.leafletMap, {
                wheelPxPerZoomLevel: c.map.settings.wheelPxPerZoomLevelMax - (
                    (c.map.settings.wheelPxPerZoomLevelMax - c.map.settings.wheelPxPerZoomLevelMin) *
                    (getState().getMapZoomSpeed() / 100)
                )
            });
        }
    }

    /**
     * Someone clicked on an enemy
     * @private
     */
    _enemyClicked(enemyClickedEvent: SignalEvent) {
        console.assert(this instanceof DungeonMap, 'this is not a DungeonMap', this);

        let killZoneMapObjectGroup = this.mapObjectGroupManager.getKillZoneMapObjectGroup();

        let enemy = enemyClickedEvent.context;
        let currentMapState = this.getMapState();

        // If we selected an enemy
        // A falsy killZoneMapObjectGroup means this page has no pulls at all (e.g. Explore mode,
        // the heatmap, or an admin tool) - nothing below is meaningful without one.
        if (getState().getMapContext() instanceof MapContextLiveSession) {
            this.liveSessionStateManager!.toggleKeptEnemy(enemy);
        } else if (!killZoneMapObjectGroup) {

        } else if (EditKillZoneEnemySelection.isEnemySelectable(enemy)) {
            let shiftKeyPressed = enemyClickedEvent.data.clickEvent.originalEvent.shiftKey;
            let ctrlKeyPressed = enemyClickedEvent.data.clickEvent.originalEvent.ctrlKey;

            // If part of a pack, select the pack instead of creating a new one
            let selectedEnemyExistingKillZone = enemy.getKillZone();

            // When ctrl is pressed, we need to add it to a new pull. When you have another pull, enemy:selected is fired
            // instead of enemy:clicked and the event is handled that way instead
            if (this.mapState === null && ctrlKeyPressed && this.options.edit) {
                // Add it to a new pull
                let newKillZone = killZoneMapObjectGroup.createNewPull([enemy.id]);
                if (newKillZone === null) {
                    return;
                }

                this.setMapState(new EditKillZoneEnemySelection(this, newKillZone, this.getMapState()));
            } else if (selectedEnemyExistingKillZone instanceof KillZone && this.mapState === null && !shiftKeyPressed) {
                // Only when we're not doing anything right now
                if (this.options.edit) {
                    this.setMapState(new EditKillZoneEnemySelection(this, selectedEnemyExistingKillZone));
                } else {
                    this.setMapState(new ViewKillZoneEnemySelection(this, selectedEnemyExistingKillZone));
                }
            }
            // Shift click creates a new pack always
            else if (this.options.edit && (this.mapState === null || (this.mapState instanceof EditKillZoneEnemySelection && shiftKeyPressed))) {
                // Create a new pack instead

                // Add ourselves to this new pull
                let enemyIds: number[] = [];
                // Add all buddies in this pack to the list of ids (if any)
                let packBuddies = enemy.getPackBuddies();
                packBuddies.push(enemy);

                for (let index in packBuddies) {
                    if (packBuddies.hasOwnProperty(index)) {
                        enemyIds.push(packBuddies[index].id);
                    }
                }

                // Create a new pull; all UI will update based on the events fired here.
                let selectedKillZone = currentMapState instanceof EditKillZoneEnemySelection ? currentMapState.getMapObject() : null;
                let newKillZone = killZoneMapObjectGroup.createNewPull(enemyIds, selectedKillZone);
                if (newKillZone === null) {
                    return;
                }

                this.setMapState(new EditKillZoneEnemySelection(this, newKillZone, this.getMapState()));
            }
        }
    }

    /**
     * Someone clicked on an enemy pack polygon
     * @private
     */
    _enemyPackClicked(enemyPackClickedEvent: SignalEvent) {
        console.assert(this instanceof DungeonMap, 'this is not a DungeonMap', this);

        let enemyPack: EnemyPack = enemyPackClickedEvent.context;
        let clickEvent = enemyPackClickedEvent.data.clickEvent;

        let enemyMapObjectGroup = this.mapObjectGroupManager.getEnemyMapObjectGroup()!;

        // Find the first visible enemy in the pack to act as a delegate for all click logic
        let representativeEnemy = null;
        for (let i = 0; i < enemyPack.rawEnemies.length; i++) {
            let enemy = enemyMapObjectGroup.findMapObjectById(enemyPack.rawEnemies[i].id);
            if (enemy !== null && enemy.shouldBeVisible()) {
                representativeEnemy = enemy;
                break;
            }
        }

        if (representativeEnemy === null) {
            return;
        }

        // Simulate the same click the enemy itself would have fired - all existing pull/overpull logic handles the rest
        if (this.getMapState() instanceof EnemySelection && representativeEnemy.selectable && !clickEvent.originalEvent.shiftKey) {
            representativeEnemy.signal(Enemy.SIGNALS.ENEMY_SELECTED, {clickEvent: clickEvent});
        } else {
            representativeEnemy.signal(Enemy.SIGNALS.ENEMY_CLICKED, {clickEvent: clickEvent});
        }
    }

    /**
     * Get the current HotKeys object used for binding actions to hotkeys.
     * @private
     */
    _getHotkeys(): Hotkeys {
        console.assert(this instanceof DungeonMap, 'this is not a DungeonMap', this);

        return new Hotkeys(this);
    }

    /**
     * https://stackoverflow.com/questions/33614912/how-to-locate-leaflet-zoom-control-in-a-desired-position/33621034
     * @private
     */
    _createAdditionalControlPlaceholders() {
        console.assert(this instanceof DungeonMap, 'this is not a DungeonMap', this);

        let corners = this.leafletMap._controlCorners,
            l = 'leaflet-',
            container = this.leafletMap._controlContainer;

        function createCorner(vSide: string, hSide: string) {
            let className = l + vSide + ' ' + l + hSide;

            corners[vSide + hSide] = L.DomUtil.create('div', className, container);
        }

        createCorner('verticalcenter', 'left');
        createCorner('verticalcenter', 'right');

        createCorner('top', 'horizontalcenter');
        createCorner('bottom', 'horizontalcenter');
    }

    /**
     *
     * @protected
     */
    _getMapObjectGroupNames(): string[] {
        console.assert(this instanceof DungeonMap, 'this is not a DungeonMap', this);

        let hiddenMapObjectGroups = this.options.hiddenMapObjectGroups ?? [];
        if (!this.options.walkGraphLayerStyle) {
            hiddenMapObjectGroups = hiddenMapObjectGroups.concat([MAP_OBJECT_GROUP_WALK_GRAPH]);
        }

        // Remove the hidden groups from the list of available groups
        return _.difference(MAP_OBJECT_GROUP_NAMES, hiddenMapObjectGroups);
    }

    /**
     * Create instances of all controls that will be added to the map (UI on the map itself)
     * @protected
     */
    _getMapControls(editableLayers: L.FeatureGroup): MapControl[] {
        console.assert(this instanceof DungeonMap, 'this is not a DungeonMap', this);

        let mapControls: MapControl[] = [];
        // No UI = no map controls at all
        if (!this.options.noUI) {
            if (this.options.edit && !this.options.readonly && this.options.showControls.draw) {
                mapControls.push(new DrawControls(this, editableLayers));
            }

            let state = getState();
            let mapContext = state.getMapContext();

            // Defined in sitescripts
            // noinspection JSUnresolvedReference
            if (isUserAdmin) {
                mapControls.push(new AdminPanelControls(this));
            }

            // Only when enemy forces are relevant in their display (not in a view)
            if (!state.isMapAdmin() && !(mapContext instanceof MapContextDungeonExplore)) {
                if (mapContext.isDungeonSpeedrunEnabled()) {
                    mapControls.push(new DungeonSpeedrunRequiredNpcsControls(this));
                } else if (this.options.showControls.enemyForces) {
                    mapControls.push(new EnemyForcesControls(this));
                }
            }
            if (!this.options.embed) {
                // mapControls.push(new EnemyVisualControls(this));
            }

            if (this.options.edit &&
                mapContext.getDungeon().key === DUNGEON_THE_NEXUS) {
                mapControls.push(new FactionDisplayControls(this));
            }

            if (state.isEchoEnabled()) {
                mapControls.push(new EchoControls(this));
            }

            // result.push(new AdDisplayControls(this));
        }

        return mapControls;
    }

    /**
     * Runs the callback once the Leaflet map has a non-zero size, forcing a re-measure when the
     * container was not laid out yet. Runs synchronously when the map is already sized.
     * @private
     */
    _whenMapSized(callback: () => void) {
        console.assert(this instanceof DungeonMap, 'this is not a DungeonMap', this);

        // Cancel a gate still pending from a previous refresh so a stale callback never runs.
        if (this._mapSizedRafId !== null) {
            window.cancelAnimationFrame(this._mapSizedRafId);
            this._mapSizedRafId = null;
        }

        // Fast path: Leaflet already knows a non-zero size (e.g. a floor change after first load).
        if (this.leafletMap.getSize().x > 0) {
            callback();

            return;
        }

        let self = this;
        let attempt = function () {
            self._mapSizedRafId = null;

            // Leaflet caches its size and only recomputes on invalidateSize(), so poll the container
            // width directly to detect when the browser has actually laid the map out.
            if (self.leafletMap.getContainer().clientWidth > 0) {
                self.leafletMap.invalidateSize();
                callback();
            } else {
                self._mapSizedRafId = window.requestAnimationFrame(attempt);
            }
        };

        this._mapSizedRafId = window.requestAnimationFrame(attempt);
    }

    _addMapControls(editableLayers: L.FeatureGroup) {
        console.assert(this instanceof DungeonMap, 'this is not a DungeonMap', this);

        // Remove existing map controls
        for (let i = 0; i < this.mapControls.length; i++) {
            this.mapControls[i].cleanup();
        }

        this.mapControls = this._getMapControls(editableLayers);

        for (let i = 0; i < this.mapControls.length; i++) {
            this.mapControls[i].addControl();
        }
    }

    hasPopupOpen(): boolean {
        console.assert(this instanceof DungeonMap, 'this is not a DungeonMap', this);
        let result = false;
        for (let i = 0; i < this.mapObjects.length; i++) {
            let mapObject = this.mapObjects[i];
            if (mapObject.layer !== null) {
                let popup = mapObject.layer.getPopup();
                if (typeof popup !== 'undefined' && popup !== null && popup.isOpen()) {
                    result = true;
                    break;
                }
            }
        }
        return result;
    }

    /**
     * Finds a floor by id.
     */
    getFloorById(floorId: number): Floor | false {
        console.assert(this instanceof DungeonMap, 'this is not a DungeonMap', this);
        let result: Floor | false = false;

        let floors = getState().getMapContext().getVisibleFloors();
        for (let i = 0; i < floors.length; i++) {
            let floor = floors[i];
            if (floor.id === floorId) {
                result = floor;
                break;
            }
        }

        return result;
    }

    /**
     * Finds a map object by means of a Leaflet layer.
     * @param layer The layer you want the map object for.
     */
    findMapObjectByLayer(layer: L.Layer): MapObject | false {
        console.assert(this instanceof DungeonMap, 'this is not a DungeonMap', this);

        let result: MapObject | false = false;
        for (let i = 0; i < this.mapObjects.length; i++) {
            let mapObject = this.mapObjects[i];
            if (mapObject.layer === layer) {
                result = mapObject;
                break;
            }
        }
        return result;
    }

    /**
     * Refreshes the leaflet map
     */
    refreshLeafletMap(clearMapState: boolean = true, center: L.LatLngExpression | null = null, zoom: number | null = null) {
        console.assert(this instanceof DungeonMap, 'this is not a DungeonMap', this);

        this._refreshingMap = true;

        this.signal(DungeonMap.SIGNALS.MAP_BEFOREREFRESH, {dungeonmap: this});

        // If we were doing anything, we're no longer doing it
        if (clearMapState) {
            this.setMapState(null);
        }

        if (this.mapTileLayer !== null) {
            this.leafletMap.removeLayer(this.mapTileLayer);
        }
        this.leafletMap.setView(center ?? [-128, 192], zoom ?? this.options.defaultZoom);

        let tileSize = L.point(c.map.settings.tileWidth, c.map.settings.tileHeight);
        let currentFloor = getState().getCurrentFloor() as Floor;
        let floorMaxZoomLevel = currentFloor.zoom_max ?? this.options.defaultZoomMax;
        let zoomSizeFactor = Math.pow(2, floorMaxZoomLevel);
        let southWest = this.leafletMap.unproject([0, tileSize.y * zoomSizeFactor], floorMaxZoomLevel);
        let northEast = this.leafletMap.unproject([tileSize.x * zoomSizeFactor, 0], floorMaxZoomLevel);

        let dungeonData = getState().getMapContext().getDungeon();
        this.mapTileLayer = new MapTileLayer(`${this.options.tilesBaseUrl}/${dungeonData.expansion!.key}/${dungeonData.key}/${currentFloor.index}/{z}/{x}_{y}.webp`, {
            maxNativeZoom: c.map.leafletSettings.maxNativeZoom,
            maxZoom: floorMaxZoomLevel,
            attribution: 'Map data © Blizzard Entertainment',
            tileSize: tileSize,
            edgeBufferTiles: 1,
            noWrap: true,
            continuousWorld: true,
            bounds: new L.LatLngBounds(southWest, northEast)
        }).addTo(this.leafletMap);

        this.leafletMap.setMaxZoom(floorMaxZoomLevel);

        // if( typeof this.drawnLayers !== 'undefined' ) {
        //     this.leafletMap.removeLayer(this.drawnLayers);
        // }
        // if( typeof this.editableLayers !== 'undefined' ) {
        //     this.leafletMap.removeLayer(this.editableLayers);
        // }

        this.editableLayers = new L.FeatureGroup();
        // Refresh the list of drawn items
        this.drawnLayers = new L.FeatureGroup();

        this.leafletMap.addLayer(this.drawnLayers);
        this.leafletMap.addLayer(this.editableLayers);

        // If we confirmed editing something..
        this.redrawMapContents();

        // Show/hide the attribution
        if (!this.options.showAttribution) {
            $('.leaflet-control-attribution').hide();
        }

        // Plugins such as the heatmap size their Leaflet layers to the map container. On first load the
        // map initializes synchronously (DOMContentLoaded) before #map is laid out, so its size can be 0 —
        // a canvas sized to 0 crashes (IndexSizeError). Defer (re)loading plugins until the map is sized.
        this._whenMapSized(() => {
            for (let index in this.mapPlugins) {
                this.mapPlugins[index].removeFromMap();
            }

            for (let index in this.mapPlugins) {
                this.mapPlugins[index].addToMap();
            }
        });

        // Add new controls; we're all loaded now and user should now be able to edit their route
        this._addMapControls(this.editableLayers);

        // Used for preview image generation
        if (this.options.zoomToContents) {
            this.leafletMap.fitBounds(this.drawnLayers.getBounds());
        }

        refreshTooltips();

        if ($('#finished_loading').length === 0) {
            $('body').append(
                jQuery('<div>').attr('id', 'finished_loading')
            );
        }


        this._refreshingMap = false;
    }

    redrawMapContents() {
        console.assert(this instanceof DungeonMap, 'this is not a DungeonMap', this);

        this.signal(DungeonMap.SIGNALS.MAP_REFRESH, {dungeonmap: this});
    }

    isRefreshingMap(): boolean {
        return this._refreshingMap;
    }

    /**
     * Gets the current enemy selection instance.
     */
    getMapState(): MapState | null {
        console.assert(this instanceof DungeonMap, 'this is not a DungeonMap', this);

        return this.mapState;
    }

    /**
     * Sets the current map state to a new state.
     */
    setMapState(mapState: MapState | null) {
        console.assert(this instanceof DungeonMap, 'this is not a DungeonMap', this);
        console.assert(mapState instanceof MapState || mapState === null, 'mapState is not a MapState|null', mapState);

        // Stop if necessary
        if (this.mapState instanceof MapState && this.mapState.isStarted() && !this.mapState.isStopped()) {
            this.mapState.stop();
        }

        // Start new map state
        let previousMapState = this.mapState;
        this.mapState = mapState;
        // Enemy tooltips don't play nice with the yellow selection border or generic editing -
        // suppressed here (a single class, see the .map_enemy_tooltip CSS rule) rather than by
        // toggling each Enemy's Leaflet tooltip binding: Leaflet's own bindTooltip()/
        // unbindTooltip() leaks a raw DOM 'focus' listener on every unbind that it never removes
        // (Tooltip.js's _addFocusListenersOnLayer has no null-guard), which used to crash on the
        // next click once _tooltip was null.
        $(this.leafletMap.getContainer()).toggleClass(
            'map_enemy_tooltips_suppressed',
            this.mapState instanceof MapState && this.mapState.disablesTooltips()
        );
        this.signal(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, {previousMapState: previousMapState, newMapState: this.mapState});
        if (this.mapState instanceof MapState) {
            this.mapState.start();
        }
    }

    /**
     * Checks if sandbox mode is currently enabled or not.
     */
    isSandboxModeEnabled(): boolean {
        console.assert(this instanceof DungeonMap, 'this is not a DungeonMap', this);

        return this.options.sandbox && this.options.edit;
    }

    /**
     * Toggle pather to be enabled or not.
     */
    togglePather(enabled: boolean) {
        console.assert(this instanceof DungeonMap, 'this is not a DungeonMap', this);

        this.pluginPather.toggle(enabled);
    }

    refreshPather() {
        console.assert(this instanceof DungeonMap, 'this is not a DungeonMap', this);

        this.pluginPather.refresh();
    }

    /**
     * Focuses the map on a killzone
     */
    focusOnKillZone(killZone: KillZone) {
        console.assert(this instanceof DungeonMap, 'this is not a DungeonMap', this);
        console.assert(killZone instanceof KillZone, 'killZone is not a KillZone', this);

        // Cache the zoom level
        let currentZoomLevel = getState().getMapZoomLevel();

        // Switch floors if the floor is not on the current map
        let floorIds = killZone.getFloorIds();

        let animate = c.map.killzone.selectionSetViewOptions.animate;
        if (floorIds.length > 0 && !floorIds.includes((getState().getCurrentFloor() as Floor).id)) {
            getState().setFloorId(floorIds[0]);
            // Don't animate when we switch floors - we're already disoriented so may as well make it quick
            animate = false;
        }

        // Center the map to this killzone
        if (killZone.enemies.length > 0 && killZone.isVisible()) {
            this.leafletMap.setView(
                killZone.getLayerCenteroid(),
                currentZoomLevel,
                $.extend({}, c.map.killzone.selectionSetViewOptions, {animate: animate})
            );
        }
    }
}


// let amount = 16;// 8192 / space
// for (let x = 0; x <= amount; x++) {
//     for (let y = 0; y <= amount; y++) {
//         L.marker(this.leafletMap.unproject([x * (6144 / amount), y * (4096 / amount)], this.leafletMap.getMaxZoom())).addTo(this.leafletMap);
//     }
// }

// L.marker(southWest).addTo(this.leafletMap);
// L.marker(northEast).addTo(this.leafletMap);

// var geoJsonTest = new L.geoJson(geojsonFeature, {
//     coordsToLatLng: function (newcoords) {
//         return (map.unproject([newcoords[1], newcoords[0]], map.getMaxZoom()));
//     },
//     pointToLayer: function (feature, coords) {
//         return L.circleMarker(coords, geojsonMarkerOptions);
//     }
// });
