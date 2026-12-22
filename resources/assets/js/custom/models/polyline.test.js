import {c} from '../constants.ts';
import {DungeonMap} from '../dungeonmap.js';
import {PolylineVisual} from '../polylinevisuals/polylinevisual.js';
import {MapObject} from './mapobject.ts';
import {Polyline} from './polyline.ts';

// ---------------------------------------------------------------------------
// Polyline is the base of every map object that owns a polyline. Most are open lines, but an enemy pack is a
// closed shape without a weight picker or an animated layer; these tests pin the seams that make both work.
// ---------------------------------------------------------------------------

afterEach(() => {
    vi.restoreAllMocks();
});

/**
 * @param {Object} geometry The GeoJSON geometry the layer reports
 * @returns {Polyline}
 */
function buildPolyline(geometry) {
    const polyline = Object.create(Polyline.prototype);
    polyline.polyline = {color: '#ff0000', color_animated: null, weight: 3};
    polyline.layer = {
        toGeoJSON: () => ({geometry}),
        setStyle: vi.fn(),
        redraw: vi.fn(),
    };
    polyline.map = {
        drawnLayers: {
            hasLayer: vi.fn(() => false),
            addLayer: vi.fn(),
            removeLayer: vi.fn(),
        },
    };
    polyline._assignPopup = vi.fn();
    polyline.visual = new PolylineVisual(polyline.map, polyline);

    return polyline;
}

describe('Polyline.getVertices', () => {
    it('getVertices_givenLineString_returnsEveryVertex', () => {
        // Arrange
        const polyline = buildPolyline({type: 'LineString', coordinates: [[2, -1], [4, -3]]});

        // Act
        const vertices = polyline.getVertices();

        // Assert
        expect(vertices).toEqual([{lat: -1, lng: 2}, {lat: -3, lng: 4}]);
    });

    it('getVertices_givenPolygon_returnsTheOuterRingWithoutItsClosingVertex', () => {
        // Arrange
        const polyline = buildPolyline({type: 'Polygon', coordinates: [[[2, -1], [4, -3], [6, -5], [2, -1]]]});

        // Act
        const vertices = polyline.getVertices();

        // Assert
        expect(vertices).toEqual([{lat: -1, lng: 2}, {lat: -3, lng: 4}, {lat: -5, lng: 6}]);
    });
});

describe('Polyline.setPolylineWeight', () => {
    it('setPolylineWeight_givenEditableWeight_restylesTheLayer', () => {
        // Arrange
        const polyline = buildPolyline({type: 'LineString', coordinates: []});

        // Act
        polyline.setPolylineWeight(5);

        // Assert
        expect(polyline.polyline.weight).toBe(5);
        expect(polyline.layer.setStyle).toHaveBeenCalledWith({weight: 5});
    });

    it('setPolylineWeight_givenWeightNotEditable_storesTheWeightButKeepsTheLayerStyle', () => {
        // Arrange
        const polyline = buildPolyline({type: 'Polygon', coordinates: []});
        polyline._isWeightEditable = () => false;

        // Act
        polyline.setPolylineWeight(5);

        // Assert
        expect(polyline.polyline.weight).toBe(5);
        expect(polyline.layer.setStyle).not.toHaveBeenCalled();
    });

    it('setPolylineWeight_givenAnAnimatedLayer_restylesItToo', () => {
        // Arrange
        const polyline = buildPolyline({type: 'LineString', coordinates: []});
        polyline.visual.layerAnimated = {setStyle: vi.fn(), redraw: vi.fn()};

        // Act
        polyline.setPolylineWeight(5);

        // Assert
        expect(polyline.visual.layerAnimated.setStyle).toHaveBeenCalledWith({weight: 5});
        expect(polyline.visual.layerAnimated.redraw).toHaveBeenCalledTimes(1);
    });
});

