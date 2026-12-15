// ---------------------------------------------------------------------------
// KillZoneGeometry computes a pull's outline from plain inputs. Follows the global-script recipe from
// killzone.test.js: install the globals the class touches, then require it. The map is a fake whose
// map object groups resolve fake enemies and floor switch markers.
// ---------------------------------------------------------------------------
import {getCenteroid} from '../util.js';

global.MAP_OBJECT_GROUP_ENEMY = 'enemy';
global.MAP_OBJECT_GROUP_DUNGEON_FLOOR_SWITCH_MARKER = 'dungeonfloorswitchmarker';
global.DungeonFloorSwitchMarker = class DungeonFloorSwitchMarker {
};
// getCenteroid() builds its result through L.latLng()
global.L = {latLng: (lat, lng) => ({lat: lat, lng: lng})};
global.getCenteroid = getCenteroid;

const {KillZoneGeometry} = require('./killzonegeometry');
const {fakeMapObjectGroupManager} = require('#test/fixtures/mapObjectGroupManager');

const CURRENT_FLOOR_ID = 1;
const OTHER_FLOOR_ID = 2;

/**
 * A lat/lng that measures its distance to another the way L.LatLng.distanceTo() accepts it: as a
 * lat/lng or as a [lat, lng] pair.
 *
 * @param {Number} lat
 * @param {Number} lng
 * @returns {Object}
 */
function makeLatLng(lat, lng) {
    return {
        lat: lat,
        lng: lng,
        distanceTo(other) {
            let otherLat = Array.isArray(other) ? other[0] : other.lat;
            let otherLng = Array.isArray(other) ? other[1] : other.lng;
            return Math.hypot(lat - otherLat, lng - otherLng);
        },
    };
}

/**
 * @param {Number} id
 * @param {Number} floorId
 * @param {Number} lat
 * @param {Number} lng
 * @returns {Object}
 */
function makeEnemy(id, floorId, lat, lng) {
    return {id: id, floor_id: floorId, layer: {getLatLng: () => makeLatLng(lat, lng)}};
}

/**
 * @param {Number} floorId
 * @param {Number} targetFloorId
 * @param {Number} lat
 * @param {Number} lng
 * @returns {DungeonFloorSwitchMarker}
 */
function makeFloorSwitchMarker(floorId, targetFloorId, lat, lng) {
    return Object.assign(new DungeonFloorSwitchMarker(), {
        floor_id: floorId,
        target_floor_id: targetFloorId,
        layer: {getLatLng: () => makeLatLng(lat, lng)},
    });
}

/**
 * @param {Object[]} enemies
 * @param {Object[]} floorSwitchMarkers
 * @returns {Object}
 */
function makeFakeMap(enemies, floorSwitchMarkers = []) {
    const enemyGroup = {
        findMapObjectById: (id) => enemies.find((enemy) => enemy.id === id) ?? null,
    };
    const floorSwitchMarkerGroup = {objects: floorSwitchMarkers};

    return {
        mapObjectGroupManager: fakeMapObjectGroupManager((name) => ({
            [MAP_OBJECT_GROUP_ENEMY]: enemyGroup,
            [MAP_OBJECT_GROUP_DUNGEON_FLOOR_SWITCH_MARKER]: floorSwitchMarkerGroup,
        })[name]),
    };
}

