// ---------------------------------------------------------------------------
// PolylineVisual draws a polyline from what its owner tells it: the colour and weight of its layer, its animated
// layer and its arrow heads. Follows the global-script recipe from killzone.test.js: Leaflet is a recording
// stand-in, the owner and map are hand-rolled fakes.
// ---------------------------------------------------------------------------

global.c = {map: {polyline: {polylineOptionsAnimated: {delay: 400}}}};
global.$.extend = Object.assign;

const {PolylineVisual} = require('./polylinevisual');

/**
 * @param options {Object}
 * @returns {PolylineVisual}
 */
function buildVisual(options = {}) {
    const owner = {
        layer: {setStyle: vi.fn(), redraw: vi.fn()},
        getVisualLayer() {
            return this.layer;
        },
        getVisualVertices: () => [{lat: -1, lng: 2}, {lat: -3, lng: 4}],
        bindVisualPopup: vi.fn(),
    };
    const map = {
        drawnLayers: {
            hasLayer: vi.fn(() => false),
            addLayer: vi.fn(),
            removeLayer: vi.fn(),
        },
    };

    return new PolylineVisual(map, owner, options);
}

describe('PolylineVisual.setColor', () => {
    it('setColor_givenColor_restylesTheLayer', () => {
        // Arrange
        const visual = buildVisual();

        // Act
        visual.setColor('#00ff00');

        // Assert
        expect(visual.owner.layer.setStyle).toHaveBeenCalledWith({fillColor: '#00ff00', color: '#00ff00'});
        expect(visual.owner.layer.redraw).toHaveBeenCalledTimes(1);
    });
});

describe('PolylineVisual.setWeight', () => {
    it('setWeight_givenNoAnimatedLayer_restylesTheLayer', () => {
        // Arrange
        const visual = buildVisual();

        // Act
        visual.setWeight(5);

        // Assert
        expect(visual.owner.layer.setStyle).toHaveBeenCalledWith({weight: 5});
        expect(visual.owner.layer.redraw).toHaveBeenCalledTimes(1);
    });
});

describe('PolylineVisual.setAnimated', () => {
    let animatedLayer;

    beforeEach(() => {
        animatedLayer = {};
        global.L = {polyline: {antPath: vi.fn(() => animatedLayer)}};
    });

    it('setAnimated_givenStyle_showsAnAnimatedLayerAlongTheVerticesWithThePopupOfTheOwner', () => {
        // Arrange
        const visual = buildVisual();

        // Act
        visual.setAnimated({color: '#ff0000', colorAnimated: '#00ff00', weight: 3});

        // Assert
        expect(L.polyline.antPath).toHaveBeenCalledWith(
            [{lat: -1, lng: 2}, {lat: -3, lng: 4}],
            {delay: 400, color: '#ff0000', pulseColor: '#00ff00', weight: 3}
        );
        expect(visual.layerAnimated).toBe(animatedLayer);
        expect(visual.owner.bindVisualPopup).toHaveBeenCalledWith(animatedLayer);
        expect(visual.map.drawnLayers.addLayer).toHaveBeenCalledWith(animatedLayer);
    });

    it('setAnimated_givenNull_removesTheExistingAnimatedLayer', () => {
        // Arrange
        const visual = buildVisual();
        const previousAnimatedLayer = {};
        visual.layerAnimated = previousAnimatedLayer;
        visual.map.drawnLayers.hasLayer = vi.fn((layer) => layer === previousAnimatedLayer);

        // Act
        visual.setAnimated(null);

        // Assert
        expect(visual.map.drawnLayers.removeLayer).toHaveBeenCalledWith(previousAnimatedLayer);
        expect(visual.layerAnimated).toBeNull();
        expect(L.polyline.antPath).not.toHaveBeenCalled();
    });
});

describe('PolylineVisual.removeAnimatedLayer', () => {
    it('removeAnimatedLayer_givenAnimatedLayerOnTheMap_takesItOffAndForgetsIt', () => {
        // Arrange
        const visual = buildVisual();
        const animatedLayer = {};
        visual.layerAnimated = animatedLayer;
        visual.map.drawnLayers.hasLayer = vi.fn(() => true);

        // Act
        visual.removeAnimatedLayer();

        // Assert
        expect(visual.map.drawnLayers.removeLayer).toHaveBeenCalledWith(animatedLayer);
        expect(visual.layerAnimated).toBeNull();
    });
});

describe('PolylineVisual.setAnimatedLayerVisibility', () => {
    it('setAnimatedLayerVisibility_givenVisibleAndAlreadyOnTheMap_doesNotAddItAgain', () => {
        // Arrange
        const visual = buildVisual();
        visual.layerAnimated = {};
        visual.map.drawnLayers.hasLayer = vi.fn(() => true);

        // Act
        visual.setAnimatedLayerVisibility(true);

        // Assert
        expect(visual.map.drawnLayers.hasLayer).toHaveBeenCalledWith(visual.layerAnimated);
        expect(visual.map.drawnLayers.addLayer).not.toHaveBeenCalled();
    });

    it('setAnimatedLayerVisibility_givenHiddenWhileNotOnTheMap_doesNotRemoveIt', () => {
        // Arrange
        const visual = buildVisual();
        visual.layerAnimated = {};

        // Act
        visual.setAnimatedLayerVisibility(false);

        // Assert
        expect(visual.map.drawnLayers.hasLayer).toHaveBeenCalledWith(visual.layerAnimated);
        expect(visual.map.drawnLayers.removeLayer).not.toHaveBeenCalled();
    });
});

describe('PolylineVisual.createDecorator', () => {
    beforeEach(() => {
        global.L = {
            polylineDecorator: vi.fn((layer, options) => ({layer, options})),
            Symbol: {arrowHead: vi.fn((options) => ({arrowHead: options}))},
        };
    });

    it('createDecorator_givenDecoratorOption_returnsArrowHeadsAlongTheLayerInTheColor', () => {
        // Arrange
        const visual = buildVisual({decorator: {offset: 25, repeat: 100, pixelSize: 12}});

        // Act
        const result = visual.createDecorator('#00ff00');

        // Assert
        expect(result.layer).toBe(visual.owner.layer);
        expect(result.options).toEqual({
            patterns: [
                {
                    offset: 25,
                    repeat: 100,
                    symbol: {arrowHead: {pixelSize: 12, pathOptions: {fillOpacity: 1, weight: 0, color: '#00ff00'}}},
                },
            ],
        });
    });

    it('createDecorator_givenNoDecoratorOption_returnsNull', () => {
        // Arrange
        const visual = buildVisual();

        // Act
        const result = visual.createDecorator('#00ff00');

        // Assert
        expect(result).toBeNull();
        expect(L.polylineDecorator).not.toHaveBeenCalled();
    });
});
