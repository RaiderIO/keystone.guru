import {DungeonMap} from '../dungeonmap.js';
import {EnemyPatrol} from '../models/enemypatrol.ts';
import {AdminEnemyPatrol} from './adminenemypatrol.ts';

// AdminEnemyPatrol is built through its real EnemyPatrol constructor chain on a bare DungeonMap and a fake state. Its
// connection lines are recorded rather than drawn.

const {fakeMapObjectGroupManager} = require('#test/fixtures/mapObjectGroupManager');

const fakeState = {
    register: vi.fn(),
    unregister: vi.fn(),
    getMapContext: () => ({getMappingVersion: () => ({id: 1})}),
    getCurrentFloor: () => ({id: 1, facade: false}),
    hasPatreonBenefit: () => false,
    getDungeonMap: () => null,
};

let originalGetState;

beforeEach(() => {
    originalGetState = global.getState;
    global.getState = () => fakeState;
    fakeState.register.mockClear();
    fakeState.unregister.mockClear();
});

afterEach(() => {
    global.getState = originalGetState;
});

/**
 * A fake DungeonMap exposing only what AdminEnemyPatrol touches.
 *
 * @param {Object} groups Map object groups by name; any other name resolves to a group with an empty layer group.
 */
function makeFakeMap(groups = {}) {
    const fallbackGroup = {layerGroup: {}, objects: {}, register: vi.fn(), unregister: vi.fn()};
    const map = Object.assign(Object.create(DungeonMap.prototype), {
        options: {factions: [], teemingOptions: []},
        register: vi.fn(),
        unregister: vi.fn(),
        mapObjectGroupManager: fakeMapObjectGroupManager((name) => groups[name] ?? fallbackGroup),
    });
    fakeState.getDungeonMap = () => map;

    return map;
}

/**
 * @param {Object} map
 * @returns {AdminEnemyPatrol} A patrol whose line runs from (-10, 10) to (-10, 30), so it centres on (-10, 20).
 */
function makePatrol(map = makeFakeMap()) {
    return new AdminEnemyPatrol(map, L.polyline([[-10, 10], [-10, 30]]));
}

/**
 * @param {Object} map
 * @returns {String[]} The names of the map signals registered on the map, one per registration.
 */
function mapStateChangedRegistrationsOn(map) {
    return map.register.mock.calls.map((call) => call[0]).filter((name) => name === DungeonMap.SIGNALS.MAP_MAPSTATECHANGED);
}

let nextEnemyId = 1;

/**
 * @param {Object} latLng
 * @param {boolean} visible
 * @returns {Object} An enemy as far as AdminEnemyPatrol's connection lines are concerned.
 */
function makeFakeEnemy(latLng, visible = true) {
    return {
        id: nextEnemyId++,
        shouldBeVisible: () => visible,
        layer: {getLatLng: () => latLng},
        register: vi.fn(),
        unregister: vi.fn(),
        setEnemyPatrol: vi.fn(),
        save: vi.fn(),
    };
}

/**
 * @param {Object} map
 * @returns {AdminEnemyPatrol} A patrol whose connection lines are recorded rather than drawn.
 */
function makePatrolWithRecordedConnections(map = makeFakeMap()) {
    const patrol = makePatrol(map);
    patrol.shouldBeVisible = () => true;
    patrol.enemyConnections = {remove: vi.fn(), draw: vi.fn()};

    return patrol;
}

describe('AdminEnemyPatrol constructor', () => {
    it('does not register a map-wide map:mapstatechanged listener', () => {
        // Regression test for #4393: this listener used to fire a full redraw of connection
        // lines for EVERY admin enemy patrol on the floor on any unrelated map state change
        // (e.g. saving a single other patrol), causing a multi-second freeze on floors with
        // many patrols (e.g. Black Temple).
        // Arrange
        const plainPatrolMap = makeFakeMap();
        new EnemyPatrol(plainPatrolMap, L.polyline([[-10, 10], [-10, 30]]));
        const map = makeFakeMap();

        // Act
        const patrol = makePatrol(map);

        // Assert
        expect(mapStateChangedRegistrationsOn(plainPatrolMap)).toHaveLength(1);
        expect(mapStateChangedRegistrationsOn(map)).toEqual(mapStateChangedRegistrationsOn(plainPatrolMap));
        expect(fakeState.register).toHaveBeenCalledWith('floorid:changed', patrol, expect.any(Function));
    });

    it('redraws its connections when the floor changes', () => {
        // Arrange
        const patrol = makePatrolWithRecordedConnections();
        const onFloorChanged = fakeState.register.mock.calls.find((call) => call[0] === 'floorid:changed' && call[1] === patrol)[2];

        // Act
        onFloorChanged();

        // Assert
        expect(patrol.enemyConnections.remove).toHaveBeenCalledOnce();
        expect(patrol.enemyConnections.draw).toHaveBeenCalledOnce();
    });
});