describe('KillZoneGeometry.getPoints', () => {
    beforeEach(() => {
        vi.spyOn(console, 'info').mockImplementation(() => {});
    });

    it('getPoints_givenEnemiesOnTheCurrentFloor_returnsTheirLocationsLabelledInTheCenter', () => {
        // Arrange
        const map = makeFakeMap([
            makeEnemy(1, CURRENT_FLOOR_ID, -10, 10),
            makeEnemy(2, CURRENT_FLOOR_ID, -20, 20),
        ]);

        // Act
        const result = KillZoneGeometry.getPoints(map, [1, 2], CURRENT_FLOOR_ID);

        // Assert
        expect(result).toEqual({latLngs: [[-10, 10], [-20, 20]], labelDirection: 'center'});
    });

    it('getPoints_givenEnemiesOnAnotherFloorWithFloorSwitchMarkers_addsTheClosestMarkerOnTheCurrentFloor', () => {
        // Arrange
        const map = makeFakeMap([
            makeEnemy(1, CURRENT_FLOOR_ID, -10, 10),
            makeEnemy(2, CURRENT_FLOOR_ID, -20, 20),
            makeEnemy(3, OTHER_FLOOR_ID, -100, 100),
        ], [
            makeFloorSwitchMarker(CURRENT_FLOOR_ID, OTHER_FLOOR_ID, -90, 90),
            makeFloorSwitchMarker(CURRENT_FLOOR_ID, OTHER_FLOOR_ID, -16, 16),
            // Closest of all, but not on the current floor
            makeFloorSwitchMarker(OTHER_FLOOR_ID, OTHER_FLOOR_ID, -15, 15),
        ]);

        // Act
        const result = KillZoneGeometry.getPoints(map, [1, 2, 3], CURRENT_FLOOR_ID);

        // Assert
        expect(result.latLngs).toEqual([[-10, 10], [-20, 20], [-16, 16]]);
        expect(result.labelDirection).toBe('center');
    });

    it('getPoints_givenEnemiesOnAnotherFloorWithoutFloorSwitchMarker_returnsOnlyTheCurrentFloorsEnemies', () => {
        // Arrange
        const map = makeFakeMap([
            makeEnemy(1, CURRENT_FLOOR_ID, -10, 10),
            makeEnemy(2, CURRENT_FLOOR_ID, -20, 20),
            makeEnemy(3, OTHER_FLOOR_ID, -100, 100),
        ], [
            // Leads to a floor the pull has no enemies on
            makeFloorSwitchMarker(CURRENT_FLOOR_ID, 3, -16, 16),
        ]);

        // Act
        const result = KillZoneGeometry.getPoints(map, [1, 2, 3], CURRENT_FLOOR_ID);

        // Assert
        expect(result.latLngs).toEqual([[-10, 10], [-20, 20]]);
    });

    it('getPoints_givenOnlyEnemiesOnAnotherFloor_returnsNoPoints', () => {
        // Arrange
        const map = makeFakeMap([
            makeEnemy(3, OTHER_FLOOR_ID, -100, 100),
        ], [
            makeFloorSwitchMarker(CURRENT_FLOOR_ID, OTHER_FLOOR_ID, -16, 16),
        ]);

        // Act
        const result = KillZoneGeometry.getPoints(map, [3], CURRENT_FLOOR_ID);

        // Assert
        expect(result).toEqual({latLngs: [], labelDirection: 'center'});
    });

    it('getPoints_givenASingleEnemy_addsADummyPointAndLabelsToTheRight', () => {
        // Arrange
        const map = makeFakeMap([makeEnemy(1, CURRENT_FLOOR_ID, -10, 10)]);

        // Act
        const result = KillZoneGeometry.getPoints(map, [1], CURRENT_FLOOR_ID);

        // Assert
        expect(result.latLngs).toEqual([[-10, 10], [-9.9, 10.1]]);
        expect(result.labelDirection).toBe('right');
    });

    it('getPoints_givenKillAreaOnTheCurrentFloor_putsItFirst', () => {
        // Arrange
        const map = makeFakeMap([
            makeEnemy(1, CURRENT_FLOOR_ID, -10, 10),
            makeEnemy(2, CURRENT_FLOOR_ID, -20, 20),
        ]);
        const killArea = {floorId: CURRENT_FLOOR_ID, lat: -30, lng: 30};

        // Act
        const result = KillZoneGeometry.getPoints(map, [1, 2], CURRENT_FLOOR_ID, killArea);

        // Assert
        expect(result.latLngs).toEqual([[-30, 30], [-10, 10], [-20, 20]]);
    });

    it('getPoints_givenKillAreaOnAnotherFloor_addsTheFloorSwitchMarkerTowardsIt', () => {
        // Arrange
        const map = makeFakeMap([
            makeEnemy(1, CURRENT_FLOOR_ID, -10, 10),
            makeEnemy(2, CURRENT_FLOOR_ID, -20, 20),
        ], [
            makeFloorSwitchMarker(CURRENT_FLOOR_ID, OTHER_FLOOR_ID, -16, 16),
        ]);
        const killArea = {floorId: OTHER_FLOOR_ID, lat: -30, lng: 30};

        // Act
        const result = KillZoneGeometry.getPoints(map, [1, 2], CURRENT_FLOOR_ID, killArea);

        // Assert
        expect(result.latLngs).toEqual([[-10, 10], [-20, 20], [-16, 16]]);
    });

    it('getPoints_givenUnknownEnemy_skipsIt', () => {
        // Arrange
        const map = makeFakeMap([
            makeEnemy(1, CURRENT_FLOOR_ID, -10, 10),
            makeEnemy(2, CURRENT_FLOOR_ID, -20, 20),
        ]);
        const consoleWarn = vi.spyOn(console, 'warn').mockImplementation(() => {});

        // Act
        const result = KillZoneGeometry.getPoints(map, [1, 99, 2], CURRENT_FLOOR_ID);

        // Assert
        expect(result.latLngs).toEqual([[-10, 10], [-20, 20]]);
        expect(consoleWarn).toHaveBeenCalledOnce();
    });
});

