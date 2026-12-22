// ---------------------------------------------------------------------------
// LiveSessionKillZoneVisual draws the lines from a live session pull to its overpulled enemies. Leaflet is a
// recording stand-in.
// ---------------------------------------------------------------------------

import {c} from '../constants.ts';
import {LiveSessionKillZoneVisual} from './livesessionkillzonevisual.js';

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
        const polygonOptions = {...c.map.killzone.polygonOptions};
        const lineOptions = {...polygonOptions, color: '#00ff00', fillColor: '#00ff00'};

        // Act
        visual.drawOverpulledConnections({lat: 1, lng: 2}, [{lat: 3, lng: 4}, {lat: 5, lng: 6}], '#00ff00');

        // Assert
        expect(visual.overpulledEnemiesLayer.layers).toEqual([
            {latLngs: [[1, 2], {lat: 3, lng: 4}], options: lineOptions},
            {latLngs: [[1, 2], {lat: 5, lng: 6}], options: lineOptions},
        ]);
        expect(visual.enemyConnectionsLayerGroup.addLayer).toHaveBeenCalledWith(visual.overpulledEnemiesLayer);
        expect(visual.enemyConnectionsLayerGroup.setZIndex).toHaveBeenCalledWith(-1000);
        expect(c.map.killzone.polygonOptions).not.toHaveProperty('color', '#00ff00');
        expect(c.map.killzone.polygonOptions).toEqual(polygonOptions);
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
