import {MAP_OBJECT_GROUP_DUNGEON_START} from '../constants.ts';
import {MapObjectGroup} from './mapobjectgroup.ts';
import type {DungeonStartPayload} from '../../types/map-payload.d.ts';

export class DungeonStartMapObjectGroup extends MapObjectGroup<DungeonStart> {
    constructor(manager: MapObjectGroupManager, editable: boolean) {
        super(manager, MAP_OBJECT_GROUP_DUNGEON_START, editable);

        this.fa_class = 'fa-flag-checkered';
    }

    /**
     * @inheritDoc
     **/
    _getRawObjects(): DungeonStartPayload[] {
        return getState().getMapContext().getDungeonStarts();
    }

    /**
     * @inheritDoc
     */
    _createLayer(remoteMapObject: DungeonStartPayload): L.Marker {
        console.assert(this instanceof DungeonStartMapObjectGroup, 'this is not a DungeonStartMapObjectGroup', this);
        let layer = new LeafletDungeonStartMarker();
        layer.setLatLng(L.latLng(remoteMapObject.lat, remoteMapObject.lng));
        return layer;
    }

    /**
     * @inheritDoc
     */
    _createMapObject(layer: L.Marker | null, options: Record<string, any> = {}): DungeonStart {
        console.assert(this instanceof DungeonStartMapObjectGroup, 'this is not a DungeonStartMapObjectGroup', this);

        if (getState().isMapAdmin()) {
            return new AdminDungeonStart(this.manager.map, layer);
        } else {
            return new DungeonStart(this.manager.map, layer);
        }
    }
}
