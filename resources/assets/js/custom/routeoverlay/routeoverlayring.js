/**
 * The ring around an enemy that visible route overlays pull: one equal arc per route, clockwise from the top, in the
 * order the colours are given. Both enemy renderers draw it from here, so that they draw it identically.
 */
class RouteOverlayRing {

    /**
     * @param colors {String[]}
     * @returns {{color: String, startAngle: Number, endAngle: Number}[]} Canvas angles in radians
     */
    static getArcs(colors) {
        let arcs = [];
        let arcLength = (Math.PI * 2) / colors.length;

        for (let i = 0; i < colors.length; i++) {
            let startAngle = (-Math.PI / 2) + (i * arcLength);
            arcs.push({color: colors[i], startAngle: startAngle, endAngle: startAngle + arcLength});
        }

        return arcs;
    }

    /**
     * @param colors {String[]}
     * @returns {String} A CSS background with the arcs of {@see getArcs}
     */
    static getCssBackground(colors) {
        let degrees = 360 / colors.length;
        let stops = colors.map((color, i) => `${color} ${i * degrees}deg ${(i + 1) * degrees}deg`);

        return `conic-gradient(${stops.join(', ')})`;
    }

    /**
     * The inline style of the DOM ring, an element absolutely positioned in the circle it goes around.
     *
     * @param colors {String[]}
     * @param width {Number} Pixels
     * @returns {String}
     */
    static getDomStyle(colors, width) {
        return `--route-overlay-ring-width: ${width}px; background: ${RouteOverlayRing.getCssBackground(colors)};`;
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
     * @param colors {String[]}
     */
    static drawOnCanvas(ctx, x, y, radius, width, colors) {
        let arcs = RouteOverlayRing.getArcs(colors);

        ctx.lineWidth = width;
        for (let i = 0; i < arcs.length; i++) {
            ctx.beginPath();
            ctx.arc(x, y, radius + (width / 2), arcs[i].startAngle, arcs[i].endAngle);
            ctx.strokeStyle = arcs[i].color;
            ctx.stroke();
        }
    }
}

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    module.exports = {
        RouteOverlayRing,
    };
}
