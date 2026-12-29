import {c} from '../constants.ts';
import {Attribute} from '../models/attribute.ts';
import {Icon} from '../models/icon.ts';
import {rotateLatLng} from '../util.ts';
import type {FloorUnionPayload} from '../../types/map-payload.d.ts';
import type {DungeonMap} from '../dungeonmap.ts';

export let LeafletIconFloorUnion = L.divIcon({
    html: '<i class="fas fa-object-group"></i>',
    iconSize: [32, 32],
    className: 'map_icon marker_div_icon_font_awesome map_icon_div_icon_unknown'
});

// $(function () {
L.Draw.FloorUnion = L.Draw.Marker.extend({
    statics: {
        TYPE: 'floorunion'
    },
    options: {
        icon: LeafletIconFloorUnion
    },
    initialize: function (this: any, map: InstanceType<typeof L.DrawMap>, options: Record<string, any>) {
        // Save the type so super can fire, need to do this as cannot do this.TYPE :(
        this.type = L.Draw.FloorUnion.TYPE;
        L.Draw.Feature.prototype.initialize.call(this, map, options);
    }
});

export class FloorUnion extends Icon {
    declare target_floor_id: number;
    declare size: number;
    declare rotation: number;

    constructor(map: DungeonMap, layer: L.Marker | null) {
        super(map, layer, {name: 'floorunion', has_route_model_binding: true});

        this.label = 'FloorUnion';
        this.comment = '';
    }

    /**
     * @inheritDoc
     */
    _getAttributes(force?: boolean): Attribute[] {
        console.assert(this instanceof FloorUnion, 'this is not a FloorUnion', this);

        if (this._cachedAttributes !== null && !force) {
            return this._cachedAttributes;
        }

        let self = this;

        return this._cachedAttributes = super._getAttributes(force).filter((attribute) => {
            return !['faction', 'teeming', 'map_icon_type_id', 'comment'].includes(attribute.options.name);
        }).concat([
            new Attribute({
                name: 'target_floor_id',
                type: 'select',
                values: function () {
                    // Fill it with all floors except our current floor, we can't switch to our own floor, that'd be silly
                    return getState().getMapContext().getFloorSelectValues(self.floor_id);
                },
                default: null
            }),
            new Attribute({
                name: 'size',
                type: 'float',
                default: 10
            }),
            new Attribute({
                name: 'rotation',
                type: 'float',
                default: 0
            }),
        ]);
    }

    _getDecorator(): L.Polygon | null {
        if (typeof this.lat === 'undefined' || typeof this.lng === 'undefined') {
            return null;
        }

        let aspectRatio = 1.5;

        let radius = this.size / 2;

        let centerLatLng = {
            lat: this.lat,
            lng: this.lng,
        };
        // The stored rotation is defined in the facade->floor direction
        // (CoordinatesService::convertFacadeMapLocationToMapLocation applies
        // rotate(+rotation)). This decorator draws the inverse direction -
        // where the floor's image lands ON the facade - which uses the
        // inverse angle, exactly like the backend's
        // convertMapLocationToFacadeMapLocation (rotation * -1).
        let topLeft = rotateLatLng(centerLatLng, {
            lat: this.lat - radius,
            lng: this.lng - (radius * aspectRatio),
        }, this.rotation * -1);

        let topRight = rotateLatLng(centerLatLng, {
            lat: this.lat - radius,
            lng: this.lng + (radius * aspectRatio),
        }, this.rotation * -1);

        let bottomRight = rotateLatLng(centerLatLng, {
            lat: this.lat + radius,
            lng: this.lng + (radius * aspectRatio),
        }, this.rotation * -1);

        let bottomLeft = rotateLatLng(centerLatLng, {
            lat: this.lat + radius,
            lng: this.lng - (radius * aspectRatio),
        }, this.rotation * -1);

        return L.polygon([
            // Top left corner
            [topLeft.lat, topLeft.lng],
            // Top right corner
            [topRight.lat, topRight.lng],
            // Bottom right corner
            [bottomRight.lat, bottomRight.lng],
            // Bottom left corner
            [bottomLeft.lat, bottomLeft.lng],
        ], c.map.floorunion.polygonOptions);
    }

    /**
     * @inheritDoc
     */
    _refreshVisual(): void {
        console.assert(this instanceof Icon, 'this is not an Icon', this);

        this.layer!.setIcon(LeafletIconFloorUnion);
    }

    /**
     * Sets the map icon type ID and refreshes the layer for it.
     */
    setMapIconTypeId(mapIconTypeId: number | string | null): void {
        console.assert(this instanceof FloorUnion, 'this is not a FloorUnion', this);

        // Do nothing - we don't actually have a map icon type
    }

    /**
     * @inheritDoc
     */
    loadRemoteMapObject(remoteMapObject: Partial<FloorUnionPayload> | null, parentAttribute: Attribute | null = null): void {
        super.loadRemoteMapObject(remoteMapObject, parentAttribute);

        // When in admin mode, show all map icons
        if (!getState().isMapAdmin()) {
            // Hide this enemy by default
            this.setDefaultVisible(false);
        }
    }

    /**
     * @inheritDoc
     */
    isDeletable(): boolean {
        return this.isEditable();
    }

    getDisplayText(): string {
        return this.toString();
    }

    toString(): string {
        return `Floor union-${this.id}`;
    }
}
