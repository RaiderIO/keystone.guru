import {MAP_OBJECT_GROUP_POLYGON, POLYGON_PANE} from '../constants.ts';
import {PolylineMapObjectGroup} from './polylinemapobjectgroup.ts';
import type {PolygonPayload} from '../../types/map-payload.d.ts';

/** The polygons a route's author drew; PolygonMapObjectGroup is the base of the mapping's own shapes. */
export class PolygonRouteMapObjectGroup extends PolylineMapObjectGroup<Polygon> {
    constructor(manager: MapObjectGroupManager, editable: boolean) {
        super(manager, MAP_OBJECT_GROUP_POLYGON, editable);

        this.fa_class = 'fa-draw-polygon';
    }

    /**
     * @inheritDoc
     */
    _getMapPane(): string {
        return POLYGON_PANE;
    }

    /**
     * @inheritDoc
     */
    _createLayerGroup(): L.LayerGroup {
        // The first layer group is made before there is a map; the group makes another one once there is
        let leafletMap = this.manager.map.leafletMap as L.Map | undefined;
        if (leafletMap && !leafletMap.getPane(POLYGON_PANE)) {
            // Below the overlay pane, so that a fill never covers the pulls, packs and lines drawn there
            leafletMap.createPane(POLYGON_PANE).style.zIndex = '390';
        }

        return super._createLayerGroup();
    }

    /**
     * @inheritDoc
     */
    _getPolylineOptions(): L.PolylineOptions {
        return {pane: this._getMapPane()};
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
    _getRawObjects(): PolygonPayload[] {
        return (getState().getMapContext() as MapContextDungeonRoute | MapContextDungeonRouteSearch).getPolygons();
    }

    _createMapObject(layer: L.Polyline | null, options: Record<string, any> = {}): Polygon {
        console.assert(this instanceof PolygonRouteMapObjectGroup, 'this is not a PolygonRouteMapObjectGroup', this);

        return new Polygon(this.manager.map, layer);
    }
}