describe('KillZoneGeometry.getOutline', () => {
    let originalHull;
    let originalCreateOffsetPolygon;
    let originalC;

    beforeEach(() => {
        originalHull = globalThis.hull;
        originalCreateOffsetPolygon = globalThis.createOffsetPolygon;
        originalC = globalThis.c;

        globalThis.hull = vi.fn((points) => points);
        globalThis.createOffsetPolygon = vi.fn((vertices, margin) => vertices.map(vertex => [vertex.lat - margin, vertex.lng + margin]));
        globalThis.c = {map: {killzone: {arcSegments: vi.fn(() => 7)}}};
    });

    afterEach(() => {
        globalThis.hull = originalHull;
        globalThis.createOffsetPolygon = originalCreateOffsetPolygon;
        globalThis.c = originalC;
    });

    it('getOutline_givenPoints_returnsTheirHullPushedOutByTheMargin', () => {
        // Arrange
        const latLngs = [[-10, 10], [-20, 20], [-10, 30]];

        // Act
        const result = KillZoneGeometry.getOutline(latLngs, 3);

        // Assert
        expect(globalThis.hull).toHaveBeenCalledWith(latLngs, 100);
        expect(globalThis.c.map.killzone.arcSegments).toHaveBeenCalledWith(3);
        expect(globalThis.createOffsetPolygon).toHaveBeenCalledWith(
            [{lat: -10, lng: 10}, {lat: -20, lng: 20}, {lat: -10, lng: 30}],
            3,
            7
        );
        expect(result).toEqual([[-13, 13], [-23, 23], [-13, 33]]);
    });

    it('getOutline_givenASinglePoint_returnsNull', () => {
        // Arrange
        const latLngs = [[-10, 10]];

        // Act
        const result = KillZoneGeometry.getOutline(latLngs, 3);

        // Assert
        expect(result).toBeNull();
        expect(globalThis.hull).not.toHaveBeenCalled();
    });

    it('getOutline_givenHullOfOnePoint_returnsNull', () => {
        // Arrange
        globalThis.hull = vi.fn(() => [[-10, 10]]);

        // Act
        const result = KillZoneGeometry.getOutline([[-10, 10], [-10, 10]], 3);

        // Assert
        expect(result).toBeNull();
        expect(globalThis.createOffsetPolygon).not.toHaveBeenCalled();
    });

    it('getOutline_givenOffsetFails_returnsTheHullItself', () => {
        // Arrange
        const latLngs = [[-10, 10], [-20, 20], [-10, 30]];
        globalThis.createOffsetPolygon = vi.fn(() => {
            throw new Error('vertices overlap');
        });
        vi.spyOn(console, 'warn').mockImplementation(() => {});

        // Act
        const result = KillZoneGeometry.getOutline(latLngs, 3);

        // Assert
        expect(result).toEqual(latLngs);
    });
});
