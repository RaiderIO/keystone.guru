import {MAP_OBJECT_GROUP_MOUNTABLE_AREA, MAP_OBJECT_GROUP_NAMES, MAP_OBJECT_GROUP_WALK_GRAPH} from './constants.ts';
import {DungeonMap} from './dungeonmap.ts';
import {MapContextLiveSession} from './mapcontext/mapcontextlivesession.ts';

const {fakeMapObjectGroupManager} = require('#test/fixtures/mapObjectGroupManager');

// The tests run DungeonMap's methods on a bare prototype instance (Object.create) so none of the heavy
// constructor (Leaflet map creation, event wiring) has to run.

global.EditKillZoneEnemySelection = {isEnemySelectable: vi.fn(() => true)};
global.getState = () => ({getMapContext: () => ({})});

/**
 * Builds a minimal object that satisfies `_whenMapSized`: the `_mapSizedRafId` field, a fake
 * leafletMap, and a controllable requestAnimationFrame queue.
 * @param {{mapSizeX?: Number, containerWidth?: Number}} options
 */
function createGate({mapSizeX = 0, containerWidth = 0} = {}) {
    const size = {x: mapSizeX, y: 100};
    const container = {clientWidth: containerWidth};

    const map = Object.create(DungeonMap.prototype);
    map._mapSizedRafId = null;
    map.leafletMap = {
        getSize: () => size,
        getContainer: () => container,
        invalidateSize: vi.fn(),
    };

    const rafCallbacks = [];
    window.requestAnimationFrame = vi.fn((callback) => {
        rafCallbacks.push(callback);

        return rafCallbacks.length;
    });
    window.cancelAnimationFrame = vi.fn();

    return {map, size, container, rafCallbacks};
}

describe('DungeonMap._whenMapSized', () => {
    it('whenMapSized_givenSizedMap_runsCallbackSynchronously', () => {
        const {map} = createGate({mapSizeX: 500});
        const callback = vi.fn();

        map._whenMapSized(callback);

        expect(callback).toHaveBeenCalledTimes(1);
        expect(window.requestAnimationFrame).not.toHaveBeenCalled();
        expect(map.leafletMap.invalidateSize).not.toHaveBeenCalled();
    });

    it('whenMapSized_givenZeroSizeUntilLaidOut_invalidatesSizeThenRunsCallback', () => {
        const {map, container, rafCallbacks} = createGate({mapSizeX: 0, containerWidth: 0});
        const callback = vi.fn();

        map._whenMapSized(callback);

        // Still zero width: the first frame reschedules instead of running the callback.
        rafCallbacks.shift()();
        expect(callback).not.toHaveBeenCalled();
        expect(map.leafletMap.invalidateSize).not.toHaveBeenCalled();
        expect(rafCallbacks).toHaveLength(1);

        // The container is laid out; the next frame invalidates the size and runs the callback.
        container.clientWidth = 500;
        rafCallbacks.shift()();

        expect(map.leafletMap.invalidateSize).toHaveBeenCalledTimes(1);
        expect(callback).toHaveBeenCalledTimes(1);
    });

    it('whenMapSized_givenPendingGate_cancelsPreviousFrame', () => {
        const {map} = createGate({mapSizeX: 0, containerWidth: 0});

        map._whenMapSized(vi.fn());
        map._whenMapSized(vi.fn());

        expect(window.cancelAnimationFrame).toHaveBeenCalledTimes(1);
        expect(window.cancelAnimationFrame).toHaveBeenCalledWith(1);
        expect(map._mapSizedRafId).toBe(2);
    });

    it('whenMapSized_givenPendingGateAndSizedMap_cancelsPreviousFrameAndRunsCallback', () => {
        const {map, size} = createGate({mapSizeX: 0, containerWidth: 0});
        const staleCallback = vi.fn();
        const callback = vi.fn();
        map._whenMapSized(staleCallback);
        size.x = 500;

        map._whenMapSized(callback);

        expect(window.cancelAnimationFrame).toHaveBeenCalledWith(1);
        expect(map._mapSizedRafId).toBeNull();
        expect(callback).toHaveBeenCalledTimes(1);
        expect(staleCallback).not.toHaveBeenCalled();
    });
});

describe('DungeonMap.refreshLeafletMap', () => {
    // The tile URL template's extension is a literal in source, not derived from tilesBaseUrl,
    // so nothing else catches an accidental extension change here.
    it('requests tiles with a .webp extension', () => {
        const originalGetState = global.getState;

        try {
            global.L.point = (x, y) => ({x, y});
            global.L.LatLngBounds = class {
            };

            let requestedUrl = null;
            global.MapTileLayer = class {
                constructor(url) {
                    requestedUrl = url;
                }

                addTo() {
                }
            };

            global.getState = () => ({
                getCurrentFloor: () => ({index: 1, zoom_max: 5}),
                getMapContext: () => ({
                    getDungeon: () => ({expansion: {key: 'tww'}, key: 'ara-kara'}),
                }),
            });

            const map = Object.create(DungeonMap.prototype);
            map.mapTileLayer = null;
            map.options = {tilesBaseUrl: 'https://assets.keystone.guru/tiles_webp', defaultZoom: 2, defaultZoomMax: 5};
            map.signal = vi.fn();
            map.setMapState = vi.fn();
            map.leafletMap = {
                removeLayer: vi.fn(),
                setView: vi.fn(),
                unproject: vi.fn(() => ({})),
                setMaxZoom: vi.fn(),
            };

            // The tile layer is built early in the method, before the (unstubbed) drawn-layers/
            // controls/tooltips wiring further down; that downstream code throwing is expected
            // and irrelevant here.
            try {
                map.refreshLeafletMap();
            } catch {
                // Ignored - see comment above.
            }

            expect(requestedUrl).toBe('https://assets.keystone.guru/tiles_webp/tww/ara-kara/1/{z}/{x}_{y}.webp');
        } finally {
            global.getState = originalGetState;
        }
    });
});

