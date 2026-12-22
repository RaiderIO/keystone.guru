import {isColorDark} from '../colorutil.ts';
import {ENEMY_SEASONAL_TYPE_AWAKENED, LEAFLET_PANE_MARKER, c} from '../constants.ts';
import {Signalable} from '../signalable.ts';

/** A map object as the server or Echo sends it, or as the front end passes it to loadMapObject() to create one */
export type RemoteMapObject = Record<string, any>;

/** The user an Echo message about a map object came from. */
export interface EchoMessageUser {
    public_key: string;
    name: string;
    color: string;
}

export class MapObjectGroup<T extends MapObject = MapObject> extends Signalable {
    static SIGNALS = Object.freeze({
        ...Signalable.SIGNALS,
        OBJECT_ADD: 'object:add',
        OBJECT_CHANGED: 'object:changed',
        OBJECT_DELETED: 'object:deleted',
        SAVE_BEFORESEND: 'save:beforesend',
        SAVE_SUCCESS: 'save:success',
        DELETE_SUCCESS: 'delete:success',
        LOADCOMPLETE: 'loadcomplete',
        MAPOBJECT_SHOWN: 'mapobject:shown',
        MAPOBJECT_HIDDEN: 'mapobject:hidden',
        OBJECT_LAYERCHANGED: 'object:layerchanged',
        VISIBILITY_CHANGED: 'visibility:changed',
    });

    declare manager: MapObjectGroupManager;
    declare names: string[];
    declare editable: boolean;
    /** The FontAwesome icon of this group; a group the user cannot toggle may have none */
    declare fa_class?: string;
    // Assigned by reset(), which the constructor calls before a subclass can set its own fields
    declare objects: Record<string, T>;
    declare layerGroup: L.LayerGroup;
    declare _initialized: boolean;
    declare _visible: boolean;

    constructor(manager: MapObjectGroupManager, names: string | string[], editable: boolean = false) {
        super();
        // Ensure its an array
        if (typeof names === 'string') {
            names = [names];
        }
        // MapObjectGroupManager resolves through window: importing it here would close an import cycle that
        // evaluates every subclass's `extends MapObjectGroup` while MapObjectGroup is still uninitialised.
        console.assert(manager instanceof MapObjectGroupManager, 'this is not a MapObjectGroupManager', this);
        console.assert(typeof names === 'object', 'name is not an object', this);
        console.assert(typeof editable === 'boolean', 'editable is not a boolean', this);

        this.manager = manager;
        this.names = names;
        this.editable = editable;

        this.reset();

        let self = this;

        // Callback to when the manager has received data from the server
        this.manager.map.register(DungeonMap.SIGNALS.MAP_BEFOREREFRESH, this, this._onBeforeRefresh.bind(this));
        // Whenever the map refreshes, we need to add ourselves to the map again
        this.manager.map.register(DungeonMap.SIGNALS.MAP_REFRESH, this, (function () {
            // Rebuild the layer group
            self.layerGroup = self._createLayerGroup();
        }).bind(this));
        getState().getMapContext().register(MapContext.SIGNALS.TEEMING_CHANGED, this, () => this._updateVisibility());
        getState().getMapContext().register(MapContext.SIGNALS.DUNGEONDIFFICULTY_CHANGED, this, () => this._updateVisibility());

        if (!(this.manager.map instanceof AdminDungeonMap)) {
            getState().getMapContext().register(MapContext.SIGNALS.SEASONALINDEX_CHANGED, this, this._seasonalIndexChanged.bind(this));
        }
    }

    /**
     * @protected
     */
    _getMapPane(): string {
        return LEAFLET_PANE_MARKER;
    }

    /**
     * @protected
     */
    _createLayerGroup(): L.LayerGroup {
        return new L.LayerGroup([], {
            pane: this._getMapPane()
        });
    }

    /**
     * True when this group's objects are drawn on a canvas rather than put on the map as their own layers.
     */
    isCanvasRendered(): boolean {
        return false;
    }

    /**
     * @protected
     */
    _getRawObjects(): RemoteMapObject[] {
        console.error('Implement _getRawObjects()!');
        return undefined!;
    }

