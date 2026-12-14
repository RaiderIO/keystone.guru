// @ts-nocheck
/**
 * Draws a closed polyline as an offset hull around its points (enemy packs, mountable areas).
 */
class HullPolylineVisual extends PolylineVisual {
    /**
     * @param {Array} points [lat, lng] pairs
     * @param {Number} margin How far the outline lies outside the hull
     * @param {function(Number): Number} arcSegments Arc segments of a rounded corner, by the number of hull points
     * @param {Object} polygonOptions Leaflet path options of the outline
     * @returns {L.Polygon|null} Null when the points do not span a hull
     */
    createHullLayer(points, margin, arcSegments, polygonOptions) {
        let result = null;

        if (points.length > 1) {
            let hullPoints = hull(points, 100);

            // Only if we can actually make an offset
            if (hullPoints.length > 1) {
                try {
                    let offsetLatLngs = createOffsetPolygon(
                        hullPoints.map(point => ({lat: point[0], lng: point[1]})),
                        margin,
                        arcSegments(hullPoints.length)
                    );

                    result = L.polygon([offsetLatLngs], polygonOptions);
                } catch (error) {
                    // Not particularly interesting to spam the console with
                    console.error('Unable to create offset hull polygon', error);
                }
            }
        }

        return result;
    }

    /**
     * Binds a label to the hull that follows the cursor.
     *
     * @param {String} text
     */
    bindLabel(text) {
        this.owner.getVisualLayer().bindTooltip(text, {
            sticky: true,
            direction: 'top'
        });
    }
}

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, {
        HullPolylineVisual,
    });
}
