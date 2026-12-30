import {MAP_OBJECT_GROUP_PATH, c} from '../constants.ts';
import {PolylineMapObjectGroup} from './polylinemapobjectgroup.ts';
import type {PathPayload} from '../../types/map-payload.d.ts';

export class PathMapObjectGroup extends PolylineMapObjectGroup<Path> {
    static SIGNALS = Object.freeze({
        ...PolylineMapObjectGroup.SIGNALS,
        PATH_NEW: 'path:new',
    });

    constructor(manager: MapObjectGroupManager, editable: boolean) {
        super(manager, MAP_OBJECT_GROUP_PATH, editable);

        this.fa_class = 'fa-route';
    }

    /**
     * @inheritDoc
     **/
    _getRawObjects(): PathPayload[] {
        return (getState().getMapContext() as MapContextDungeonRoute | MapContextDungeonRouteSearch).getPaths();
    }

    /**
     * @inheritDoc
     */
    _createMapObject(layer: L.Polyline | null, options: Record<string, any> = {}): Path {
        console.assert(this instanceof PathMapObjectGroup, 'this is not an PathMapObjectGroup', this);

        return new Path(this.manager.map, layer);
    }

    /**
     * Creates a new Path based on some vertices and save it to the server.
     */
    createNewPath(vertices: L.LatLngLiteral[], options: Record<string, any>): Path {
        let path = this.loadMapObject($.extend({}, {
            polyline: {
                color: c.map.polyline.awakenedObeliskGatewayPolylineColor,
                color_animated: getState().hasPatreonBenefit(c.patreonbenefits.animated_polylines) ? c.map.polyline.awakenedObeliskGatewayPolylineColorAnimated : null,
                weight: c.map.polyline.awakenedObeliskGatewayPolylineWeight,
                vertices_json: JSON.stringify(vertices)
            }
        }, options));

        path.save();

        this.signal(PathMapObjectGroup.SIGNALS.PATH_NEW, {newPath: path});
        return path;
    }
}