    /**
     * Triggered when the seasonal index was changed.
     * @private
     */
    _seasonalIndexChanged(seasonalIndexChangedEvent: {data: {seasonalIndex: number | null}}) {
        console.assert(this instanceof MapObjectGroup, 'this is not a MapObjectGroup', this);

        for (let key in this.objects) {
            let mapObject = this.objects[key];
            if (mapObject.hasOwnProperty('seasonal_index') && mapObject.seasonal_index !== null) {
                // Only hide/show awakened enemies based on their seasonal index
                if (!mapObject.hasOwnProperty('seasonal_type') || mapObject.seasonal_type === ENEMY_SEASONAL_TYPE_AWAKENED) {
                    this.setMapObjectVisibility(mapObject, mapObject.seasonal_index === seasonalIndexChangedEvent.data.seasonalIndex);
                }
            }
        }
    }

    /**
     * Checks if map objects should be visible and update the visibility as necessary according to it.
     * @param force Null to let map object decide for itself, true/false to force
     * @protected
     */
    _updateVisibility(force: boolean | null = null) {
        console.assert(this instanceof MapObjectGroup, 'this is not a MapObject', this);

        for (let key in this.objects) {
            let mapObject = this.objects[key];
            // Set this map object to be visible or not
            this.setMapObjectVisibility(mapObject, force === null ? mapObject.shouldBeVisible() : force);
        }
    }

    /**
     * @protected
     */
    _onBeforeRefresh() {
        console.assert(this instanceof MapObjectGroup, 'this is not a MapObjectGroup', this);

        // Remove any layers that were added before
        this._hideAllMapObjects();

        // Do not use this.setVisibility(false), this will interfere with the Map Elements selector (hide/show this map object group)
        this._updateVisibility(false);
    }

    /**
     * Removes all objects' layer from the map layer.
     * @protected
     */
    _hideAllMapObjects() {
        console.assert(this instanceof MapObjectGroup, 'this is not a MapObjectGroup', this);

        // Remove any layers that were added before
        for (let key in this.objects) {
            let mapObject = this.objects[key];
            // Remove all layers
            if (mapObject.layer !== null) {
                // Clean it up properly
                this.setMapObjectVisibility(mapObject, false);
            }
        }
    }

    /**
     * @protected
     */
    _getOptions(remoteMapObject: RemoteMapObject): Record<string, any> {
        return {};
    }

    /**
     * Converts a vertices_json string to a list of [lat, lng] points.
     * @protected
     */
    _verticesJsonToPoints(verticesJson: string | null | undefined): L.LatLngTuple[] {
        let points: L.LatLngTuple[] = [];

        if (typeof verticesJson === 'string') {
            let vertices = JSON.parse(verticesJson);

            for (let j = 0; j < vertices.length; j++) {
                let vertex = vertices[j];
                points.push([vertex.lat, vertex.lng]);
            }
        }

        return points;
    }

    /**
     * @protected
     */
    _createLayer(remoteMapObject: RemoteMapObject): L.Layer | null {
        console.error('override the _createLayer function!');
        return undefined!;
    }

    /**
     * @protected
     */
    _createMapObject(layer: L.Layer | null, options: Record<string, any> = {}): T {
        console.error('override the _createMapObject function!');
        return undefined!;
    }

    /**
     * @protected
     */
    _updateMapObject(remoteMapObject: RemoteMapObject, mapObject: T, options: Record<string, any> = {}): T {
        console.assert(this instanceof MapObjectGroup, 'this is not an MapObjectGroup', this);
        console.assert(mapObject instanceof MapObject, 'mapObject is not of type MapObject', mapObject);
        console.assert(typeof options === 'object', 'options is not of type Object', options);

        // If the lat/lng is now null, the layer has no right to exist anymore
        if (remoteMapObject.lat === null || remoteMapObject.lng === null) {
            this.setLayerToMapObject(null, mapObject);
        }
        // Otherwise, if it has a layer, update its position
        else if (mapObject.layer !== null) {
            (mapObject.layer as L.Marker).setLatLng(L.latLng(remoteMapObject.lat, remoteMapObject.lng));
        }

        return mapObject;
    }

