import {MAP_TEXT_PANE} from '../constants.ts';
import {MapTextMapObjectGroup} from './maptextmapobjectgroup.ts';

function buildGroup(leafletMap, edit = false) {
    const group = Object.create(MapTextMapObjectGroup.prototype);
    group.manager = {map: {leafletMap, options: {edit}}};

    return group;
}

describe('MapTextMapObjectGroup', () => {
    it.each([[true], [false]])('createLayer_givenEditor%s_isOnlyInteractiveInTheEditor', (edit) => {
        // Act
        const layer = buildGroup(undefined, edit)._createLayer({lat: -1, lng: 2});

        // Assert
        expect(layer.getLatLng()).toMatchObject({lat: -1, lng: 2});
        expect(layer.options.pane).toBe(MAP_TEXT_PANE);
        expect(layer.options.interactive).toBe(edit);
    });

    it('createLayerGroup_givenAMap_putsTheTextsBetweenTheEnemyCanvasAndTheMarkers', () => {
        // Arrange
        const leafletMap = L.map(document.createElement('div'));
        const group = buildGroup(leafletMap);

        // Act
        group._createLayerGroup();
        const pane = leafletMap.getPane(MAP_TEXT_PANE);
        group._createLayerGroup();

        // Assert: Leaflet's own stylesheet puts the marker pane at 600
        expect(Number(pane.style.zIndex)).toBeGreaterThan(590);
        expect(Number(pane.style.zIndex)).toBeLessThan(600);
        expect(leafletMap.getPane(MAP_TEXT_PANE)).toBe(pane);
    });

    it('createLayerGroup_givenNoMapYet_returnsALayerGroup', () => {
        expect(buildGroup(undefined)._createLayerGroup()).toBeInstanceOf(L.LayerGroup);
    });
});