describe('Polyline.setPolylineColorAnimated', () => {
    let animatedLayer;
    let originalAntPath;

    beforeEach(() => {
        animatedLayer = {};
        // leaflet-ant-path is not loaded under test.
        originalAntPath = L.polyline.antPath;
        L.polyline.antPath = vi.fn(() => animatedLayer);
    });

    afterEach(() => {
        L.polyline.antPath = originalAntPath;
    });

    it('setPolylineColorAnimated_givenAnimatableWithAColor_showsAnAnimatedLayerAlongTheVertices', () => {
        // Arrange
        const polyline = buildPolyline({type: 'LineString', coordinates: [[2, -1], [4, -3]]});

        // Act
        polyline.setPolylineColorAnimated('#00ff00');

        // Assert
        expect(L.polyline.antPath).toHaveBeenCalledWith(
            [{lat: -1, lng: 2}, {lat: -3, lng: 4}],
            {...c.map.polyline.polylineOptionsAnimated, color: '#ff0000', pulseColor: '#00ff00', weight: 3}
        );
        expect(polyline.visual.layerAnimated).toBe(animatedLayer);
        expect(polyline._assignPopup).toHaveBeenCalledWith(animatedLayer);
        expect(polyline.map.drawnLayers.addLayer).toHaveBeenCalledWith(animatedLayer);
    });

    it('setPolylineColorAnimated_givenNull_removesTheExistingAnimatedLayer', () => {
        // Arrange
        const polyline = buildPolyline({type: 'LineString', coordinates: []});
        const previousAnimatedLayer = {};
        polyline.visual.layerAnimated = previousAnimatedLayer;
        polyline.map.drawnLayers.hasLayer = vi.fn((layer) => layer === previousAnimatedLayer);

        // Act
        polyline.setPolylineColorAnimated(null);

        // Assert
        expect(polyline.polyline.color_animated).toBeNull();
        expect(polyline.map.drawnLayers.removeLayer).toHaveBeenCalledWith(previousAnimatedLayer);
        expect(polyline.visual.layerAnimated).toBeNull();
        expect(L.polyline.antPath).not.toHaveBeenCalled();
    });

    it('setPolylineColorAnimated_givenNotAnimatable_storesTheColorWithoutAnAnimatedLayer', () => {
        // Arrange
        const polyline = buildPolyline({type: 'Polygon', coordinates: [[[2, -1], [4, -3], [2, -1]]]});
        polyline._isAnimatable = () => false;
        polyline.visual.setAnimatedLayerVisibility = vi.fn();

        // Act
        polyline.setPolylineColorAnimated('#00ff00');

        // Assert
        expect(polyline.polyline.color_animated).toBe('#00ff00');
        expect(polyline.visual.layerAnimated).toBeNull();
        expect(L.polyline.antPath).not.toHaveBeenCalled();
        expect(polyline.visual.setAnimatedLayerVisibility).not.toHaveBeenCalledWith(true);
    });
});

describe('Polyline._getDecorator', () => {
    it('getDecorator_givenPolyline_drawsTheDecoratorInTheColorOfThePolyline', () => {
        // Arrange
        const decorator = {};
        const polyline = buildPolyline({type: 'LineString', coordinates: []});
        polyline.visual = {createDecorator: vi.fn(() => decorator)};

        // Act
        const result = polyline._getDecorator();

        // Assert
        expect(polyline.visual.createDecorator).toHaveBeenCalledWith('#ff0000');
        expect(result).toBe(decorator);
    });
});

describe('Polyline.bindVisualPopup', () => {
    it('bindVisualPopup_givenLayer_assignsThePopupOfThePolyline', () => {
        // Arrange
        const layer = {};
        const polyline = buildPolyline({type: 'LineString', coordinates: []});

        // Act
        polyline.bindVisualPopup(layer);

        // Assert
        expect(polyline._assignPopup).toHaveBeenCalledWith(layer);
    });
});

describe('Polyline._isColorEditable', () => {
    it('isColorEditable_givenPolyline_returnsTrue', () => {
        // Arrange
        const polyline = buildPolyline({type: 'LineString', coordinates: []});

        // Act
        const isColorEditable = polyline._isColorEditable();

        // Assert
        expect(isColorEditable).toBe(true);
    });
});

describe('Polyline._onMapBeforeRefresh', () => {
    it('onMapBeforeRefresh_givenARefresh_runsTheMapObjectHandlerAndHidesTheAnimatedLayer', () => {
        // Arrange
        const mapObjectBeforeRefresh = vi.spyOn(MapObject.prototype, '_onMapBeforeRefresh').mockImplementation(() => {
        });
        const polyline = buildPolyline({type: 'LineString', coordinates: [[2, -1], [4, -3]]});
        polyline.visual.setAnimatedLayerVisibility = vi.fn();
        const mapBeforeRefreshEvent = {data: {}};

        // Act
        polyline._onMapBeforeRefresh(mapBeforeRefreshEvent);

        // Assert
        expect(mapObjectBeforeRefresh).toHaveBeenCalledExactlyOnceWith(mapBeforeRefreshEvent);
        expect(polyline.visual.setAnimatedLayerVisibility).toHaveBeenCalledExactlyOnceWith(false);
    });
});

describe('Polyline constructor', () => {
    const originalGetState = global.getState;

    afterEach(() => {
        global.getState = originalGetState;
    });

    it('constructor_givenAttributeDefaults_keepsTheDefaultsTheMapObjectConstructorSet', () => {
        // Arrange
        global.getState = () => ({
            getMapContext: () => ({getMappingVersion: () => ({id: 7})}),
            getCurrentFloor: () => ({id: 3}),
            hasPatreonBenefit: () => false,
        });
        const map = Object.create(DungeonMap.prototype);
        map.options = {factions: [], teemingOptions: []};
        map.register = vi.fn();

        // Act
        const polyline = new Polyline(map, null, {name: 'path'});

        // Assert
        expect(polyline.floor_id).toBe(3);
        expect(polyline.mapping_version_id).toBe(7);
        expect(polyline.polyline).toMatchObject({color_animated: null, weight: c.map.polyline.defaultWeight});
    });
});
