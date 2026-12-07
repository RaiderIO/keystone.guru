// RouteOverlayRing is pure: angles, a CSS gradient and canvas calls on a recording context.
const {RouteOverlayRing} = require('./routeoverlayring');

describe('RouteOverlayRing.getArcs', () => {
    it('getArcs_givenThreeColours_returnsThreeEqualArcsClockwiseFromTheTop', () => {
        // Arrange
        const colors = ['#111111', '#222222', '#333333'];

        // Act
        const arcs = RouteOverlayRing.getArcs(colors);

        // Assert
        const third = (Math.PI * 2) / 3;
        expect(arcs.map(arc => arc.color)).toEqual(colors);
        expect(arcs[0].startAngle).toBeCloseTo(-Math.PI / 2, 10);
        arcs.forEach((arc, i) => {
            expect(arc.startAngle).toBeCloseTo(-Math.PI / 2 + i * third, 10);
            expect(arc.endAngle - arc.startAngle).toBeCloseTo(third, 10);
        });
        expect(arcs[2].endAngle).toBeCloseTo(Math.PI * 1.5, 10);
    });

    it('getArcs_givenOneColour_returnsTheWholeCircle', () => {
        // Arrange
        const colors = ['#111111'];

        // Act
        const arcs = RouteOverlayRing.getArcs(colors);

        // Assert
        expect(arcs).toHaveLength(1);
        expect(arcs[0].endAngle - arcs[0].startAngle).toBeCloseTo(Math.PI * 2, 10);
    });
});

describe('RouteOverlayRing.getCssBackground', () => {
    it('getCssBackground_givenTwoColours_returnsAConicGradientOfTwoHalvesFromTheTop', () => {
        // Arrange
        const colors = ['#111111', '#222222'];

        // Act
        const background = RouteOverlayRing.getCssBackground(colors);

        // Assert
        expect(background).toBe('conic-gradient(#111111 0deg 180deg, #222222 180deg 360deg)');
    });
});

describe('RouteOverlayRing.getDomStyle', () => {
    it('getDomStyle_givenColoursAndWidth_setsTheRingWidthAndTheGradient', () => {
        // Arrange
        const colors = ['#111111'];

        // Act
        const style = RouteOverlayRing.getDomStyle(colors, 3);

        // Assert
        expect(style).toBe('--route-overlay-ring-width: 3px; background: conic-gradient(#111111 0deg 360deg);');
    });

    it('getDomInset_givenABorder_putsTheRingJustOutsideIt', () => {
        // Act
        const inset = RouteOverlayRing.getDomInset(3, 4);

        // Assert
        expect(inset).toBe('-7px');
    });
});

describe('RouteOverlayRing.drawOnCanvas', () => {
    it('drawOnCanvas_givenTwoColours_strokesTwoHalvesJustOutsideTheCircle', () => {
        // Arrange
        const calls = [];
        const ctx = {
            beginPath: () => calls.push(['beginPath']),
            arc: (...args) => calls.push(['arc', ...args]),
            stroke: () => calls.push(['stroke', ctx.strokeStyle, ctx.lineWidth]),
            strokeStyle: null,
            lineWidth: 1,
        };

        // Act
        RouteOverlayRing.drawOnCanvas(ctx, 100, 200, 20, 4, ['#111111', '#222222']);

        // Assert
        expect(calls).toEqual([
            ['beginPath'],
            ['arc', 100, 200, 22, -Math.PI / 2, Math.PI / 2],
            ['stroke', '#111111', 4],
            ['beginPath'],
            ['arc', 100, 200, 22, Math.PI / 2, Math.PI * 1.5],
            ['stroke', '#222222', 4],
        ]);
    });
});
