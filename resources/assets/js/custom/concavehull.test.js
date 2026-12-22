import concaveman from 'concaveman';
import offsetPolygon from 'offset-polygon';
import {ConcaveHull} from './concavehull.ts';
import {createOffsetPolygon} from './util.ts';

// concaveman and offset-polygon, which the bundle puts on window.
const originalConcaveman = globalThis.concaveman;
const originalOffsetPolygon = globalThis.offsetPolygon;

beforeEach(() => {
    globalThis.concaveman = concaveman;
});

afterEach(() => {
    globalThis.concaveman = originalConcaveman;
    globalThis.offsetPolygon = originalOffsetPolygon;
});

/**
 * A U-shaped cloud of points: a 7x7 grid with the top middle cut out, slightly jittered so no three points are
 * collinear.
 *
 * @param {Number} spacing Distance between grid points, in map units
 * @returns {Array<[Number, Number]>}
 */
const uShape = (spacing) => {
    const points = [];
    for (let x = 0; x <= 6; x++) {
        for (let y = 0; y <= 6; y++) {
            if (x >= 2 && x <= 4 && y >= 2) {
                continue;
            }
            points.push([
                x * spacing + ((x * 7 + y * 3) % 5) * spacing / 25,
                y * spacing + ((x * 3 + y * 11) % 5) * spacing / 25,
            ]);
        }
    }

    return points;
};

/**
 * @param {[Number, Number]} point
 * @param {Array<[Number, Number]>} ring Closed ring
 * @returns {Boolean} True when the point lies inside the ring or on one of its edges
 */
const isInsideOrOnRing = (point, ring) => {
    const [x, y] = point;
    let inside = false;
    for (let i = 0; i < ring.length - 1; i++) {
        const [x1, y1] = ring[i];
        const [x2, y2] = ring[i + 1];

        const cross = (x2 - x1) * (y - y1) - (y2 - y1) * (x - x1);
        const withinBounds = x >= Math.min(x1, x2) && x <= Math.max(x1, x2) && y >= Math.min(y1, y2) && y <= Math.max(y1, y2);
        if (Math.abs(cross) < 1e-9 && withinBounds) {
            return true;
        }

        if ((y1 > y) !== (y2 > y) && x < (x2 - x1) * (y - y1) / (y2 - y1) + x1) {
            inside = !inside;
        }
    }

    return inside;
};

describe('ConcaveHull.getHull', () => {
    it('getHull_givenScatteredPoints_returnsClosedRingContainingAllPoints', () => {
        // Arrange
        const points = [[-10, 10], [-14, 25], [-30, 18], [-22, 12], [-18, 19], [-25, 28], [-12, 17]];

        // Act
        const result = ConcaveHull.getHull(points);

        // Assert
        expect(result.length).toBeGreaterThanOrEqual(4);
        expect(result[result.length - 1]).toEqual(result[0]);
        for (const point of points) {
            expect(isInsideOrOnRing(point, result), `${point} lies outside the hull`).toBe(true);
        }
        // The inner point is not part of the outline
        expect(result).not.toContainEqual([-18, 19]);
    });

    it('getHull_givenULargerThanTheLengthThreshold_returnsOutlineDippingIntoTheU', () => {
        // Arrange
        const points = uShape(50);

        // Act
        const result = ConcaveHull.getHull(points);

        // Assert
        // The bottom of the U's gap lies at y = 50; a convex outline would only touch the middle column at y = 300
        expect(result).toContainEqual([158, 50]);
        for (const point of points) {
            expect(isInsideOrOnRing(point, result), `${point} lies outside the hull`).toBe(true);
        }
    });

    it('getHull_givenUSmallerThanTheLengthThreshold_returnsConvexOutline', () => {
        // Arrange
        const points = uShape(10);

        // Act
        const result = ConcaveHull.getHull(points);

        // Assert
        const middleColumn = result.filter(point => point[0] > 25 && point[0] < 35);
        expect(middleColumn).toEqual([]);
        expect(result[result.length - 1]).toEqual(result[0]);
    });

    it('getHull_givenNoPoints_returnsEmptyArray', () => {
        // Act
        let result = null;
        const act = () => {
            result = ConcaveHull.getHull([]);
        };

        // Assert
        expect(act).not.toThrow();
        expect(result).toEqual([]);
    });

    it.each([
        ['OnePoint', [[-10, 10]]],
        ['OnlyDuplicatePoints', [[-10, 10], [-10, 10], [-10, 10]]],
    ])('getHull_given%s_returnsTwoPointRingOfThatPoint', (_, points) => {
        // Act
        const result = ConcaveHull.getHull(points);

        // Assert
        expect(result).toEqual([[-10, 10], [-10, 10]]);
    });

    it('getHull_givenOnlyDuplicatePoints_returnsHullThatOffsetsIntoANonEmptyOutline', () => {
        // Arrange
        globalThis.offsetPolygon = offsetPolygon;

        // Act
        const result = createOffsetPolygon(
            ConcaveHull.getHull([[-10, 10], [-10, 10]]).map(point => ({lat: point[0], lng: point[1]})),
            3,
            7
        );

        // Assert
        expect(result).toEqual([[-10, 10]]);
    });

    it.each([
        ['TwoPoints', [[-10, 10], [-20, 20]], [[-10, 10], [-20, 20]]],
        ['ThreeCollinearPoints', [[-10, 10], [-15, 15], [-20, 20]], [[-10, 10], [-20, 20]]],
    ])('getHull_given%s_returnsClosedRingThroughTheExtremes', (_, points, extremes) => {
        // Act
        const result = ConcaveHull.getHull(points);

        // Assert
        expect(result[result.length - 1]).toEqual(result[0]);
        for (const extreme of extremes) {
            expect(result).toContainEqual(extreme);
        }
    });
});
