export interface RouteOverlayRingArc {
    color: string;
    /** 1 for full strength */
    opacity: number;
}

/**
 * The ring around an enemy that visible route overlays pull: one equal arc per route, clockwise from the top, in the
 * order the arcs are given. Both enemy renderers draw it from here, so that they draw it identically.
 */
export class RouteOverlayRing {

    /**
     * @returns Canvas angles in radians
     */
    static getArcs(arcs: RouteOverlayRingArc[]): {color: string, opacity: number, startAngle: number, endAngle: number}[] {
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
     * @returns A CSS background with the arcs of {@see getArcs}
     */
    static getCssBackground(arcs: RouteOverlayRingArc[]): string {
        let degrees = 360 / arcs.length;
        let stops = arcs.map((arc, i) => `${RouteOverlayRing._getCssColor(arc)} ${i * degrees}deg ${(i + 1) * degrees}deg`);

        return `conic-gradient(${stops.join(', ')})`;
    }

    /**
     * The inline style of the DOM ring, an element absolutely positioned in the circle it goes around.
     *
     * @param width Pixels
     */
    static getDomStyle(arcs: RouteOverlayRingArc[], width: number): string {
        return `--route-overlay-ring-width: ${width}px; background: ${RouteOverlayRing.getCssBackground(arcs)};`;
    }

    /**
     * @param width Pixels
     * @param borderWidth Pixels; the border of the circle, which the ring goes around
     * @returns The CSS inset of the DOM ring
     */
    static getDomInset(width: number, borderWidth: number): string {
        return `-${borderWidth + width}px`;
    }

    /**
     * Strokes the ring just outside a circle.
     *
     * @param radius The outer radius of the circle the ring goes around
     */
    static drawOnCanvas(ctx: CanvasRenderingContext2D, x: number, y: number, radius: number, width: number, arcs: RouteOverlayRingArc[]) {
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
     * @private
     */
    static _getCssColor(arc: RouteOverlayRingArc): string {
        return arc.opacity >= 1 ? arc.color : `color-mix(in srgb, ${arc.color} ${Math.round(arc.opacity * 100)}%, transparent)`;
    }
}