    /**
     * Restores an object that was received from the server/Echo.
     *
     * @param layer Optional layer that was created already
     * @param user The user that created this object (if done from Echo)
     */
    loadMapObject(remoteMapObject: RemoteMapObject, layer: L.Layer | null = null, user: EchoMessageUser | null = null): T {
        console.assert(this instanceof MapObjectGroup, 'this is not a MapObjectGroup', this);

        let mapObject = this.findMapObjectById(remoteMapObject.id);
        let options = this._getOptions(remoteMapObject);

        if (mapObject === null) {
            mapObject = this._createNewMapObject(remoteMapObject.id ?? -1, layer === null ? this._createLayer(remoteMapObject) : layer, options);
        } else {
            mapObject = this._updateMapObject(remoteMapObject, mapObject, options);
        }

        mapObject.loadRemoteMapObject(remoteMapObject);

        // If id is not set we're creating a new Map Object from the map; at this point we should not sync
        // since the ID still needs to be generated from the server.
        // Sometimes, mapObject.id is 'undefined', for example MDT enemies. This simply means a MapObject is not dealing
        // with IDs, but we still want to fire the Synced event at some point.
        if (mapObject.id > 0) {
            mapObject.setSynced(true);
        }

        // Show echo notification or not
        this._showReceivedFromEcho(mapObject, user);

        return mapObject;
    }

    /**
     * @private
     */
    _getMapObjectKey(id: number): string {
        console.assert(typeof id === 'number' || typeof id === 'string', 'id is not a Number', id);

        return `${this.names[0]}-${id}`;
    }

    _createNewMapObject(id: number, layer: L.Layer | null, options: Record<string, any>): T {
        console.assert(this instanceof MapObjectGroup, 'this is not a MapObjectGroup', this);

        let mapObject = this._createMapObject(layer, options);
        mapObject.id = id;
        if (layer !== null) {
            mapObject.onLayerInit();
        }

        let mapObjectKey = this._getMapObjectKey(mapObject.id);
        if (this.objects.hasOwnProperty(mapObjectKey)) {
            console.error(`Overriding map object, this is probably not good!`, mapObjectKey);
        }

        this.objects[mapObjectKey] = mapObject;

        // Make us listen to their changes
        mapObject.register(MapObject.SIGNALS.OBJECT_INITIALIZED, this, (this._onObjectInitialized).bind(this));
        mapObject.register(MapObject.SIGNALS.OBJECT_CHANGED, this, (this._onObjectChanged).bind(this));
        mapObject.register(MapObject.SIGNALS.OBJECT_DELETED, this, (this._onObjectDeleted).bind(this));
        mapObject.register(MapObject.SIGNALS.SAVE_BEFORESEND, this, (this._onObjectSaveBeforeSend).bind(this));
        mapObject.register(MapObject.SIGNALS.SAVE_SUCCESS, this, (this._onObjectSaveSuccess).bind(this));
        mapObject.register(MapObject.SIGNALS.DELETE_SUCCESS, this, (this._onObjectDeleteSuccess).bind(this));

        return mapObject;
    }

