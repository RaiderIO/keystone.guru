import {MAP_OBJECT_GROUP_BRUSHLINE} from '../constants.ts';
import {PolylineMapObjectGroup} from './polylinemapobjectgroup.ts';
import type {BrushlinePayload} from '../../types/map-payload.d.ts';

export class BrushlineMapObjectGroup extends PolylineMapObjectGroup<Brushline> {
    constructor(manager: MapObjectGroupManager, editable: boolean) {
        super(manager, MAP_OBJECT_GROUP_BRUSHLINE, editable);

        this.fa_class = 'fa-paint-brush';
    }

    /**
     * @inheritDoc
     **/
    _getRawObjects(): BrushlinePayload[] {
        return (getState().getMapContext() as MapContextDungeonRoute | MapContextDungeonRouteSearch).getBrushlines();
    }

    _createMapObject(layer: L.Polyline | null, options: Record<string, any> = {}): Brushline {
        console.assert(this instanceof BrushlineMapObjectGroup, 'this is not an BrushlineMapObjectGroup', this);

        return new Brushline(this.manager.map, layer);
    }
}
