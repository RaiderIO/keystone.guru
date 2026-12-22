import {EnemyCanvasLayerGroup} from './enemypath.ts';

/**
 * A real marker whose Leaflet id (what L.LayerGroup#getLayerId() answers) is `id`.
 */
function makeMarker(id) {
    const marker = L.marker([0, 0]);
    marker._leaflet_id = id;

    return marker;
}

/**
 * A map that records which layers are on it.
 */
function makeMap() {
    const layers = new Set();

    return {
        layers,
        addLayer: (layer) => layers.add(layer),
        removeLayer: (layer) => layers.delete(layer),
        hasLayer: (layer) => layers.has(layer),
    };
}

/**
 * A group on a map holding one marker, drawn by its path.
 */
function makeGroupWithMarker() {
    const marker = makeMarker(1);
    const path = {name: 'path'};
    const map = makeMap();
    const group = new EnemyCanvasLayerGroup([], {resolvePath: () => path});
    group._map = map;
    group.addLayer(marker);

    return {group, marker, path, map};
}

describe('EnemyCanvasLayerGroup DOM promotion', () => {
    test('promote_givenMarkerDrawnByItsPath_putsTheMarkerOnTheMapInsteadOfThePath', () => {
        // Arrange
        const {group, marker, path, map} = makeGroupWithMarker();

        // Act
        const promoted = group.promote(marker);

        // Assert
        expect(promoted).toBe(true);
        expect(map.hasLayer(marker)).toBe(true);
        expect(map.hasLayer(path)).toBe(false);
        expect(group.isPromoted(marker)).toBe(true);
    });

    test('promote_givenMarkerNotInTheGroup_returnsFalse', () => {
        // Arrange
        const {group, map} = makeGroupWithMarker();
        const hiddenMarker = makeMarker(2);

        // Act
        const promoted = group.promote(hiddenMarker);

        // Assert
        expect(promoted).toBe(false);
        expect(map.hasLayer(hiddenMarker)).toBe(false);
    });

    test('demote_givenPromotedMarker_putsThePathBackOnTheMap', () => {
        // Arrange
        const {group, marker, path, map} = makeGroupWithMarker();
        group.promote(marker);

        // Act
        const demoted = group.demote(marker);

        // Assert
        expect(demoted).toBe(true);
        expect(map.hasLayer(marker)).toBe(false);
        expect(map.hasLayer(path)).toBe(true);
        expect(group.isPromoted(marker)).toBe(false);
    });

    test('removeLayer_givenPromotedMarker_removesTheMarkerAndForgetsThePromotion', () => {
        // Arrange
        const {group, marker, path, map} = makeGroupWithMarker();
        group.promote(marker);

        // Act
        group.removeLayer(marker);
        group.addLayer(marker);

        // Assert
        expect(map.hasLayer(marker)).toBe(false);
        expect(map.hasLayer(path)).toBe(true);
        expect(group.demote(marker)).toBe(false);
    });
});