describe('DungeonMap._enemyClicked', () => {
    // Regression test (#4431): clicking an enemy on a page with no killzone map object group
    // (Explore mode, the heatmap, some admin tools - anywhere `hiddenMapObjectGroups` hides
    // 'killzone', so there is no such thing as a pull) used to still try to build a
    // KillZone/EditKillZoneEnemySelection pair and crashed. None of those pages can have pulls,
    // so the click should just do nothing.
    it('does nothing when the current page has no killzone map object group', () => {
        const map = Object.create(DungeonMap.prototype);
        map.mapObjectGroupManager = fakeMapObjectGroupManager(() => null);
        map.getMapState = () => null;
        EditKillZoneEnemySelection.isEnemySelectable.mockClear();

        expect(() => map._enemyClicked({context: {}, data: {}})).not.toThrow();
        expect(EditKillZoneEnemySelection.isEnemySelectable).not.toHaveBeenCalled();
    });

    it('asks whether the enemy is selectable when the page has a killzone map object group', () => {
        const map = Object.create(DungeonMap.prototype);
        map.mapObjectGroupManager = fakeMapObjectGroupManager((name) => (name === 'killzone' ? {} : null));
        map.getMapState = () => null;
        EditKillZoneEnemySelection.isEnemySelectable.mockClear();
        EditKillZoneEnemySelection.isEnemySelectable.mockReturnValueOnce(false);
        const enemy = {id: 5};

        map._enemyClicked({context: enemy, data: {}});

        expect(EditKillZoneEnemySelection.isEnemySelectable).toHaveBeenCalledWith(enemy);
    });

    it('asks for a new pull behind the open pull when an enemy is shift-clicked', () => {
        const originalSelection = global.EditKillZoneEnemySelection;
        try {
            global.EditKillZoneEnemySelection = class {
                static isEnemySelectable = () => true;

                constructor(map, killZone) {
                    this.killZone = killZone;
                }

                getMapObject() {
                    return this.killZone;
                }
            };
            const openPull = {id: 2, index: 2};
            const createNewPull = vi.fn(() => null);
            const map = Object.create(DungeonMap.prototype);
            map.options = {edit: true};
            map.mapObjectGroupManager = fakeMapObjectGroupManager((name) => (name === 'killzone' ? {createNewPull} : null));
            map.mapState = new EditKillZoneEnemySelection(map, openPull);
            const enemy = {id: 5, getKillZone: () => null, getPackBuddies: () => []};

            map._enemyClicked({context: enemy, data: {clickEvent: {originalEvent: {shiftKey: true, ctrlKey: false}}}});

            expect(createNewPull).toHaveBeenCalledWith([5], openPull);
        } finally {
            global.EditKillZoneEnemySelection = originalSelection;
        }
    });

    it('leaves the enemy to the live session state in a live session, even with a killzone map object group', () => {
        const originalGetState = global.getState;
        try {
            global.getState = () => ({getMapContext: () => Object.create(MapContextLiveSession.prototype)});
            const map = Object.create(DungeonMap.prototype);
            map.mapObjectGroupManager = fakeMapObjectGroupManager((name) => (name === 'killzone' ? {} : null));
            map.getMapState = () => null;
            map.liveSessionStateManager = {toggleKeptEnemy: vi.fn()};
            EditKillZoneEnemySelection.isEnemySelectable.mockClear();

            map._enemyClicked({context: {id: 5}, data: {}});

            expect(map.liveSessionStateManager.toggleKeptEnemy).toHaveBeenCalledExactlyOnceWith({id: 5});
            expect(EditKillZoneEnemySelection.isEnemySelectable).not.toHaveBeenCalled();
        } finally {
            global.getState = originalGetState;
        }
    });
});

describe('DungeonMap._getMapObjectGroupNames', () => {
    let originalLodash;

    beforeEach(() => {
        originalLodash = global._;
        global._ = require('lodash');
    });

    afterEach(() => {
        global._ = originalLodash;
    });

    function buildMap(options) {
        const map = Object.create(DungeonMap.prototype);
        map.options = options;

        return map;
    }

    it('getMapObjectGroupNames_givenWalkGraphLayerOffered_includesTheWalkGraph', () => {
        // Arrange
        const map = buildMap({hiddenMapObjectGroups: [MAP_OBJECT_GROUP_MOUNTABLE_AREA], walkGraphLayerStyle: 'area'});

        // Act
        const names = map._getMapObjectGroupNames();

        // Assert
        expect(names).toEqual(MAP_OBJECT_GROUP_NAMES.filter((name) => name !== MAP_OBJECT_GROUP_MOUNTABLE_AREA));
        expect(names).toContain(MAP_OBJECT_GROUP_WALK_GRAPH);
    });

    it('getMapObjectGroupNames_givenWalkGraphLayerNotOffered_leavesTheWalkGraphOut', () => {
        // Arrange
        const map = buildMap({hiddenMapObjectGroups: [MAP_OBJECT_GROUP_MOUNTABLE_AREA], walkGraphLayerStyle: null});

        // Act
        const names = map._getMapObjectGroupNames();

        // Assert
        expect(names).toEqual(MAP_OBJECT_GROUP_NAMES.filter(
            (name) => name !== MAP_OBJECT_GROUP_MOUNTABLE_AREA && name !== MAP_OBJECT_GROUP_WALK_GRAPH,
        ));
    });
});
