// ---------------------------------------------------------------------------
// DungeonTransportVisual draws a transport's line to its partner and its path, and hands its click and hover to the
// transport. Follows the global-script recipe from killzone.test.js: Leaflet is a recording stand-in, the owner and
// map are hand-rolled fakes.
// ---------------------------------------------------------------------------

global.L = {
    polyline: (latLngs, options) => ({type: 'polyline', latLngs, options}),
    polylineDecorator: (polyline, options) => ({type: 'decorator', polyline, options}),
    featureGroup: (layers) => ({
        type: 'featureGroup',
        layers,
        addTo(map) {
            map.addLayer(this);

            return this;
        },
    }),
    Symbol: {arrowHead: (options) => ({type: 'arrowHead', options})},
};
global.IconVisual = class IconVisual {
    constructor(map, owner) {
        this.map = map;
        this.owner = owner;
    }
};

const {DungeonTransportVisual} = require('./dungeontransportvisual');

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
        expect(layers).toEqual([{type: 'polyline', latLngs: [[1, 1], [2, 2]], options}]);
    });

    it('createConnectionLayers_givenAOneWayLink_addsAnArrowheadHalfwayInTheLinesColor', () => {
        // Arrange
        const visual = buildVisual();

        // Act
        const layers = visual.createConnectionLayers([[1, 1], [2, 2]], options, true);

        // Assert
        expect(layers).toHaveLength(2);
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
        expect(group.type).toBe('featureGroup');
        expect(group.layers.map((layer) => layer.latLngs)).toEqual([[[1, 1], [2, 2]], [[3, 3], [4, 4]]]);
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
