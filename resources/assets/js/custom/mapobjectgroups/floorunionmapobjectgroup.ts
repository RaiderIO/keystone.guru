import {MAP_OBJECT_GROUP_FLOOR_UNION} from '../constants.ts';
import {MapObjectGroup} from './mapobjectgroup.ts';
import type {FloorUnionPayload} from '../../types/map-payload.d.ts';

export class FloorUnionMapObjectGroup extends MapObjectGroup<FloorUnion> {
    constructor(manager: MapObjectGroupManager, editable: boolean) {
        super(manager, [MAP_OBJECT_GROUP_FLOOR_UNION], editable);

        this.fa_class = 'fa-object-group';
    }

    /**
     * @inheritDoc
     **/
    _getRawObjects(): FloorUnionPayload[] {
        return getState().getMapContext().getFloorUnions();
    }

    /**
     * @inheritDoc
     */
    _createLayer(remoteMapObject: FloorUnionPayload): L.Marker {
        let layer = new LeafletIconMarker();
        layer.setLatLng(L.latLng(remoteMapObject.lat, remoteMapObject.lng));
        return layer;
    }

    _createMapObject(layer: L.Marker | null, options: Record<string, any> = {}): FloorUnion {
        console.assert(this instanceof FloorUnionMapObjectGroup, 'this is not an FloorUnionMapObjectGroup', this);

        return new FloorUnion(this.manager.map, layer);
    }
}
