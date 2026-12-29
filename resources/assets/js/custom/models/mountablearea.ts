import {MOVEMENT_SPEED_MOUNTED, c} from '../constants.ts';
import {DungeonMap} from '../dungeonmap.ts';
import {MapContextMappingVersionEdit} from '../mapcontext/mapcontextmappingversionedit.ts';
import {Attribute} from './attribute.ts';
import {HullPolyline} from './hullpolyline.ts';
import type {MountableAreaPayload} from '../../types/map-payload.d.ts';

// $(function () {
L.Draw.MountableArea = L.Draw.Polygon.extend({
    statics: {
        TYPE: 'mountablearea'
    },
    options: {},
    initialize: function (this: any, map: InstanceType<typeof L.DrawMap>, options: object) {
        // Save the type so super can fire, need to do this as cannot do this.TYPE :(
        this.type = L.Draw.MountableArea.TYPE;

        L.Draw.Feature.prototype.initialize.call(this, map, options);
    }
});

// });

export class MountableArea extends HullPolyline {
    declare floor_id: number;
    declare speed: number | null;
    declare group: unknown;

    constructor(map: DungeonMap, layer: L.Polyline | null) {
        super(map, layer, {name: 'mountablearea', has_route_model_binding: true});

        this.group = null;
        this.label = 'Mountable Area';
    }

    /**
     * @inheritDoc
     */
    _getAttributes(force?: boolean): Attribute[] {
        console.assert(this instanceof MountableArea, 'this was not a MountableArea', this);

        if (this._cachedAttributes !== null && !force) {
            return this._cachedAttributes;
        }

        return this._cachedAttributes = super._getAttributes(force).concat([
            new Attribute({
                name: 'speed',
                type: 'int',
                edit: true,
                default: null
            })
        ]);
    }

    /**
     *
     * @returns {string}
     * @protected
     */
    _getPolylineColorDefault(): string {
        return c.map.mountablearea.color;
    }

    /**
     * @inheritDoc
     */
    _getPolylineWeightDefault(): number {
        return c.map.mountablearea.polygonOptions.weight;
    }

    /**
     * Mountable areas are always drawn in the same colour.
     * @inheritDoc
     */
    _isColorEditable(): boolean {
        return false;
    }

    /**
     * @inheritDoc
     **/
    loadRemoteMapObject(remoteMapObject: Partial<MountableAreaPayload> | null, parentAttribute: Attribute | null = null): void {
        super.loadRemoteMapObject(remoteMapObject, parentAttribute);

        // The nested polyline is loaded through this same method; build the hull once, for the area itself
        if (parentAttribute === null && !(getState().getMapContext() instanceof MapContextMappingVersionEdit)) {
            this._updateHullLayer();
        }
    }

    isEditableByPopup(): boolean {
        return false;
    }

    /**
     * The area's own vertices.
     * @inheritDoc
     */
    _getHullPoints(): [number, number][] {
        console.assert(this instanceof MountableArea, 'this is not a MountableArea', this);

        return this.getVertices().map(latLng => [latLng.lat, latLng.lng]);
    }

    /**
     * @inheritDoc
     */
    _getHullMargin(): number {
        return c.map.mountablearea.margin;
    }

    /**
     * @inheritDoc
     */
    _getHullArcSegments(): (hullPointCount: number) => number {
        return c.map.mountablearea.arcSegments;
    }

    /**
     * @inheritDoc
     */
    _getHullPolygonOptions(): L.PolylineOptions {
        return c.map.mountablearea.polygonOptions;
    }

    /**
     * @inheritDoc
     */
    _getHullMapObjectGroup(): MapObjectGroup | null {
        return this.map.mapObjectGroupManager.getMountableAreaMapObjectGroup();
    }

    bindTooltip(): void {
        super.bindTooltip();

        if (this.layer !== null) {
            let displayText = lang.get('js.mountablearea_tooltip_label', {speed: (this.speed ?? MOVEMENT_SPEED_MOUNTED) as unknown as string});

            this.visual.bindLabel(displayText.trim());
        }
    }

    toString(): string {
        console.assert(this instanceof MountableArea, 'this is not a MountableArea', this);

        return 'Mountable area-' + this.id;
    }
}
