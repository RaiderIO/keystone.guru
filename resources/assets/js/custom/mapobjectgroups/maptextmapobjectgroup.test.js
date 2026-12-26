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

    it('createLayerGroup_givenAMap_putsTheTextsBetweenTheLinesAndTheEnemies', () => {
        // Arrange
        const leafletMap = L.map(document.createElement('div'));
        const group = buildGroup(leafletMap);

        // Act
        group._createLayerGroup();
        const pane = leafletMap.getPane(MAP_TEXT_PANE);
        group._createLayerGroup();

        // Assert: Leaflet's own stylesheet puts the lines at 400, the enemy canvas is at 590
        expect(Number(pane.style.zIndex)).toBeGreaterThan(400);
        expect(Number(pane.style.zIndex)).toBeLessThan(590);
        expect(leafletMap.getPane(MAP_TEXT_PANE)).toBe(pane);
    });

    it('getRawObjects_givenAMapContext_returnsItsTexts', () => {
        // Arrange
        const originalGetState = globalThis.getState;
        const mapTexts = [{id: 1}];
        globalThis.getState = () => ({getMapContext: () => ({getMapTexts: () => mapTexts})});

        try {
            // Act, Assert
            expect(buildGroup(undefined)._getRawObjects()).toBe(mapTexts);
        } finally {
            globalThis.getState = originalGetState;
        }
    });

    it('createLayerGroup_givenNoMapYet_returnsALayerGroup', () => {
        expect(buildGroup(undefined)._createLayerGroup()).toBeInstanceOf(L.LayerGroup);
    });
});
