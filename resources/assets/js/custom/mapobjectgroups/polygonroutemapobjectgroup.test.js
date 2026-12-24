import {POLYGON_PANE} from '../constants.ts';
import {PolygonRouteMapObjectGroup} from './polygonroutemapobjectgroup.ts';

function buildGroup(leafletMap) {
    const group = Object.create(PolygonRouteMapObjectGroup.prototype);
    group.manager = {map: {leafletMap}};

    return group;
}

describe('PolygonRouteMapObjectGroup', () => {
    it('createLayer_givenVertices_returnsAPolygonInThePolygonPane', () => {
        // Arrange
        const group = buildGroup(undefined);

        // Act
        const layer = group._createLayer({polyline: {vertices_json: '[{"lat":-1,"lng":2},{"lat":-3,"lng":4},{"lat":-5,"lng":6}]'}});

        // Assert
        expect(layer).toBeInstanceOf(L.Polygon);
        expect(layer.getLatLngs()[0]).toHaveLength(3);
        expect(layer.options.pane).toBe(POLYGON_PANE);
    });

    it('createLayerGroup_givenAMap_putsThePolygonsBelowTheOverlayPane', () => {
        // Arrange
        const leafletMap = L.map(document.createElement('div'));
        const group = buildGroup(leafletMap);

        // Act
        group._createLayerGroup();
        const pane = leafletMap.getPane(POLYGON_PANE);
        group._createLayerGroup();

        // Assert: Leaflet's own stylesheet puts the overlay pane at 400
        expect(Number(pane.style.zIndex)).toBeLessThan(400);
        expect(leafletMap.getPane(POLYGON_PANE)).toBe(pane);
    });

    it('createLayerGroup_givenNoMapYet_returnsALayerGroup', () => {
        // Arrange
        const group = buildGroup(undefined);

        // Act & Assert
        expect(() => group._createLayerGroup()).not.toThrow();
        expect(group._createLayerGroup()).toBeInstanceOf(L.LayerGroup);
    });
});
