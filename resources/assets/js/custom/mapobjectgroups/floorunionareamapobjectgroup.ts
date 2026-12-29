import {MAP_OBJECT_GROUP_FLOOR_UNION_AREA, c} from '../constants.ts';
import {PolygonMapObjectGroup} from './polygonmapobjectgroup.ts';
import type {FloorUnionAreaPayload} from '../../types/map-payload.d.ts';

export class FloorUnionAreaMapObjectGroup extends PolygonMapObjectGroup<FloorUnionArea> {
    constructor(manager: MapObjectGroupManager, editable: boolean) {
        super(manager, MAP_OBJECT_GROUP_FLOOR_UNION_AREA, editable);

        this.fa_class = 'fa-chart-pie';

        this._setColor(c.map.floorunionarea.color);
        // Show the floor union areas always on top of the floor unions - you can always select floor unions
        // from their map icons, but you can't select floor union areas the other way around
        this.options.pane = 'shadowPane';
    }

    /**
     * @inheritDoc
     **/
    _getRawObjects(): FloorUnionAreaPayload[] {
        return getState().getMapContext().getFloorUnionAreas();
    }

    _createMapObject(layer: L.Polyline | null, options: Record<string, any> = {}): FloorUnionArea {
        console.assert(this instanceof FloorUnionAreaMapObjectGroup, 'this is not an FloorUnionAreaMapObjectGroup', this);

        return new FloorUnionArea(this.manager.map, layer);
    }
}