    /**
     * @protected
     */
    _showReceivedFromEcho(localMapObject: T, user: EchoMessageUser | null = null) {
        console.assert(this instanceof MapObjectGroup, 'this is not a MapObjectGroup', this);

        if (getState().isEchoEnabled() && user !== null && getState().getUser().public_key !== user.public_key) {
            let fontClass = '';

            // Must be a hex color
            if (user.color.indexOf('#') === 0) {
                // Check if the user's color is 'dark' or 'light'. When it's dark we want a white font, black otherwise.
                fontClass = isColorDark(user.color) ? 'text-white' : 'text-dark';
            }

            // @TODO This should NOT use this layer but instead a new layer somehow
            let layer = localMapObject.layer;
            if (localMapObject instanceof KillZone) {
                // First layer should contain the polygon that is displayed
                layer = localMapObject.visual.enemyConnectionsLayerGroup!.getLayers().length > 0 ? localMapObject.visual.enemyConnectionsLayerGroup!.getLayers()[0] : null;
            }

            if (layer !== null) {
                let oldTooltip = layer.getTooltip();
                let oldTooltipLayerId = layer._leaflet_id;

                // Leaflet renders string tooltip content as HTML
                let tooltip = layer.bindTooltip(Handlebars.escapeExpression(user.name), {
                    permanent: true, className: `echo_user_${user.public_key}_tooltip ${fontClass}`, direction: 'top'
                });

                // Fadeout after some time
                setTimeout(function () {
                    tooltip.closeTooltip();

                    // Do not re-bind a tooltip that shouldn't be there permanently
                    if (typeof oldTooltip !== 'undefined' && oldTooltip.options !== null && !oldTooltip.options.className!.includes('user_color_') && // And only if the layer is still the same - don't start adding ghost tooltips
                        // The layer COULD have been changed at this time (killzones are notorious for this)
                        (localMapObject.layer !== null && localMapObject.layer._leaflet_id === oldTooltipLayerId)) {
                        // Rebind killzone pull index tooltip
                        localMapObject.layer.bindTooltip(oldTooltip._content, oldTooltip.options);
                    }
                }, c.map.echo.tooltipFadeOutTimeoutMs);
            } else {
                console.warn('Unable to display echo received action to user, layer was null', localMapObject);
            }
        }
    }

    /**
     * Called whenever a map object is initialized for the first time
     * @private
     */
    _onObjectInitialized(objectInitializedEvent: {context: T}) {
        console.assert(this instanceof MapObjectGroup, 'this is not a MapObjectGroup', this);

        let mapObject = objectInitializedEvent.context;

        this.signal(MapObjectGroup.SIGNALS.OBJECT_ADD, {object: mapObject, objectgroup: this});

        // Hide the objects if they're not visible by default
        if (!mapObject.isDefaultVisible()) {
            this.setMapObjectVisibility(mapObject, false);
        }
    }

    /**
     * Called whenever an object we created has finished wrapping up and is now synced
     * @protected
     */
    _onObjectChanged(objectChangedEvent: {context: T}) {
        console.assert(this instanceof MapObjectGroup, 'this is not a MapObjectGroup', this);

        this.signal(MapObjectGroup.SIGNALS.OBJECT_CHANGED, {object: objectChangedEvent.context, objectgroup: this});
    }

    /**
     * Called whenever an object has deleted itself.
     * @protected
     */
    _onObjectDeleted(objectDeletedEvent: {context: T, data: {mass_delete?: boolean}}) {
        console.assert(this instanceof MapObjectGroup, 'this is not a MapObjectGroup', this);

        let mapObject = objectDeletedEvent.context;

        if (mapObject.layer !== null) {
            this.layerGroup.removeLayer(mapObject.layer);
            this.manager.map.leafletMap.removeLayer(mapObject.layer);
            // Clean it up properly
            mapObject.setVisible(false);
        }

        // Remove it from our records
        let newObjects: Record<string, T> = {};
        for (let key in this.objects) {
            let objectCandidate = this.objects[key];
            if (objectCandidate.id !== mapObject.id) {
                newObjects[key] = objectCandidate;
            }
        }
        this.objects = newObjects;

        // Fire the event
        this.signal(MapObjectGroup.SIGNALS.OBJECT_DELETED, {
            object: mapObject, objectgroup: this, mass_delete: objectDeletedEvent.data.mass_delete === true
        });

        // Not _really_ required but doing it anyways
        mapObject.unregister(MapObject.SIGNALS.OBJECT_INITIALIZED, this);
        mapObject.unregister(MapObject.SIGNALS.OBJECT_CHANGED, this);
        mapObject.unregister(MapObject.SIGNALS.OBJECT_DELETED, this);
        mapObject.unregister(MapObject.SIGNALS.SAVE_BEFORESEND, this);
        mapObject.unregister(MapObject.SIGNALS.SAVE_SUCCESS, this);
    }

    /**
     * Called when an object in our map object group is saved to the server
     * @private
     */
    _onObjectSaveBeforeSend(mapObjectBeforeSendEvent: {context: T}) {
        this.signal(MapObjectGroup.SIGNALS.SAVE_BEFORESEND, {object: mapObjectBeforeSendEvent.context, objectgroup: this});
    }


