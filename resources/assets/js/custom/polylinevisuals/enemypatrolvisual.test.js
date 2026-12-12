// ---------------------------------------------------------------------------
// EnemyPatrolVisual draws an enemy patrol: its smoothed route, the dashes and arrow heads along it and its highlight.
// Follows the global-script recipe from killzone.test.js: Leaflet and the offset builder are recording stand-ins,
// the owner is a hand-rolled fake.
// ---------------------------------------------------------------------------

global.PolylineVisual = class PolylineVisual {
    constructor(map, owner) {
        this.map = map;
        this.owner = owner;
    }
};
global.c = {
    map: {
        enemypatrol: {
            margin: 3,
            arcSegments: (count) => count * 2,
            polylineOptions: {weight: 2},
            polylineOptionsHighlighted: {weight: 5},
            polylineDecoratorOptions: {opacity: 0.8},
        },
    },
};
global.$.extend = Object.assign;
global.L = {
    polylineDecorator: vi.fn((layer, options) => ({layer, options})),
    Symbol: {
        dash: (options) => ({dash: options}),
        arrowHead: (options) => ({arrowHead: options}),
    },
};
global.createOffsetPolygon = vi.fn();

const {EnemyPatrolVisual} = require('./enemypatrolvisual');

/**
 * @returns {EnemyPatrolVisual}
 */
function buildVisual() {
    const layer = {setLatLngs: vi.fn(), setStyle: vi.fn(), redraw: vi.fn()};

    return new EnemyPatrolVisual(null, {getVisualLayer: () => layer});
}

describe('EnemyPatrolVisual.updateOffsetLayer', () => {
    it('updateOffsetLayer_givenARouteThatSmoothes_setsTheOffsetPointsOnTheLayer', () => {
        // Arrange
        const visual = buildVisual();
        const vertices = [{lat: 1, lng: 1}, {lat: 2, lng: 2}, {lat: 3, lng: 1}];
        const offset = [[1, 1], [2, 2], [3, 3], [4, 4]];
        createOffsetPolygon.mockReturnValueOnce(offset);

        // Act
        const result = visual.updateOffsetLayer(vertices);

        // Assert
        expect(result).toBe(true);
        expect(createOffsetPolygon).toHaveBeenCalledWith(vertices, 3, 6, true);
        expect(visual.owner.getVisualLayer().setLatLngs).toHaveBeenCalledWith(offset);
    });

    it('updateOffsetLayer_givenTooFewOffsetPoints_leavesTheLayerAlone', () => {
        // Arrange
        const visual = buildVisual();
        createOffsetPolygon.mockReturnValueOnce([[1, 1], [2, 2], [3, 3]]);

        // Act
        const result = visual.updateOffsetLayer([{lat: 1, lng: 1}, {lat: 2, lng: 2}]);

        // Assert
        expect(result).toBe(false);
        expect(visual.owner.getVisualLayer().setLatLngs).not.toHaveBeenCalled();
    });
});

describe('EnemyPatrolVisual.setHighlighted', () => {
    it('setHighlighted_givenTrue_restylesWithTheHighlightedOptions', () => {
        // Arrange
        const visual = buildVisual();
        const layer = visual.owner.getVisualLayer();

        // Act
        visual.setHighlighted(true, '#ff0000');

        // Assert
        expect(layer.setStyle).toHaveBeenCalledWith({weight: 5, color: '#ff0000'});
        expect(layer.redraw).toHaveBeenCalledTimes(1);
    });

    it('setHighlighted_givenFalse_restylesWithTheNormalOptions', () => {
        // Arrange
        const visual = buildVisual();
        const layer = visual.owner.getVisualLayer();

        // Act
        visual.setHighlighted(false, '#00ff00');

        // Assert
        expect(layer.setStyle).toHaveBeenCalledWith({weight: 2, color: '#00ff00'});
        expect(layer.redraw).toHaveBeenCalledTimes(1);
    });

    it('setHighlighted_givenAnything_leavesTheSharedOptionsUntouched', () => {
        // Arrange
        const visual = buildVisual();

        // Act
        visual.setHighlighted(true, '#ff0000');

        // Assert
        expect(c.map.enemypatrol.polylineOptionsHighlighted).toEqual({weight: 5});
    });
});

describe('EnemyPatrolVisual.createDecorator', () => {
    it('createDecorator_givenAColor_drawsDashesAndArrowHeadsInThatColor', () => {
        // Arrange
        const visual = buildVisual();

        // Act
        const decorator = visual.createDecorator('#123456');

        // Assert
        expect(decorator.layer).toBe(visual.owner.getVisualLayer());
        expect(decorator.options.patterns).toEqual([
            {offset: 12, repeat: 25, symbol: {dash: {pixelSize: 10, pathOptions: {opacity: 0.8, color: '#123456'}}}},
            {offset: 25, repeat: 50, symbol: {arrowHead: {pixelSize: 12, pathOptions: {opacity: 0.8, weight: 0, color: '#123456'}}}},
        ]);
    });
});
