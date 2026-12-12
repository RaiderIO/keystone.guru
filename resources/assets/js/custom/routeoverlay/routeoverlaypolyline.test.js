// Leaflet is not loaded in the test runner: L.Polyline only needs extend() and a _projectLatlngs that projects flat
// lat/lngs one to one, so the offset is tested on the points it produces.
class FakeLatLng {
    constructor(lat, lng) {
        this.lat = lat;
        this.lng = lng;
    }
}

function FakePolyline() {
}

FakePolyline.prototype._projectLatlngs = function (latlngs, result, projectedBounds) {
    let ring = latlngs.map(latLng => ({x: latLng.lng, y: latLng.lat}));
    ring.forEach(point => projectedBounds.extend(point));
    result.push(ring);
};
FakePolyline.extend = (properties) => {
    const Extended = function (options = {}) {
        this.options = {...Extended.prototype.options, ...options};
    };
    Extended.prototype = Object.assign(Object.create(FakePolyline.prototype), properties);

    return Extended;
};

global.L = {
    Polyline: FakePolyline,
    LatLng: FakeLatLng,
    point: (x, y) => ({x, y}),
};

const {RouteOverlayPolyline} = require('./routeoverlaypolyline');

/**
 * @returns {{points: Object[], extend: function(Object)}}
 */
function makeBounds() {
    const bounds = {
        points: [],
        extend: (point) => bounds.points.push(point),
    };

    return bounds;
}

describe('RouteOverlayPolyline.offsetPoints', () => {
    it('offsetPoints_givenAStraightLine_movesEveryPointToTheRightOfTheDirectionOfTravel', () => {
        // Arrange: travelling right along screen x, so right is down (+y)
        const points = [{x: 0, y: 0}, {x: 10, y: 0}, {x: 20, y: 0}];

        // Act
        const result = RouteOverlayPolyline.offsetPoints(points, 4);

        // Assert
        expect(result).toEqual([{x: 0, y: 4}, {x: 10, y: 4}, {x: 20, y: 4}]);
    });

    it('offsetPoints_givenANegativeOffset_movesThePointsToTheLeft', () => {
        // Arrange
        const points = [{x: 0, y: 0}, {x: 0, y: 10}];

        // Act
        const result = RouteOverlayPolyline.offsetPoints(points, -3);

        // Assert: travelling down, so left is +x
        expect(result[0].x).toBeCloseTo(3, 10);
        expect(result[0].y).toBeCloseTo(0, 10);
        expect(result[1].x).toBeCloseTo(3, 10);
        expect(result[1].y).toBeCloseTo(10, 10);
    });

    it('offsetPoints_givenARightAngle_keepsBothSegmentsTheOffsetAway', () => {
        // Arrange: right, then down
        const points = [{x: 0, y: 0}, {x: 10, y: 0}, {x: 10, y: 10}];

        // Act
        const result = RouteOverlayPolyline.offsetPoints(points, 2);

        // Assert: the corner moves inwards along the bisector, 2 from both segments
        expect(result[1].x).toBeCloseTo(8, 10);
        expect(result[1].y).toBeCloseTo(2, 10);
    });

    it('offsetPoints_givenAVerySharpTurn_cutsTheCornerShort', () => {
        // Arrange: right, then almost straight back
        const points = [{x: 0, y: 0}, {x: 100, y: 0}, {x: 0, y: 1}];

        // Act
        const result = RouteOverlayPolyline.offsetPoints(points, 2);

        // Assert
        const distance = Math.hypot(result[1].x - 100, result[1].y);
        expect(distance).toBeLessThanOrEqual(2 / 0.35 + 1e-9);
    });

    it('offsetPoints_givenALineTurningStraightBack_movesTheTurningPointToTheRightOfTheWayBack', () => {
        // Arrange: right, then straight back left
        const points = [{x: 0, y: 0}, {x: 10, y: 0}, {x: 0, y: 0}];

        // Act
        const result = RouteOverlayPolyline.offsetPoints(points, 2);

        // Assert: the right of travelling left is up (-y)
        expect(result[1].x).toBeCloseTo(10, 10);
        expect(result[1].y).toBeCloseTo(-2, 10);
    });

    it('offsetPoints_givenRepeatedPoints_dropsTheRepeats', () => {
        // Arrange
        const points = [{x: 0, y: 0}, {x: 0, y: 0}, {x: 10, y: 0}];

        // Act
        const result = RouteOverlayPolyline.offsetPoints(points, 1);

        // Assert
        expect(result).toEqual([{x: 0, y: 1}, {x: 10, y: 1}]);
    });
});

describe('RouteOverlayPolyline._projectLatlngs', () => {
    it('_projectLatlngs_givenAnOffset_projectsTheOffsetPointsAndBoundsThem', () => {
        // Arrange
        const polyline = new RouteOverlayPolyline({offset: 4});
        const result = [];
        const bounds = makeBounds();

        // Act
        polyline._projectLatlngs([new FakeLatLng(0, 0), new FakeLatLng(0, 10)], result, bounds);

        // Assert
        expect(result).toEqual([[{x: 0, y: 4}, {x: 10, y: 4}]]);
        expect(bounds.points).toContainEqual({x: 0, y: 4});
        expect(bounds.points).toContainEqual({x: 10, y: 4});
    });

    it('_projectLatlngs_givenNoOffset_projectsThePointsAsTheyAre', () => {
        // Arrange
        const polyline = new RouteOverlayPolyline();
        const result = [];

        // Act
        polyline._projectLatlngs([new FakeLatLng(0, 0), new FakeLatLng(0, 10)], result, makeBounds());

        // Assert
        expect(result).toEqual([[{x: 0, y: 0}, {x: 10, y: 0}]]);
    });
});