    /**
     * Called when an object in our map object group is saved to the server
     * @private
     */
    _onObjectSaveSuccess(mapObjectSaveSuccessEvent: {context: T}) {
        let mapObject = mapObjectSaveSuccessEvent.context;

        // Correct the key if the ID changed - this object was saved with a -1 key before, and now it needs to be set to
        // -<id> instead so that we can retrieve the object later
        let existingKey = this._findMapObjectKeyById(mapObject.id);
        let newKey = this._getMapObjectKey(mapObject.id);

        if (existingKey !== newKey) {
            delete this.objects[existingKey!];
            this.objects[newKey] = mapObject;
        }

        this.signal(MapObjectGroup.SIGNALS.SAVE_SUCCESS, {object: mapObject, objectgroup: this});
    }


    /**
     * Gives access to the raw JSON received fromm the server when a map object is deleted.
     * @private
     */
    _onObjectDeleteSuccess(mapObjectDeleteSuccessEvent: {data: Record<string, any>}) {
        this.signal(MapObjectGroup.SIGNALS.DELETE_SUCCESS, $.extend({}, mapObjectDeleteSuccessEvent.data, {objectgroup: this}));
    }


    /**
     * Loads MapObjects into this MapObjectGroup
     */
    load() {
        console.assert(this instanceof MapObjectGroup, 'this is not a MapObjectGroup', this);
        console.assert(!this._initialized, 'MapObjectGroup already loaded; cannot load again!', this);

        if (!this._initialized) {
            // Get the objects that we need to load
            let mapObjects = this._getRawObjects();

            console.assert(typeof mapObjects === 'object', 'mapObjects is not an array', mapObjects);

            // Now draw the map objects on the map
            for (let i = 0; i < mapObjects.length; i++) {
                this.loadMapObject(mapObjects[i]);
            }

            this._initialized = true;

            this.signal(MapObjectGroup.SIGNALS.LOADCOMPLETE);
        }
    }

    /**
     * Called whenever the floor is changed and the map object groups need to update their elements to show new ones.
     */
    update() {
        console.assert(this instanceof MapObjectGroup, 'this is not a MapObjectGroup', this);
        console.assert(this._initialized, 'MapObjectGroup is not yet loaded loaded!', this);

        if (this._initialized) {
            // Set it to be visible if it was
            this.setVisibility(this._visible);
        }
    }

    /**
     * Set the visibility of an individual object.
     */
    setMapObjectVisibility(mapObject: T, visible: boolean) {
        console.assert(this instanceof MapObjectGroup, 'this is not a MapObjectGroup', this);

        if (!this._visible && visible) {
            // console.warn(`Unable to make map object visible - the MapObjectGroup is hidden`, mapObject);
        }
        else if (mapObject.layer !== null) {
            if (visible) {
                if (!this.layerGroup.hasLayer(mapObject.layer)) {
                    this.layerGroup.addLayer(mapObject.layer);
                }
                // Trigger this on the object
                mapObject.setVisible(true);

                this.signal(MapObjectGroup.SIGNALS.MAPOBJECT_SHOWN, {object: mapObject, objectgroup: this, visible: true});
            } else {
                if (this.layerGroup.hasLayer(mapObject.layer)) {
                    this.layerGroup.removeLayer(mapObject.layer);
                }
                // Trigger this on the object
                mapObject.setVisible(false);

                this.signal(MapObjectGroup.SIGNALS.MAPOBJECT_HIDDEN, {object: mapObject, objectgroup: this, visible: false});
            }
        }
    }

    isInitialized(): boolean {
        console.assert(this instanceof MapObjectGroup, 'this is not a MapObjectGroup', this);

        return this._initialized;
    }

    /**
     * Checks if a map object is visible on the map or not.
     */
    isMapObjectVisible(mapObject: T): boolean {
        console.assert(this instanceof MapObjectGroup, 'this is not a MapObjectGroup', this);

        return this.layerGroup.hasLayer(mapObject.layer!);
    }

    /**
     * Returns true if a local object with ID -1 is currently in-flight (created but not yet synced with the server).
     */
    hasPendingObject(): boolean {
        console.assert(this instanceof MapObjectGroup, 'this is not a MapObjectGroup', this);
        return this.objects.hasOwnProperty(this._getMapObjectKey(-1));
    }

