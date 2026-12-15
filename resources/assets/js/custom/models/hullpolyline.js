import {HullPolylineVisual} from '../polylinevisuals/hullpolylinevisual.js';
import {Polyline} from './polyline.js';

/**
 * A closed polyline that, outside the mapping editor, is drawn as the concave hull of a set of points pushed
 * outwards by a margin. It has no weight picker and no animated layer.
 */
export class HullPolyline extends Polyline {
    /**
     * @inheritDoc
     */
    _isWeightEditable() {
        return false;
    }

    /**
     * @inheritDoc
     */
    _isAnimatable() {
        return false;
    }

    /**
     * The points to wrap the hull around.
     * @returns {Array} List of [lat, lng] points
     * @protected
     */
    _getHullPoints() {
        return [];
    }

    /**
     * @returns {Number}
     * @protected
     */
    _getHullMargin() {
        return 0;
    }

    /**
     * @returns {(hullPointCount: Number) => Number} The number of segments of each rounded corner, by the number of hull points
     * @protected
     */
    _getHullArcSegments() {
        return () => 0;
    }

    /**
     * @returns {Object}
     * @protected
     */
    _getHullPolygonOptions() {
        return {};
    }

    /**
     * @returns {MapObjectGroup}
     * @protected
     */
    _getHullMapObjectGroup() {
        return null;
    }

    /**
     * Builds a polygon around the concave hull of the given points, pushed outwards by the hull margin.
     *
     * @param {Array} points List of [lat, lng] points
     * @returns {L.Polygon|null} Null when fewer than two points were given, or no offset could be made
     * @protected
     */
    _createHullLayer(points) {
        return /** @type {HullPolylineVisual} */ (this.visual).createHullLayer(
            points,
            this._getHullMargin(),
            this._getHullArcSegments(),
            this._getHullPolygonOptions()
        );
    }

    /**
     * @inheritDoc
     */
    _createVisual(map) {
        return new HullPolylineVisual(map, this);
    }

    /**
     * Replaces this map object's layer with the hull around its current points.
     */
    _updateHullLayer() {
        console.assert(this instanceof HullPolyline, 'this is not a HullPolyline', this);

        this._getHullMapObjectGroup().setLayerToMapObject(this._createHullLayer(this._getHullPoints()), this);
        this.rebindTooltip();
    }
}
