import {MAP_OBJECT_GROUP_PATH, c} from '../constants.ts';
import {PolylineMapObjectGroup} from './polylinemapobjectgroup.js';

/**
 * @extends {PolylineMapObjectGroup<Path>}
 */
export class PathMapObjectGroup extends PolylineMapObjectGroup {
    static SIGNALS = Object.freeze({
        ...PolylineMapObjectGroup.SIGNALS,
        PATH_NEW: 'path:new',
    });

    constructor(manager, editable) {
        super(manager, MAP_OBJECT_GROUP_PATH, editable);

        this.fa_class = 'fa-route';
    }

    /**
     * @inheritDoc
     **/
    _getRawObjects() {
        return /** @type {MapContextDungeonRoute|MapContextDungeonRouteSearch} */ (getState().getMapContext()).getPaths();
    }

    /**
     * @inheritDoc
     */
    _createMapObject(layer, options = {}) {
        console.assert(this instanceof PathMapObjectGroup, 'this is not an PathMapObjectGroup', this);

        return new Path(this.manager.map, layer);
    }

    /**
     * Creates a new Path based on some vertices and save it to the server.
     * @param {Object} vertices
     * @param {Object} options
     * @returns {Path}
     */
    createNewPath(vertices, options) {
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
