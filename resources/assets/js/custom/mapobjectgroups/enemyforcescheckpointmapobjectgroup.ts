import {MAP_OBJECT_GROUP_ENEMY_FORCES_CHECKPOINT} from '../constants.ts';
import {MapObjectGroup} from './mapobjectgroup.ts';
import type {EnemyForcesCheckpointPayload} from '../../types/map-payload.d.ts';

export class EnemyForcesCheckpointMapObjectGroup extends MapObjectGroup<EnemyForcesCheckpoint> {
    constructor(manager: MapObjectGroupManager, editable: boolean) {
        super(manager, MAP_OBJECT_GROUP_ENEMY_FORCES_CHECKPOINT, editable);

        this.fa_class = 'fa-percent';
    }

    /**
     * @inheritDoc
     **/
    _getRawObjects(): EnemyForcesCheckpointPayload[] {
        return getState().getMapContext().getEnemyForcesCheckpoints();
    }

    /**
     * @inheritDoc
     */
    _createLayer(remoteMapObject: EnemyForcesCheckpointPayload): L.Marker {
        console.assert(this instanceof EnemyForcesCheckpointMapObjectGroup, 'this is not an EnemyForcesCheckpointMapObjectGroup', this);

        let layer = new LeafletEnemyForcesCheckpointMarker();
        layer.setLatLng(L.latLng(remoteMapObject.lat, remoteMapObject.lng));

        return layer;
    }

    /**
     * @inheritDoc
     */
    _createMapObject(layer: L.Marker | null, options: Record<string, any> = {}): EnemyForcesCheckpoint {
        console.assert(this instanceof EnemyForcesCheckpointMapObjectGroup, 'this is not an EnemyForcesCheckpointMapObjectGroup', this);

        if (getState().isMapAdmin()) {
            return new AdminEnemyForcesCheckpoint(this.manager.map, layer);
        } else {
            return new EnemyForcesCheckpoint(this.manager.map, layer);
        }
    }
}
