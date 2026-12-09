// ---------------------------------------------------------------------------
// LiveSessionKillZoneVisual draws the lines from a live session pull to its overpulled enemies. Follows the
// global-script recipe from killzone.test.js: stub the base class, Leaflet is a recording stand-in.
// ---------------------------------------------------------------------------

global.KillZoneVisual = class KillZoneVisual {
    constructor(map, owner) {
        this.map = map;
        this.owner = owner;
        this.enemyConnectionsLayerGroup = null;
    }
};
global.L = {
    LayerGroup: class LayerGroup {
        constructor() {
            this.layers = [];
        }

        addLayer(layer) {
            this.layers.push(layer);
        }
    },
    polyline: (latLngs, options) => ({latLngs, options}),
};
global.$.extend = Object.assign;
global.c = {map: {killzone: {polygonOptions: {weight: 2, color: 'black'}}}};

const {LiveSessionKillZoneVisual} = require('./livesessionkillzonevisual');

/**
 * @returns {LiveSessionKillZoneVisual}
 */
function buildVisual() {
    const visual = new LiveSessionKillZoneVisual(null, {});
    visual.enemyConnectionsLayerGroup = {addLayer: vi.fn(), removeLayer: vi.fn(), setZIndex: vi.fn()};

    return visual;
}

describe('LiveSessionKillZoneVisual.drawOverpulledConnections', () => {
    it('drawOverpulledConnections_givenTwoEnemies_drawsALineFromTheCentreToEachInThePullsColor', () => {
        // Arrange
        const visual = buildVisual();

        // Act
        visual.drawOverpulledConnections({lat: 1, lng: 2}, [{lat: 3, lng: 4}, {lat: 5, lng: 6}], '#00ff00');

        // Assert
        expect(visual.overpulledEnemiesLayer.layers).toEqual([
            {latLngs: [[1, 2], {lat: 3, lng: 4}], options: {weight: 2, color: '#00ff00', fillColor: '#00ff00'}},
            {latLngs: [[1, 2], {lat: 5, lng: 6}], options: {weight: 2, color: '#00ff00', fillColor: '#00ff00'}},
        ]);
        expect(visual.enemyConnectionsLayerGroup.addLayer).toHaveBeenCalledWith(visual.overpulledEnemiesLayer);
        expect(visual.enemyConnectionsLayerGroup.setZIndex).toHaveBeenCalledWith(-1000);
        expect(c.map.killzone.polygonOptions).toEqual({weight: 2, color: 'black'});
    });
});

describe('LiveSessionKillZoneVisual.removeOverpulledConnections', () => {
    it('removeOverpulledConnections_givenDrawnLines_removesAndForgetsThem', () => {
        // Arrange
        const visual = buildVisual();
        visual.drawOverpulledConnections({lat: 1, lng: 2}, [{lat: 3, lng: 4}], '#00ff00');
        const layer = visual.overpulledEnemiesLayer;

        // Act
        visual.removeOverpulledConnections();

        // Assert
        expect(visual.enemyConnectionsLayerGroup.removeLayer).toHaveBeenCalledWith(layer);
        expect(visual.overpulledEnemiesLayer).toBeNull();
    });

    it('removeOverpulledConnections_givenNoLines_removesNothing', () => {
        // Arrange
        const visual = buildVisual();

        // Act
        visual.removeOverpulledConnections();

        // Assert
        expect(visual.enemyConnectionsLayerGroup.removeLayer).not.toHaveBeenCalled();
    });

    it('removeOverpulledConnections_givenTheOutlineIsGone_removesNothing', () => {
        // Arrange
        const visual = buildVisual();
        visual.overpulledEnemiesLayer = {};
        visual.enemyConnectionsLayerGroup = null;

        // Act + Assert
        expect(() => visual.removeOverpulledConnections()).not.toThrow();
    });
});
