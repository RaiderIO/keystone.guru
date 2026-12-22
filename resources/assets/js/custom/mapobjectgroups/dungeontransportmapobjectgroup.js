import {MAP_OBJECT_GROUP_DUNGEON_TRANSPORT} from '../constants.ts';
import {MapObjectGroup} from './mapobjectgroup.js';

/** @typedef {import('../../types/mapping.d.ts').Floor} Floor */

/**
 * @extends {MapObjectGroup<DungeonTransport>}
 */
export class DungeonTransportMapObjectGroup extends MapObjectGroup {
    constructor(manager, editable) {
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

        let latLng = /** @type {L.Marker} */ (dungeonTransport.layer).getLatLng();
        if (dungeonTransport.isOnFloor(/** @type {Floor} */ (state.getCurrentFloor()))) {
            this.manager.map.leafletMap.panTo(latLng);
        } else {
            state.setFloorId(dungeonTransport.floor_id, [latLng.lat, latLng.lng]);
        }
    }

    /**
     * @inheritDoc
     **/
    _getRawObjects() {
        return getState().getMapContext().getDungeonTransports();
    }

    /**
     * @inheritDoc
     */
    _createLayer(remoteMapObject) {
        console.assert(this instanceof DungeonTransportMapObjectGroup, 'this is not a DungeonTransportMapObjectGroup', this);
        let layer = new LeafletIconMarker();
        layer.setLatLng(L.latLng(remoteMapObject.lat, remoteMapObject.lng));
        return layer;
    }

    /**
     * @inheritDoc
     */
    _createMapObject(layer, options = {}) {
        console.assert(this instanceof DungeonTransportMapObjectGroup, 'this is not a DungeonTransportMapObjectGroup', this);

        if (getState().isMapAdmin()) {
            return new AdminDungeonTransport(this.manager.map, layer);
        } else {
            return new DungeonTransport(this.manager.map, layer);
        }
    }
}
