// @ts-nocheck
class PathMapObjectGroup extends PolylineMapObjectGroup {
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
        return getState().getMapContext().getPaths();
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

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, {PathMapObjectGroup});
}