describe('AdminEnemyPatrol.redrawConnectionsToEnemies', () => {
    it('draws lines from the patrol to its visible enemies on the patrol group\'s layer group', () => {
        // Arrange
        const patrolLayerGroup = {name: 'patrol layer group'};
        const patrol = makePatrolWithRecordedConnections(makeFakeMap({enemypatrol: {layerGroup: patrolLayerGroup}}));
        patrol.enemies = [makeFakeEnemy({lat: -1, lng: 1}), makeFakeEnemy({lat: -2, lng: 2}, false), makeFakeEnemy({lat: -3, lng: 3})];

        // Act
        patrol.redrawConnectionsToEnemies();

        // Assert
        expect(patrol.enemyConnections.remove).toHaveBeenCalledOnce();
        expect(patrol.enemyConnections.draw).toHaveBeenCalledWith(
            patrolLayerGroup,
            {lat: -10, lng: 20},
            [{lat: -1, lng: 1}, {lat: -3, lng: 3}]
        );
    });

    it('only removes the existing lines when the patrol is not visible', () => {
        // Arrange
        const patrol = makePatrolWithRecordedConnections();
        patrol.shouldBeVisible = () => false;
        patrol.enemies = [makeFakeEnemy({lat: -1, lng: 1})];

        // Act
        patrol.redrawConnectionsToEnemies();

        // Assert
        expect(patrol.enemyConnections.remove).toHaveBeenCalledOnce();
        expect(patrol.enemyConnections.draw).not.toHaveBeenCalled();
    });
});

describe('AdminEnemyPatrol.addEnemy / removeEnemy', () => {
    it('redraws its connections whenever an added enemy changes', () => {
        // Arrange
        const patrol = makePatrolWithRecordedConnections();
        const enemy = makeFakeEnemy({lat: -1, lng: 1});

        // Act
        patrol.addEnemy(enemy);

        // Assert
        expect(patrol.enemies).toEqual([enemy]);
        expect(enemy.register).toHaveBeenCalledWith('object:changed', patrol, expect.any(Function));
        enemy.register.mock.calls[0][2]();
        expect(patrol.enemyConnections.draw).toHaveBeenCalledWith(expect.anything(), expect.anything(), [{lat: -1, lng: 1}]);
    });

    it('stops listening to a removed enemy', () => {
        // Arrange
        const patrol = makePatrolWithRecordedConnections();
        const enemy = makeFakeEnemy({lat: -1, lng: 1});
        patrol.addEnemy(enemy);

        // Act
        patrol.removeEnemy(enemy);

        // Assert
        expect(patrol.enemies).toEqual([]);
        expect(enemy.unregister).toHaveBeenCalledWith('object:changed', patrol);
    });
});

describe('AdminEnemyPatrol.localDelete', () => {
    it('detaches and saves only the enemies on this patrol, then removes its lines', () => {
        // Arrange
        const ownEnemy = Object.assign(makeFakeEnemy({lat: -1, lng: 1}), {enemy_patrol_id: 7});
        const otherEnemy = Object.assign(makeFakeEnemy({lat: -2, lng: 2}), {enemy_patrol_id: 8});
        const patrol = makePatrolWithRecordedConnections(makeFakeMap({enemy: {objects: {1: ownEnemy, 2: otherEnemy}, register: vi.fn(), unregister: vi.fn()}}));
        patrol.id = 7;

        // Act
        patrol.localDelete();

        // Assert
        expect(ownEnemy.setEnemyPatrol).toHaveBeenCalledWith(null);
        expect(ownEnemy.save).toHaveBeenCalledOnce();
        expect(otherEnemy.setEnemyPatrol).not.toHaveBeenCalled();
        expect(otherEnemy.save).not.toHaveBeenCalled();
        expect(patrol.enemyConnections.remove).toHaveBeenCalledOnce();
    });
});

describe('AdminEnemyPatrol.onSaveSuccess', () => {
    it('redraws only this patrol\'s own connections', () => {
        // Arrange
        const patrol = makePatrol();
        vi.spyOn(EnemyPatrol.prototype, 'onSaveSuccess').mockImplementation(() => {});
        patrol.redrawConnectionsToEnemies = vi.fn();

        // Act
        patrol.onSaveSuccess({id: 5}, false);

        // Assert
        expect(EnemyPatrol.prototype.onSaveSuccess).toHaveBeenCalledOnce();
        expect(patrol.redrawConnectionsToEnemies).toHaveBeenCalledOnce();
    });
});

describe('AdminEnemyPatrol.cleanup', () => {
    it('does not unregister a map:mapstatechanged listener', () => {
        // Arrange
        const plainPatrolMap = makeFakeMap();
        new EnemyPatrol(plainPatrolMap, L.polyline([[-10, 10], [-10, 30]])).cleanup();
        const map = makeFakeMap();
        const patrol = makePatrol(map);

        // Act
        patrol.cleanup();

        // Assert
        const unregistered = (unregisterMock) => unregisterMock.mock.calls.filter((call) => call[0] === DungeonMap.SIGNALS.MAP_MAPSTATECHANGED);
        expect(unregistered(plainPatrolMap.unregister)).toHaveLength(1);
        expect(unregistered(map.unregister)).toHaveLength(1);
        expect(fakeState.unregister).toHaveBeenCalledWith('floorid:changed', patrol);
    });
});