    /**
     * Finds an object in this map object group by its ID.
     */
    findMapObjectById(id: number): T | null {
        console.assert(this instanceof MapObjectGroup, 'this is not a MapObjectGroup', this);
        let result = null;

        if (id > 0) {
            result = this.objects[this._getMapObjectKey(id)] ?? null;
        }

        return result;
    }

    /**
     * @private
     */
    _findMapObjectKeyById(id: number): string | null {
        let result = null;

        for (let key in this.objects) {
            let objectCandidate = this.objects[key];
            if (objectCandidate.id === id) {
                result = key;
                break;
            }
        }

        return result;
    }

    /**
     * Sets a layer to an existing map object.
     */
    setLayerToMapObject(layer: L.Layer | null, mapObject: T) {
        console.assert(this instanceof MapObjectGroup, 'this is not a MapObjectGroup', this);
        console.assert(mapObject.id <= 0 || this.findMapObjectById(mapObject.id) !== null, 'mapObject is not part of this MapObjectGroup', mapObject);

        // Unset previous layer
        let oldLayer = mapObject.layer;
        if (mapObject.layer !== null) {
            // If it had a tooltip make sure to unset it so it doesn't get left over
            mapObject.layer.unbindTooltip();
            this.layerGroup.removeLayer(mapObject.layer);
            mapObject.layer = null;
            mapObject.setVisible(false);
        }

        // Set new layer (if user wants to)
        if (layer !== null) {
            mapObject.layer = layer;
            this.layerGroup.addLayer(mapObject.layer);
            mapObject.setVisible(true);
            mapObject.onLayerInit();
        }

        if (oldLayer !== layer) {
            this.signal(MapObjectGroup.SIGNALS.OBJECT_LAYERCHANGED, {
                object: mapObject, oldLayer: oldLayer, newLayer: mapObject.layer, objectgroup: this
            });
        }
    }

    onNewLayerCreated(layer: L.Layer): T {
        console.assert(this instanceof MapObjectGroup, 'this was not a MapObjectGroup', this);

        let createdMapObject = this.loadMapObject({id: -1}, layer);

        // Make sure it's visible on the map
        this.setMapObjectVisibility(createdMapObject, true);

        return createdMapObject;
    }

    /**
     * True if the object group is shown, false if it is hidden.
     */
    isShown(): boolean {
        console.assert(this instanceof MapObjectGroup, 'this was not a MapObjectGroup', this);
        return typeof this.manager.map.leafletMap !== 'undefined' && this.manager.map.leafletMap.hasLayer(this.layerGroup);
    }

    /**
     * Sets the visibility of this entire map object group
     */
    setVisibility(visible: boolean) {
        console.assert(this instanceof MapObjectGroup, 'this was not a MapObjectGroup', this);

        this._visible = visible;

        if (this.layerGroup !== null) {
            let added = (!this.isShown() && visible);
            let removed = (this.isShown() && !visible);
            if (added) {
                this.signal(MapObjectGroup.SIGNALS.VISIBILITY_CHANGED, {visible: true});
            } else if (removed) {
                this.signal(MapObjectGroup.SIGNALS.VISIBILITY_CHANGED, {visible: false});
            }

            // When true, let objects decide for themselves, when false, hide everything
            this._updateVisibility(visible ? null : false);
        }
    }

    /**
     * Checks if this map object group is toggleable by the user or not.
     */
    isUserToggleable(): boolean {
        console.assert(this instanceof MapObjectGroup, 'this was not a MapObjectGroup', this);

        return true;
    }

    clear() {
        // Bring all layers we just created to the front
        for (let key in this.objects) {
            this.setLayerToMapObject(null, this.objects[key]);
            this.objects[key].cleanup();
            this.objects[key].localDelete();
        }
    }

    reset(): this {
        this.clear();

        // False initially when not loaded anything in yet (from server). True after the initial loading.
        this._initialized = false;

        // May be set depending on which map object groups are hidden or not
        this.setVisibility(true);

        this.objects = {};
        this.layerGroup = this._createLayerGroup();

        return this;
    }
}
