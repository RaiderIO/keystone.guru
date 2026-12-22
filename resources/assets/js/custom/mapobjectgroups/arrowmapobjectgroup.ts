import {MAP_OBJECT_GROUP_ARROW} from '../constants.ts';
import {PolylineMapObjectGroup} from './polylinemapobjectgroup.ts';
import type {RemoteMapObject} from './mapobjectgroup.ts';

export class ArrowMapObjectGroup extends PolylineMapObjectGroup<Arrow> {
    constructor(manager: MapObjectGroupManager, editable: boolean) {
        super(manager, MAP_OBJECT_GROUP_ARROW, editable);

        this.fa_class = 'fa-arrow-right';
    }

    /**
     * @inheritDoc
     **/
    _getRawObjects(): RemoteMapObject[] {
        return (getState().getMapContext() as MapContextDungeonRoute | MapContextDungeonRouteSearch).getArrows();
    }

    _createMapObject(layer: L.Polyline | null, options: Record<string, any> = {}): Arrow {
        console.assert(this instanceof ArrowMapObjectGroup, 'this is not an ArrowMapObjectGroup', this);

        return new Arrow(this.manager.map, layer);
    }
}
