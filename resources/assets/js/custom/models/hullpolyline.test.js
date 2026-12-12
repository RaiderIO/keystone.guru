const {signalsOf} = require('../../test/signals');
// ---------------------------------------------------------------------------
// HullPolyline is the base of the closed polylines that are drawn as an offset hull outside the mapping
// editor (enemy packs, mountable areas). Follows the global-script recipe from killzone.test.js: stub the
// base class and the util globals the hull builder calls, require the source.
// ---------------------------------------------------------------------------

global.Polyline = class Polyline {
    static SIGNALS = signalsOf('Polyline');

    rebindTooltip() {}
};

const {HullPolyline} = require('./hullpolyline');

/**
 * @param overrides {Object} Methods to put on the instance, on top of the prototype's
 * @returns {HullPolyline}
 */
function buildHullPolyline(overrides = {}) {
    const hullPolyline = Object.create(HullPolyline.prototype);
    hullPolyline._getHullMargin = () => 2;
    hullPolyline._getHullArcSegments = () => arcSegments;
    hullPolyline._getHullPolygonOptions = () => ({weight: 1});

    return Object.assign(hullPolyline, overrides);
}

let arcSegments;

describe('HullPolyline._createHullLayer', () => {
    it('createHullLayer_givenPoints_drawsTheHullWithTheMarginArcSegmentsAndOptionsOfThePolyline', () => {
        // Arrange
        const layer = {};
        arcSegments = vi.fn();
        const hullPolyline = buildHullPolyline();
        hullPolyline.visual = {createHullLayer: vi.fn(() => layer)};
        const points = [[-10, 10], [-20, 20]];

        // Act
        const result = hullPolyline._createHullLayer(points);

        // Assert
        expect(hullPolyline.visual.createHullLayer).toHaveBeenCalledWith(points, 2, arcSegments, {weight: 1});
        expect(result).toBe(layer);
    });
});

describe('HullPolyline._updateHullLayer', () => {
    it('updateHullLayer_givenHullPoints_setsTheHullOnTheGroupAndRebindsTheTooltip', () => {
        // Arrange
        const layer = {};
        const group = {setLayerToMapObject: vi.fn()};
        const points = [[-10, 10], [-20, 20]];
        const hullPolyline = buildHullPolyline({
            _getHullPoints: () => points,
            _getHullMapObjectGroup: () => group,
            _createHullLayer: vi.fn(() => layer),
            rebindTooltip: vi.fn(),
        });

        // Act
        hullPolyline._updateHullLayer();

        // Assert
        expect(hullPolyline._createHullLayer).toHaveBeenCalledWith(points);
        expect(group.setLayerToMapObject).toHaveBeenCalledWith(layer, hullPolyline);
        expect(hullPolyline.rebindTooltip).toHaveBeenCalledTimes(1);
    });
});

describe('HullPolyline opt-outs', () => {
    it('isWeightEditable_givenHullPolyline_returnsFalse', () => {
        // Arrange
        const hullPolyline = buildHullPolyline();

        // Act
        const isWeightEditable = hullPolyline._isWeightEditable();

        // Assert
        expect(isWeightEditable).toBe(false);
    });

    it('isAnimatable_givenHullPolyline_returnsFalse', () => {
        // Arrange
        const hullPolyline = buildHullPolyline();

        // Act
        const isAnimatable = hullPolyline._isAnimatable();

        // Assert
        expect(isAnimatable).toBe(false);
    });
});
