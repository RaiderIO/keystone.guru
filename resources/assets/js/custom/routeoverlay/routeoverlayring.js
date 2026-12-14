/**
 * @typedef {Object} RouteOverlayRingArc
 * @property {String} color
 * @property {Number} opacity 1 for full strength
 */

/**
 * The ring around an enemy that visible route overlays pull: one equal arc per route, clockwise from the top, in the
 * order the arcs are given. Both enemy renderers draw it from here, so that they draw it identically.
 */
class RouteOverlayRing {

    /**
     * @param arcs {RouteOverlayRingArc[]}
     * @returns {{color: String, opacity: Number, startAngle: Number, endAngle: Number}[]} Canvas angles in radians
     */
    static getArcs(arcs) {
        let result = [];
        let arcLength = (Math.PI * 2) / arcs.length;

        for (let i = 0; i < arcs.length; i++) {
            let startAngle = (-Math.PI / 2) + (i * arcLength);
            result.push({
                color: arcs[i].color,
                opacity: arcs[i].opacity,
                startAngle: startAngle,
                endAngle: startAngle + arcLength,
            });
        }

        return result;
    }

    /**
     * @param arcs {RouteOverlayRingArc[]}
     * @returns {String} A CSS background with the arcs of {@see getArcs}
     */
    static getCssBackground(arcs) {
        let degrees = 360 / arcs.length;
        let stops = arcs.map((arc, i) => `${RouteOverlayRing._getCssColor(arc)} ${i * degrees}deg ${(i + 1) * degrees}deg`);

        return `conic-gradient(${stops.join(', ')})`;
    }

    /**
     * The inline style of the DOM ring, an element absolutely positioned in the circle it goes around.
     *
     * @param arcs {RouteOverlayRingArc[]}
     * @param width {Number} Pixels
     * @returns {String}
     */
    static getDomStyle(arcs, width) {
        return `--route-overlay-ring-width: ${width}px; background: ${RouteOverlayRing.getCssBackground(arcs)};`;
    }

    /**
     * @param width {Number} Pixels
     * @param borderWidth {Number} Pixels; the border of the circle, which the ring goes around
     * @returns {String} The CSS inset of the DOM ring
     */
    static getDomInset(width, borderWidth) {
        return `-${borderWidth + width}px`;
    }

    /**
     * Strokes the ring just outside a circle.
     *
     * @param ctx {CanvasRenderingContext2D}
     * @param x {Number}
     * @param y {Number}
     * @param radius {Number} The outer radius of the circle the ring goes around
     * @param width {Number}
     * @param arcs {RouteOverlayRingArc[]}
     */
    static drawOnCanvas(ctx, x, y, radius, width, arcs) {
        let canvasArcs = RouteOverlayRing.getArcs(arcs);
        let globalAlpha = ctx.globalAlpha;

        ctx.lineWidth = width;
        for (let i = 0; i < canvasArcs.length; i++) {
            ctx.beginPath();
            ctx.arc(x, y, radius + (width / 2), canvasArcs[i].startAngle, canvasArcs[i].endAngle);
            ctx.strokeStyle = canvasArcs[i].color;
            ctx.globalAlpha = globalAlpha * canvasArcs[i].opacity;
            ctx.stroke();
        }
        ctx.globalAlpha = globalAlpha;
    }

    /**
     * @param arc {RouteOverlayRingArc}
     * @returns {String}
     * @private
     */
    static _getCssColor(arc) {
        return arc.opacity >= 1 ? arc.color : `color-mix(in srgb, ${arc.color} ${Math.round(arc.opacity * 100)}%, transparent)`;
    }
}

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, {
        RouteOverlayRing,
    });
}
