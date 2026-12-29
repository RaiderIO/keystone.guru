import {MAP_OBJECT_GROUP_DUNGEON_TRANSPORT} from '../constants.ts';
import {MapObjectGroup} from './mapobjectgroup.ts';
import type {Floor} from '../../types/mapping.d.ts';
import type {DungeonTransportPayload} from '../../types/map-payload.d.ts';

export class DungeonTransportMapObjectGroup extends MapObjectGroup<DungeonTransport> {
    constructor(manager: MapObjectGroupManager, editable: boolean) {
        super(manager, MAP_OBJECT_GROUP_DUNGEON_TRANSPORT, editable);

        this.fa_class = 'fa-ship';

        this.register(MapObjectGroup.SIGNALS.LOADCOMPLETE, this, this._focusDungeonTransport.bind(this));
    }

    /**
     * Centres the map on the transport the page was opened on: pans to it on the floor being viewed, switches floors
     * otherwise. An unknown transport is ignored.
     *
     * @private
     */
    _focusDungeonTransport() {
        console.assert(this instanceof DungeonTransportMapObjectGroup, 'this is not a DungeonTransportMapObjectGroup', this);

        let state = getState();
        let dungeonTransportId = state.getMapContext().getFocusedDungeonTransportId();
        if (dungeonTransportId === null) {
            return;
        }

        let dungeonTransport = this.findMapObjectById(dungeonTransportId);
        if (dungeonTransport === null || dungeonTransport.layer === null) {
            return;
        }

        let latLng = (dungeonTransport.layer as L.Marker).getLatLng();
        if (dungeonTransport.isOnFloor(state.getCurrentFloor() as Floor)) {
            this.manager.map.leafletMap.panTo(latLng);
        } else {
            state.setFloorId(dungeonTransport.floor_id, [latLng.lat, latLng.lng]);
        }
    }

    /**
     * @inheritDoc
     **/
    _getRawObjects(): DungeonTransportPayload[] {
        return getState().getMapContext().getDungeonTransports();
    }

    /**
     * @inheritDoc
     */
    _createLayer(remoteMapObject: DungeonTransportPayload): L.Marker {
        console.assert(this instanceof DungeonTransportMapObjectGroup, 'this is not a DungeonTransportMapObjectGroup', this);
        let layer = new LeafletIconMarker();
        layer.setLatLng(L.latLng(remoteMapObject.lat, remoteMapObject.lng));
        return layer;
    }

    /**
     * @inheritDoc
     */
    _createMapObject(layer: L.Marker | null, options: Record<string, any> = {}): DungeonTransport {
        console.assert(this instanceof DungeonTransportMapObjectGroup, 'this is not a DungeonTransportMapObjectGroup', this);

        if (getState().isMapAdmin()) {
            return new AdminDungeonTransport(this.manager.map, layer);
        } else {
            return new DungeonTransport(this.manager.map, layer);
        }
    }
}
