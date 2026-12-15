import {DungeonMap} from '../dungeonmap.js';
import {IconVisual} from '../iconvisuals/iconvisual.js';
import {StateManager} from '../statemanager.js';
import {Attribute} from './attribute.ts';
import {MapObject, type MapObjectOptions} from './mapobject.ts';
import {MapIconType} from './static/mapicontype.ts';
import {VersionableMapObject} from './versionablemapobject.ts';
import type {Floor} from '../../types/mapping.d.ts';

export class Icon extends VersionableMapObject {
    declare visual: IconVisual;
    declare layer: L.Marker | null;
    declare floor_id: number;
    declare map_icon_type_id: number | string | null;
    declare map_icon_type: MapIconType;
    declare permanent_tooltip: number;
    declare comment: string | null;

    constructor(map: DungeonMap, layer: L.Marker | null, options: MapObjectOptions) {
        super(map, layer, options);

        let self = this;

        this.visual = this._createVisual(map);

        this.setMapIconType(getState().getMapContext().getUnknownMapIconType(), false);
        this.label = '';

        this.setSynced(false);
        this.register(MapObject.SIGNALS.OBJECT_CHANGED, this, this._onObjectChanged.bind(this));
        this.map.register(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, this, function (mapStateChangedEvent: {data: {previousMapState: unknown, newMapState: unknown}}) {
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
     */
    _onFloorIdChanged(floorIdChangedEvent: unknown): void {
        this._refreshVisual();
    }

    /**
     * @inheritDoc
     */
    _getAttributes(force: boolean = false): Attribute[] {
        console.assert(this instanceof Icon, 'this is not an Icon', this);

        if (this._cachedAttributes !== null && !force) {
            return this._cachedAttributes;
        }

        let self = this;
        let mapIconTypes: MapIconType[] = getState().getMapContext().getStaticMapIconTypes();

        let editableMapIconTypes: MapIconType[] = [];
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
                default: (getState().getCurrentFloor() as Floor).id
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
                    return self.layer!.getLatLng().lat;
                }
            }),
            new Attribute({
                name: 'lng',
                type: 'float',
                edit: false,
                getter: function () {
                    return self.layer!.getLatLng().lng;
                }
            })
        ]);
    }

    _onObjectChanged(): void {
        console.assert(this instanceof Icon, 'this is not an Icon', this);

        // Recreate the tooltip
        this.bindTooltip();
        this._refreshVisual();
    }

    _refreshVisual(): void {
        this.visual.refresh();
    }

    /**
     * Sets the map icon type ID and refreshes the layer for it.
     */
    setMapIconType(mapIconType: MapIconType, refreshVisual: boolean = true): void {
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
     */
    setMapIconTypeId(mapIconTypeId: number | string | null): void {
        console.assert(this instanceof Icon, 'this is not an Icon', this);
        this.map_icon_type_id = mapIconTypeId;

        // Set the icon and refresh the visual
        this.map_icon_type = getState().getMapContext().getMapIconType(parseInt(this.map_icon_type_id as string));
        this._refreshVisual();
    }

    getMapIconType(): MapIconType {
        console.assert(this instanceof Icon, 'this is not a Icon', this);
        console.assert(this.map_icon_type instanceof MapIconType, 'mapIconType is not a MapIconType', this.map_icon_type);
        return this.map_icon_type;
    }

    /**
     * Return the text that is displayed on the label of this Map Icon.
     */
    getDisplayText(): string {
        console.assert(this instanceof Icon, 'this is not an Icon', this);

        return this.comment !== null && this.comment.length > 0 ? this.comment : this.map_icon_type.name;
    }

    /**
     * @inheritDoc
     */
    isEditable(): boolean {
        console.assert(this instanceof Icon, 'this is not an Icon', this);
        return this.map_icon_type.isEditable();
    }

    /**
     * @inheritDoc
     */
    isDeletable(): boolean {
        return this.isEditable();
    }

    /**
     * @inheritDoc
     */
    bindTooltip(): void {
        console.assert(this instanceof Icon, 'this is not an Icon', this);

        this.unbindTooltip();

        this.visual.bindTooltip();
    }

    _createVisual(map: DungeonMap): IconVisual {
        // tsc reads IconVisualOwner's JSDoc typedef as a single property named '', which nothing satisfies
        return new IconVisual(map, this as unknown as ConstructorParameters<typeof IconVisual>[1]);
    }

    getVisualLayer(): L.Marker | null {
        return this.layer;
    }

    getVisualMapIconType(): MapIconType {
        return this.map_icon_type;
    }

    /**
     * @returns The translated text of the tooltip, or null when the icon has none
     */
    getVisualTooltipText(): string | null {
        if ((this.comment !== null && this.comment.length > 0) ||
            (this.map_icon_type !== null && this.map_icon_type.name.length > 0)) {
            return lang.get(this.getDisplayText());
        }

        return null;
    }

    getTooltipOptions(): L.TooltipOptions {
        return {};
    }

    toString(): string {
        return `Icon (${this.comment === null ? '' : this.comment.substring(0, 25)})`;
    }

    cleanup(): void {
        super.cleanup();

        getState().unregister([StateManager.SIGNALS.FLOORID_CHANGED, StateManager.SIGNALS.MAPZOOMLEVEL_CHANGED], this);
        this.map.unregister(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, this);
        this.unregister(MapObject.SIGNALS.OBJECT_CHANGED, this);
    }
}
