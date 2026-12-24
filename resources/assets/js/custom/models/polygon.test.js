import {c} from '../constants.ts';
import {PolylineVisual} from '../polylinevisuals/polylinevisual.ts';
import {Polygon} from './polygon.ts';

/**
 * A polygon without its constructor, which wants a real map.
 *
 * @param {L.Polygon} layer
 * @returns {Polygon}
 */
function buildPolygon(layer) {
    const polygon = Object.create(Polygon.prototype);
    polygon.layer = layer;
    polygon.polyline = {color: '#ff0000', color_animated: null, weight: 3};
    polygon.visual = new PolylineVisual(null, polygon);

    return polygon;
}

const TRIANGLE = [[0, 0], [0, 10], [10, 10]];

describe('Polygon', () => {
    it('setFillOpacity_givenPercentage_fillsTheLayerWithTheFraction', () => {
        // Arrange
        const polygon = buildPolygon(L.polygon(TRIANGLE));

        // Act
        polygon.setFillOpacity(70);

        // Assert
        expect(polygon.fill_opacity).toBe(70);
        expect(polygon.layer.options.fillOpacity).toBeCloseTo(0.7);
    });

    it('setPolylineColor_givenColor_fillsTheLayerWithTheStrokeColor', () => {
        // Arrange
        const polygon = buildPolygon(L.polygon(TRIANGLE, {color: '#000000', fillColor: '#ffffff'}));

        // Act
        polygon.setPolylineColor('#00ff00');

        // Assert
        expect(polygon.layer.options.color).toBe('#00ff00');
        expect(polygon.layer.options.fillColor).toBe('#00ff00');
    });

    it('onLayerInit_givenANewLayer_refusesCrossingEdgesAndTooManyVerticesWhileEditing', () => {
        // Arrange
        const polygon = buildPolygon(L.polygon(TRIANGLE));

        // Act
        polygon.onLayerInit();

        // Assert
        expect(polygon.layer.options.poly).toEqual({allowIntersection: false, drawError: c.map.polygon.drawError});
        expect(polygon.layer.options.maxVertices).toBe(100);
    });

    it.each([
        ['0', 1],
        ['4', 4],
        [undefined, 3],
    ])('getPolylineWeightDefault_givenLineWeightSetting%s_returns%i', (setting, expected) => {
        // Arrange
        const originalDefaultWeight = c.map.polyline.defaultWeight;
        c.map.polyline.defaultWeight = setting;

        // Act
        const weight = buildPolygon(L.polygon(TRIANGLE))._getPolylineWeightDefault();

        // Assert
        c.map.polyline.defaultWeight = originalDefaultWeight;
        expect(weight).toBe(expected);
    });

    it('isAnimatable_givenPolygon_returnsFalse', () => {
        // Arrange, Act, Assert
        expect(buildPolygon(L.polygon(TRIANGLE))._isAnimatable()).toBe(false);
    });
});

describe('L.Draw.RoutePolygon', () => {
    const originalMaxVertices = c.map.polygon.maxVertices;

    afterEach(() => {
        c.map.polygon.maxVertices = originalMaxVertices;
        vi.restoreAllMocks();
    });

    it('addVertex_givenTheMostVerticesAPolygonMayHave_finishesTheShape', () => {
        // Arrange
        c.map.polygon.maxVertices = 4;
        const handler = Object.create(L.Draw.RoutePolygon.prototype);
        handler._markers = [];
        handler._finishShape = vi.fn();
        vi.spyOn(L.Draw.Polygon.prototype, 'addVertex').mockImplementation(function (latlng) {
            this._markers.push(latlng);
        });

        // Act
        for (let i = 0; i < 3; i++) {
            handler.addVertex([i, i]);
        }
        const finishedAfterThree = handler._finishShape.mock.calls.length;
        handler.addVertex([3, 3]);
        handler.addVertex([4, 4]);

        // Assert
        expect(finishedAfterThree).toBe(0);
        expect(handler._finishShape).toHaveBeenCalledTimes(2);
        expect(handler._markers).toHaveLength(4);
    });
});
