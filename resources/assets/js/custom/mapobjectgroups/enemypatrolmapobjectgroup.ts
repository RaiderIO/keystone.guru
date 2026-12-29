import {MAP_OBJECT_GROUP_ENEMY_PATROL, c} from '../constants.ts';
import {PolylineMapObjectGroup} from './polylinemapobjectgroup.ts';
import type {EnemyPatrolPayload} from '../../types/map-payload.d.ts';

export class EnemyPatrolMapObjectGroup extends PolylineMapObjectGroup<EnemyPatrol> {
    constructor(manager: MapObjectGroupManager, editable: boolean) {
        super(manager, MAP_OBJECT_GROUP_ENEMY_PATROL, editable);

        this.fa_class = 'fa-exchange-alt';
    }

    _getPolylineOptions(): L.PolylineOptions {
        return c.map.enemypatrol.polylineOptions;
    }

    /**
     * @inheritDoc
     **/
    _getRawObjects(): EnemyPatrolPayload[] {
        return getState().getMapContext().getEnemyPatrols();
    }

    /**
     * @inheritDoc
     */
    _createMapObject(layer: L.Polyline | null, options: Record<string, any> = {}): EnemyPatrol {
        console.assert(this instanceof EnemyPatrolMapObjectGroup, 'this is not an EnemyPatrolMapObjectGroup', this);

        if (getState().isMapAdmin()) {
            return new AdminEnemyPatrol(this.manager.map, layer);
        } else {
            return new EnemyPatrol(this.manager.map, layer);
        }
    }
}
