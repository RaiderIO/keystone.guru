// ---------------------------------------------------------------------------
// HullPolylineVisual draws a closed polyline as an offset hull around its points. Follows the global-script
// recipe from killzone.test.js: stub the base class and the util globals the hull builder calls, require the source.
// ---------------------------------------------------------------------------

global.PolylineVisual = class PolylineVisual {
};

const {HullPolylineVisual} = require('./hullpolylinevisual');

let arcSegments;

describe('HullPolylineVisual.createHullLayer', () => {
    let originalL;
    let originalHull;
    let originalCreateOffsetPolygon;

    beforeEach(() => {
        originalL = globalThis.L;
        originalHull = globalThis.hull;
        originalCreateOffsetPolygon = globalThis.createOffsetPolygon;

        globalThis.L = {polygon: vi.fn((latLngs, options) => ({latLngs, options}))};
        globalThis.hull = vi.fn((points) => points);
        globalThis.createOffsetPolygon = vi.fn((vertices) => vertices.map(vertex => [vertex.lat, vertex.lng]));
        arcSegments = vi.fn(() => 5);
    });

    afterEach(() => {
        globalThis.L = originalL;
        globalThis.hull = originalHull;
        globalThis.createOffsetPolygon = originalCreateOffsetPolygon;
    });

    it('createHullLayer_givenPoints_returnsPolygonAroundTheirHull', () => {
        // Arrange
        const visual = new HullPolylineVisual(null, {});
        // The fourth point lies inside the hull of the other three
        const points = [[-10, 10], [-20, 20], [-10, 30], [-12, 20]];
        globalThis.hull = vi.fn((hullInput) => hullInput.slice(0, 3));

        // Act
        const result = visual.createHullLayer(points, 2, arcSegments, {weight: 1});

        // Assert
        expect(globalThis.hull).toHaveBeenCalledWith(points, 100);
        expect(arcSegments).toHaveBeenCalledWith(3);
        expect(globalThis.createOffsetPolygon).toHaveBeenCalledWith(
            [{lat: -10, lng: 10}, {lat: -20, lng: 20}, {lat: -10, lng: 30}],
            2,
            5
        );
        expect(result.options).toEqual({weight: 1});
        expect(result.latLngs[0]).toHaveLength(3);
    });

    it('createHullLayer_givenTwoPoints_returnsPolygonAroundThem', () => {
        // Arrange
        const visual = new HullPolylineVisual(null, {});
        const points = [[-10, 10], [-20, 20]];

        // Act
        const result = visual.createHullLayer(points, 2, arcSegments, {weight: 1});

        // Assert
        expect(globalThis.hull).toHaveBeenCalledWith(points, 100);
        expect(arcSegments).toHaveBeenCalledWith(2);
        expect(result.latLngs).toEqual([[[-10, 10], [-20, 20]]]);
    });

    it('createHullLayer_givenSinglePoint_returnsNull', () => {
        // Arrange
        const visual = new HullPolylineVisual(null, {});

        // Act
        const result = visual.createHullLayer([[-10, 10]], 2, arcSegments, {weight: 1});

        // Assert
        expect(result).toBeNull();
        expect(globalThis.hull).not.toHaveBeenCalled();
    });

    it('createHullLayer_givenHullOfOnePoint_returnsNull', () => {
        // Arrange
        const visual = new HullPolylineVisual(null, {});
        globalThis.hull = vi.fn(() => [[-10, 10]]);

        // Act
        const result = visual.createHullLayer([[-10, 10], [-10, 10]], 2, arcSegments, {weight: 1});

        // Assert
        expect(result).toBeNull();
        expect(globalThis.L.polygon).not.toHaveBeenCalled();
    });

    it('createHullLayer_givenPolygonCreationThrows_returnsNull', () => {
        // Arrange
        const visual = new HullPolylineVisual(null, {});
        globalThis.L = {polygon: vi.fn(() => { throw new Error('Invalid LatLng'); })};
        const consoleError = vi.spyOn(console, 'error').mockImplementation(() => {});

        // Act
        const result = visual.createHullLayer([[-10, 10], [-20, 20], [-10, 30]], 2, arcSegments, {weight: 1});

        // Assert
        expect(result).toBeNull();
        expect(consoleError).toHaveBeenCalledWith('Unable to create offset hull polygon', expect.any(Error));
        consoleError.mockRestore();
    });
});

describe('HullPolylineVisual.bindLabel', () => {
    it('bindLabel_givenText_bindsAStickyTooltipAboveTheHull', () => {
        // Arrange
        const layer = {bindTooltip: vi.fn()};
        const visual = new HullPolylineVisual(null, {});
        visual.owner = {getVisualLayer: () => layer};

        // Act
        visual.bindLabel('G3: +20');

        // Assert
        expect(layer.bindTooltip).toHaveBeenCalledWith('G3: +20', {sticky: true, direction: 'top'});
    });
});
