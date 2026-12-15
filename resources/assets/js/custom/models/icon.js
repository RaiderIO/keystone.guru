// @ts-nocheck
import {DungeonMap} from '../dungeonmap.js';
import {IconVisual} from '../iconvisuals/iconvisual.js';
import {StateManager} from '../statemanager.js';
import {Attribute} from './attribute.js';
import {MapObject} from './mapobject.js';
import {MapIconType} from './static/mapicontype.js';
import {VersionableMapObject} from './versionablemapobject.js';

/**
 * @property {Number} floor_id
 * @property {Number} map_icon_type_id
 * @property {Number} lat
 * @property {Number} lng
 * @property {Number} permanent_tooltip
 * @property {String} comment
 */
export class Icon extends VersionableMapObject {
    constructor(map, layer, options) {
        super(map, layer, options);

        let self = this;

        /** @type {IconVisual} */
        this.visual = this._createVisual(map);

        this.setMapIconType(getState().getMapContext().getUnknownMapIconType(), false);
        this.label = '';

        this.setSynced(false);
        this.register(MapObject.SIGNALS.OBJECT_CHANGED, this, this._onObjectChanged.bind(this));
        this.map.register(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, this, function (mapStateChangedEvent) {
            if (mapStateChangedEvent.data.previousMapState instanceof EditMapState ||
                mapStateChangedEvent.data.previousMapState instanceof EnemySelection ||
                mapStateChangedEvent.data.newMapState instanceof EditMapState ||
                mapStateChangedEvent.data.newMapState instanceof EnemySelection ||
                mapStateChangedEvent.data.previousMapState instanceof DeleteMapState ||
                mapStateChangedEvent.data.newMapState instanceof DeleteMapState) {
                self._refreshVisual();
            }
        });
        getState().register(StateManager.SIGNALS.FLOORID_CHANGED, this, this._onFloorIdChanged.bind(this));
        getState().register(StateManager.SIGNALS.MAPZOOMLEVEL_CHANGED, this, function () {
            self._refreshVisual();
        });
    }

    /**
     * Called when the floor changes. Subclasses extend this rather than registering for the signal again.
     * @param {object} floorIdChangedEvent
     * @protected
     */
    _onFloorIdChanged(floorIdChangedEvent) {
        this._refreshVisual();
    }

    /**
     * @inheritDoc
     */
    _getAttributes(force) {
        console.assert(this instanceof Icon, 'this is not an Icon', this);

        if (this._cachedAttributes !== null && !force) {
            return this._cachedAttributes;
        }

        let self = this;
        let mapIconTypes = getState().getMapContext().getStaticMapIconTypes();

        let editableMapIconTypes = [];
        for (let i in mapIconTypes) {
            // Only editable types!
            if (mapIconTypes.hasOwnProperty(i)) {
                let mapIconType = mapIconTypes[i];
                if (mapIconType.isEditable()) {
                    // Generate html if necessary
                    if (typeof mapIconType.html === 'undefined') {
                        let template = Handlebars.templates['map_map_icon_select_option_template'];

                        // Direct assign to the object that is in the array so we're sure this change sticks for others
                        mapIconType.name = lang.get(`${mapIconType.name}`);
                        mapIconTypes[i].html = template(mapIconType);
                    }

                    editableMapIconTypes.push(mapIconType);
                }
            }
        }

        return this._cachedAttributes = super._getAttributes(force).concat([
            new Attribute({
                name: 'floor_id',
                type: 'int',
                edit: false, // Not directly changeable by user
                default: getState().getCurrentFloor().id
            }),
            new Attribute({
                name: 'map_icon_type_id',
                type: 'select',
                values: editableMapIconTypes,
                default: null,
                live_search: true,
                setter: this.setMapIconTypeId.bind(this)
            }),
            new Attribute({
                name: 'comment',
                type: 'textarea',
                default: ''
            }),
            new Attribute({
                name: 'lat',
                type: 'float',
                edit: false,
                getter: function () {
                    return self.layer.getLatLng().lat;
                }
            }),
            new Attribute({
                name: 'lng',
                type: 'float',
                edit: false,
                getter: function () {
                    return self.layer.getLatLng().lng;
                }
            })
        ]);
    }

