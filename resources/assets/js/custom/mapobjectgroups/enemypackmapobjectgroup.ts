import {MAP_OBJECT_GROUP_ENEMY_PACK} from '../constants.ts';
import {PolylineMapObjectGroup} from './polylinemapobjectgroup.ts';
import type {EnemyPackPayload} from '../../types/map-payload.d.ts';

export class EnemyPackMapObjectGroup extends PolylineMapObjectGroup<EnemyPack> {
    constructor(manager: MapObjectGroupManager, editable: boolean) {
        super(manager, MAP_OBJECT_GROUP_ENEMY_PACK, editable);

        this.fa_class = 'fa-draw-polygon';
    }

    /**
     * @inheritDoc
     */
    _isClosedShape(): boolean {
        return true;
    }

    /**
     * @inheritDoc
     **/
    _getRawObjects(): EnemyPackPayload[] {
        return getState().getMapContext().getEnemyPacks();
    }

    _createMapObject(layer: L.Polyline | null, options: Record<string, any> = {}): EnemyPack {
        console.assert(this instanceof EnemyPackMapObjectGroup, 'this is not an EnemyPackMapObjectGroup', this);

        if (getState().isMapAdmin()) {
            return new AdminEnemyPack(this.manager.map, layer);
        } else {
            return new EnemyPack(this.manager.map, layer);
        }
    }
}
