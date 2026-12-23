import {DungeonMap} from '../dungeonmap.ts';
import {Signalable} from '../signalable.ts';
import {DrawControls} from './drawcontrols.ts';

global.$ = require('jquery');

describe('DrawControls.cleanup', () => {
    test('cleanup_givenControlsRebuiltForAnotherFloor_addsADrawnLayerToTheCurrentFloorOnly', () => {
        // Arrange
        const leafletMap = Object.assign(new L.Evented(), {removeControl: () => {
        }});
        const map = Object.assign(Object.create(DungeonMap.prototype), new Signalable(), {leafletMap: leafletMap});
        vi.spyOn(DrawControls.prototype, '_attachHotkeys').mockImplementation(() => {
        });
        const previousFloorLayers = new L.FeatureGroup();
        const currentFloorLayers = new L.FeatureGroup();
        new DrawControls(map, previousFloorLayers).cleanup();
        new DrawControls(map, currentFloorLayers);
        const layer = L.marker([0, 0]);

        // Act
        leafletMap.fire(L.Draw.Event.CREATED, {layer: layer});

        // Assert
        expect(currentFloorLayers.hasLayer(layer)).toBe(true);
        expect(previousFloorLayers.hasLayer(layer)).toBe(false);
    });
});