    _onObjectChanged() {
        console.assert(this instanceof Icon, 'this is not an Icon', this);

        // Recreate the tooltip
        this.bindTooltip();
        this._refreshVisual();
    }

    /**
     *
     * @protected
     */
    _refreshVisual() {
        this.visual.refresh();
    }

    /**
     * Sets the map icon type ID and refreshes the layer for it.
     * @param {MapIconType} mapIconType
     * @param {boolean} refreshVisual
     */
    setMapIconType(mapIconType, refreshVisual = true) {
        console.assert(this instanceof Icon, 'this is not an Icon', this);
        this.map_icon_type_id = mapIconType.id;
        // Set the icon and refresh the visual
        this.map_icon_type = mapIconType;

        if (refreshVisual) {
            this._refreshVisual();
        }
    }

    /**
     * Sets the map icon type ID and refreshes the layer for it.
     * @param mapIconTypeId
     */
    setMapIconTypeId(mapIconTypeId) {
        console.assert(this instanceof Icon, 'this is not an Icon', this);
        this.map_icon_type_id = mapIconTypeId;

        // Set the icon and refresh the visual
        this.map_icon_type = getState().getMapContext().getMapIconType(parseInt(this.map_icon_type_id));
        this._refreshVisual();
    }

    /**
     * @returns {MapIconType}
     */
    getMapIconType() {
        console.assert(this instanceof Icon, 'this is not a Icon', this);
        console.assert(this.map_icon_type instanceof MapIconType, 'mapIconType is not a MapIconType', this.map_icon_type);
        return this.map_icon_type;
    }

    /**
     * Return the text that is displayed on the label of this Map Icon.
     * @returns {string}
     */
    getDisplayText() {
        console.assert(this instanceof Icon, 'this is not an Icon', this);

        return this.comment !== null && this.comment.length > 0 ? this.comment : this.map_icon_type.name;
    }

    /**
     * @inheritDoc
     */
    isEditable() {
        console.assert(this instanceof Icon, 'this is not an Icon', this);
        return this.map_icon_type.isEditable();
    }

    /**
     * @inheritDoc
     */
    isDeletable() {
        return this.isEditable();
    }

    /**
     * @inheritDoc
     */
    bindTooltip() {
        console.assert(this instanceof Icon, 'this is not an Icon', this);

        this.unbindTooltip();

        this.visual.bindTooltip();
    }

    /**
     * @param {DungeonMap} map
     * @returns {IconVisual}
     * @protected
     */
    _createVisual(map) {
        return new IconVisual(map, this);
    }

    /**
     * @returns {L.Marker|null}
     */
    getVisualLayer() {
        return this.layer;
    }

    /**
     * @returns {MapIconType}
     */
    getVisualMapIconType() {
        return this.map_icon_type;
    }

    /**
     * @returns {String|null} The translated text of the tooltip, or null when the icon has none
     */
    getVisualTooltipText() {
        if ((this.comment !== null && this.comment.length > 0) ||
            (this.map_icon_type !== null && this.map_icon_type.name.length > 0)) {
            return lang.get(this.getDisplayText());
        }

        return null;
    }

    getTooltipOptions() {
        return {};
    }

    toString() {
        return `Icon (${this.comment === null ? '' : this.comment.substring(0, 25)})`;
    }

    cleanup() {
        super.cleanup();

        getState().unregister([StateManager.SIGNALS.FLOORID_CHANGED, StateManager.SIGNALS.MAPZOOMLEVEL_CHANGED], this);
        this.map.unregister(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, this);
        this.unregister(MapObject.SIGNALS.OBJECT_CHANGED, this);
    }
}
