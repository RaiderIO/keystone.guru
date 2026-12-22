import {DungeonTransportVisual} from './dungeontransportvisual.ts';

// ---------------------------------------------------------------------------
// DungeonTransportVisual draws a transport's line to its partner and its path, and hands its click and hover to the
// transport. Leaflet is real; the leaflet-polylinedecorator plugin it relies on is a recording stand-in, the owner
// and map are hand-rolled fakes.
// ---------------------------------------------------------------------------

let originalPolylineDecorator;
let originalSymbol;

beforeEach(() => {
    originalPolylineDecorator = L.polylineDecorator;
    originalSymbol = L.Symbol;
    L.polylineDecorator = (polyline, options) => ({type: 'decorator', polyline, options});
    L.Symbol = {arrowHead: (options) => ({type: 'arrowHead', options})};
});

afterEach(() => {
    L.polylineDecorator = originalPolylineDecorator;
    L.Symbol = originalSymbol;
});

/**
 * @returns {DungeonTransportVisual}
 */
function buildVisual() {
    const layer = {
        handlers: {},
        on(event, handler) {
            this.handlers[event] = handler;

            return this;
        },
    };
    const owner = {getVisualLayer: () => layer, travel: vi.fn(), setMouseOver: vi.fn()};
    const map = {leafletMap: {addLayer: vi.fn(), removeLayer: vi.fn()}};

    return new DungeonTransportVisual(map, owner);
}

const options = {color: '#ff0000', opacity: 0.4};

describe('DungeonTransportVisual.createConnectionLayers', () => {
    it('createConnectionLayers_givenATwoWayLink_drawsOnlyTheLine', () => {
        // Arrange
        const visual = buildVisual();

        // Act
        const layers = visual.createConnectionLayers([[1, 1], [2, 2]], options, false);

        // Assert
        expect(layers).toHaveLength(1);
        expect(layers[0]).toBeInstanceOf(L.Polyline);
        expect(layers[0].getLatLngs()).toEqual([L.latLng(1, 1), L.latLng(2, 2)]);
        expect(layers[0].options).toEqual(options);
    });

    it('createConnectionLayers_givenAOneWayLink_addsAnArrowheadHalfwayInTheLinesColor', () => {
        // Arrange
        const visual = buildVisual();

        // Act
        const layers = visual.createConnectionLayers([[1, 1], [2, 2]], options, true);

        // Assert
        expect(layers).toHaveLength(2);
        expect(layers[0]).toBeInstanceOf(L.Polyline);
        expect(layers[1].polyline).toBe(layers[0]);
        expect(layers[1].options.patterns).toEqual([{
            offset: '50%',
            repeat: 0,
            symbol: {type: 'arrowHead', options: {pixelSize: 12, pathOptions: {fillOpacity: 0.4, weight: 0, color: '#ff0000'}}},
        }]);
    });
});

describe('DungeonTransportVisual.createConnectionGroup', () => {
    it('createConnectionGroup_givenTwoRuns_groupsALinePerRun', () => {
        // Arrange
        const visual = buildVisual();

        // Act
        const group = visual.createConnectionGroup([[[1, 1], [2, 2]], [[3, 3], [4, 4]]], options, false);

        // Assert
        expect(group).toBeInstanceOf(L.FeatureGroup);
        expect(group.getLayers().map((layer) => layer.getLatLngs())).toEqual([
            [L.latLng(1, 1), L.latLng(2, 2)],
            [L.latLng(3, 3), L.latLng(4, 4)],
        ]);
    });
});

describe('DungeonTransportVisual.setPathLayer', () => {
    it('setPathLayer_givenAPath_addsItToTheMap', () => {
        // Arrange
        const visual = buildVisual();
        const path = L.featureGroup([]);

        // Act
        visual.setPathLayer(path);

        // Assert
        expect(visual.map.leafletMap.addLayer).toHaveBeenCalledWith(path);
        expect(visual.pathLayer).toBe(path);
    });

    it('setPathLayer_givenANewPath_replacesTheOldOne', () => {
        // Arrange
        const visual = buildVisual();
        const oldPath = L.featureGroup([]);
        visual.setPathLayer(oldPath);
        const newPath = L.featureGroup([]);

        // Act
        visual.setPathLayer(newPath);

        // Assert
        expect(visual.map.leafletMap.removeLayer).toHaveBeenCalledWith(oldPath);
        expect(visual.map.leafletMap.addLayer).toHaveBeenLastCalledWith(newPath);
        expect(visual.pathLayer).toBe(newPath);
    });

    it('setPathLayer_givenNull_onlyRemovesTheOldOne', () => {
        // Arrange
        const visual = buildVisual();
        const oldPath = L.featureGroup([]);
        visual.setPathLayer(oldPath);

        // Act
        visual.setPathLayer(null);

        // Assert
        expect(visual.map.leafletMap.removeLayer).toHaveBeenCalledWith(oldPath);
        expect(visual.map.leafletMap.addLayer).toHaveBeenCalledTimes(1);
        expect(visual.pathLayer).toBeNull();
    });
});

describe('DungeonTransportVisual.bindInteractions', () => {
    it('bindInteractions_givenAClick_travels', () => {
        // Arrange
        const visual = buildVisual();
        visual.bindInteractions();

        // Act
        visual.owner.getVisualLayer().handlers.click({});

        // Assert
        expect(visual.owner.travel).toHaveBeenCalledTimes(1);
        expect(visual.owner.setMouseOver).not.toHaveBeenCalled();
    });

    test.each([
        ['Mouseover', 'mouseover', true],
        ['Mouseout', 'mouseout', false],
    ])('bindInteractions_given%s_setsTheMouseOver', (label, event, expectedMouseOver) => {
        // Arrange
        const visual = buildVisual();
        visual.bindInteractions();

        // Act
        visual.owner.getVisualLayer().handlers[event]();

        // Assert
        expect(visual.owner.setMouseOver).toHaveBeenCalledWith(expectedMouseOver);
        expect(visual.owner.travel).not.toHaveBeenCalled();
    });
});
