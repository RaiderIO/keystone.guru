// @ts-nocheck
/**
 * Draws an enemy patrol: its route smoothed into an offset line, the dashes and arrow heads along it, and its
 * highlight while one of its enemies has focus.
 */
class EnemyPatrolVisual extends PolylineVisual {
    /**
     * Replaces the points of the layer with the patrol's route pushed outwards by the patrol margin, which rounds its
     * corners.
     *
     * @param {Array} vertices The patrol's route, as {lat, lng} points
     * @returns {Boolean} False when the route is too short to smooth, leaving the layer as it is
     */
    updateOffsetLayer(vertices) {
        let arcSegments = c.map.enemypatrol.arcSegments(vertices.length);
        let offsetLatLngs = createOffsetPolygon(vertices, c.map.enemypatrol.margin, arcSegments, true);
        if (offsetLatLngs.length > 3) {
            this.owner.getVisualLayer().setLatLngs(offsetLatLngs);

            return true;
        }

        return false;
    }

    /**
     * @param {Boolean} highlighted
     * @param {String} color
     */
    setHighlighted(highlighted, color) {
        let layer = this.owner.getVisualLayer();
        layer.setStyle($.extend({}, highlighted ?
            c.map.enemypatrol.polylineOptionsHighlighted :
            c.map.enemypatrol.polylineOptions, {color: color}));
        layer.redraw();
    }

    /**
     * @inheritDoc
     */
    createDecorator(color) {
        return L.polylineDecorator(this.owner.getVisualLayer(), {
            patterns: [
                {
                    offset: 12,
                    repeat: 25,
                    symbol: L.Symbol.dash({
                        pixelSize: 10,
                        pathOptions: $.extend({}, c.map.enemypatrol.polylineDecoratorOptions, {color: color})
                    })
                },
                {
                    offset: 25,
                    repeat: 50,
                    symbol: L.Symbol.arrowHead({
                        pixelSize: 12,
                        pathOptions: $.extend({}, c.map.enemypatrol.polylineDecoratorOptions, {
                            weight: 0,
                            color: color
                        })
                    })
                }
            ]
        });
    }
}

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, {
        EnemyPatrolVisual,
    });
}
