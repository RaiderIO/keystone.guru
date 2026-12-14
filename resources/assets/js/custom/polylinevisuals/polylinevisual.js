// @ts-nocheck
/**
 * What a {@see PolylineVisual} asks of the polyline it draws.
 *
 * @typedef {Object} PolylineVisualOwner
 * @property {function(): L.Path} getVisualLayer The layer of the polyline, restyled in place and followed by the
 * decorator
 * @property {function(): Array} getVisualVertices The points the animated layer follows
 * @property {function(L.Layer)} bindVisualPopup Gives a layer the visual draws the popup of the polyline
 */

/**
 * @typedef {Object} PolylineVisualDecorator
 * @property {Number|String} offset Where along the line the first arrow head sits
 * @property {Number} repeat Distance between arrow heads, 0 for a single one
 * @property {Number} pixelSize Size of an arrow head
 */

/**
 * @typedef {Object} PolylineVisualOptions
 * @property {PolylineVisualDecorator|null} [decorator] The arrow heads drawn along the line, if any
 */

/**
 * Draws a polyline: the colour and weight of its layer, its animated (ant path) variant, and the arrow heads along
 * it.
 */
class PolylineVisual {
    /**
     * @param {DungeonMap} map
     * @param {PolylineVisualOwner} owner
     * @param {PolylineVisualOptions} options
     */
    constructor(map, owner, options = {}) {
        /** @type {DungeonMap} */
        this.map = map;
        /** @type {PolylineVisualOwner} */
        this.owner = owner;
        /** @type {L.Polyline|null} Separate layer which represents the animated state of the line, if any */
        this.layerAnimated = null;
        /** @type {PolylineVisualDecorator|null} */
        this._decorator = options.decorator ?? null;
    }

    /**
     * @param {String} color
     */
    setColor(color) {
        let layer = this.owner.getVisualLayer();
        layer.setStyle({
            fillColor: color,
            color: color
        });
        layer.redraw();
    }

    /**
     * @param {Number} weight
     */
    setWeight(weight) {
        let layer = this.owner.getVisualLayer();
        layer.setStyle({
            weight: weight
        });
        layer.redraw();

        if (this.layerAnimated !== null) {
            this.layerAnimated.setStyle({
                weight: weight
            });
            this.layerAnimated.redraw();
        }
    }

    /**
     * Throws away the animated layer and, when given a style, draws and shows a new one along the vertices.
     *
     * @param {{color: String, colorAnimated: String, weight: Number}|null} style
     */
    setAnimated(style) {
        this.removeAnimatedLayer();

        if (style === null) {
            return;
        }

        this.layerAnimated = L.polyline.antPath(this.owner.getVisualVertices(),
            $.extend({}, c.map.polyline.polylineOptionsAnimated, {
                color: style.color,
                pulseColor: style.colorAnimated,
                weight: style.weight
            })
        );
        this.owner.bindVisualPopup(this.layerAnimated);
        this.setAnimatedLayerVisibility(true);
    }

    /**
     * Hides the animated layer, if any, and forgets it.
     */
    removeAnimatedLayer() {
        this.setAnimatedLayerVisibility(false);
        this.layerAnimated = null;
    }

    /**
     * Sets the animated layer to be visible or not.
     *
     * @param {Boolean} visible
     */
    setAnimatedLayerVisibility(visible) {
        if (this.layerAnimated === null) {
            return;
        }

        if (visible) {
            if (!this.map.drawnLayers.hasLayer(this.layerAnimated)) {
                this.map.drawnLayers.addLayer(this.layerAnimated);
            }
        } else {
            if (this.map.drawnLayers.hasLayer(this.layerAnimated)) {
                this.map.drawnLayers.removeLayer(this.layerAnimated);
            }
        }
    }

    /**
     * @param {String} color Colour of the arrow heads
     * @returns {L.PolylineDecorator|null} The arrow heads along the layer, or null when the line has none
     */
    createDecorator(color) {
        if (this._decorator === null) {
            return null;
        }

        return L.polylineDecorator(this.owner.getVisualLayer(), {
            patterns: [
                {
                    offset: this._decorator.offset,
                    repeat: this._decorator.repeat,
                    symbol: L.Symbol.arrowHead({
                        pixelSize: this._decorator.pixelSize,
                        pathOptions: {fillOpacity: 1, weight: 0, color: color}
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
        PolylineVisual,
    });
}
