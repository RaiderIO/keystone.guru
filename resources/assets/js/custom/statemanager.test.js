const {signalsOf} = require('../test/signals');
// ---------------------------------------------------------------------------
// Coverage for StateManager (#3674, target C): state transitions and subscriber
// notification - the global state every map page reads, where a regression is
// felt everywhere at once.
//
// Follows the global-script recipe documented at the top of killzone.test.js, with
// one deliberate difference: Signalable is NOT stubbed here. Subscriber notification
// IS the subject of this file, so the tests register real listeners on the real event
// bus (signalable.js) and assert on what they receive - a stub would only prove the
// stub works.
// ---------------------------------------------------------------------------

// 1a. The real event bus StateManager extends.
const {Signalable} = require('./signalable');
global.Signalable = Signalable;

// 1b. Constants referenced as bare globals, with their real values from constants.js.
global.MAP_CONTEXT_TYPE_DUNGEON_ROUTE = 'dungeonroute';
global.MAP_CONTEXT_TYPE_LIVE_SESSION = 'livesession';
global.MAP_CONTEXT_TYPE_MAPPING_VERSION_EDIT = 'mappingVersionEdit';
global.MAP_CONTEXT_TYPE_DUNGEON_EXPLORE = 'dungeonExplore';
global.MAP_CONTEXT_TYPE_DUNGEON_ROUTE_SEARCH = 'dungeonRouteSearch';
global.MAP_CONTEXT_TYPE_DUNGEON_ROUTE_COMPARE = 'dungeonRouteCompare';
global.MAP_FACADE_STYLE_FACADE = 'facade';
global.MAP_FACADE_STYLE_SPLIT_FLOORS = 'split_floors';
global.NUMBER_STYLE_PERCENTAGE = 'percentage';
global.NUMBER_STYLE_ENEMY_FORCES = 'enemy_forces';
global.DISPLAY_TYPE_ENEMY_PORTRAIT = 'enemy_portrait';
global.DISPLAY_TYPE_NPC_CLASS = 'npc_class';
global.DISPLAY_TYPE_DEFAULT = global.DISPLAY_TYPE_ENEMY_PORTRAIT;
global.DISPLAY_TYPE_ALL = [
    'enemy_portrait',
    'npc_class',
    'npc_type',
    'enemy_forces',
    'enemy_group',
    'enemy_skippable',
];
global.cookieDefaultAttributes = undefined;

// 1c. Map context classes. Only their identity matters to StateManager: setMapContext() picks one
// by `type` and isMapAdmin() answers `instanceof MapContextMappingVersionEdit`. Each records the
// raw context it was constructed with so a test can prove the payload was handed through.
// The `extends` chain mirrors the real one (custom/mapcontext/*.js) exactly:
//
//   MapContext
//   |- MapContextDungeonRoute -> MapContextLiveSession
//   `- MapContextMappingVersion
//      |- MapContextDungeonExplore -> MapContextDungeonRouteSearch
//      |                           `-> MapContextDungeonRouteCompare
//      `- MapContextMappingVersionEdit
//
// isMapAdmin() would answer identically under a flatter stub, but only this shape can tell a
// widening to `instanceof MapContextMappingVersion` (which would wrongly admit explore/search)
// apart from a widening to `instanceof MapContextDungeonRoute` (which would not).
global.MapContext = class MapContext {
    static SIGNALS = signalsOf('MapContext');

    constructor(mapContext) {
        this.mapContext = mapContext;
    }
};
global.MapContextDungeonRoute = class MapContextDungeonRoute extends global.MapContext {
    static SIGNALS = signalsOf('MapContextDungeonRoute');
};
global.MapContextLiveSession = class MapContextLiveSession extends global.MapContextDungeonRoute {
};
global.MapContextMappingVersion = class MapContextMappingVersion extends global.MapContext {
};
global.MapContextMappingVersionEdit = class MapContextMappingVersionEdit extends global.MapContextMappingVersion {
};
global.MapContextDungeonExplore = class MapContextDungeonExplore extends global.MapContextMappingVersion {
};
global.MapContextDungeonRouteSearch = class MapContextDungeonRouteSearch extends global.MapContextDungeonExplore {
};
global.MapContextDungeonRouteCompare = class MapContextDungeonRouteCompare extends global.MapContextDungeonExplore {
};

// 1d. A cookie jar with real read-back, unlike the shared setup's write-less stub. The settings
// getters read straight back out of Cookies, so a jar that forgets would make them untestable.
const cookieJar = new Map();
global.Cookies = {
    get: (key) => cookieJar.get(key),
    set: (key, value) => cookieJar.set(key, `${value}`),
};

// 1e. lodash (snackbar bookkeeping) and the `c` constants object (pull gradient defaults).
global._ = {
    indexOf: (array, value) => array.indexOf(value),
    without: (array, value) => array.filter((entry) => entry !== value),
};
global.c = {
    map: {
        editsidebar: {
            pullGradient: {defaultHandlers: [[0, '#000000'], [100, '#ffffff']]},
        },
        // Real value from constants.js - getKillZonePathWeight() falls back to it.
        polyline: {killzonepath: {weight: 5}},
    },
};

const {StateManager} = require('./statemanager');

/**
 * A fake map context exposing only what StateManager asks of it.
 *
 * @param {Object} options
 * @param {Array<Object>} options.visibleFloors Floors the context considers visible.
 * @param {String|undefined} options.pullGradient The stored pull gradient string.
 * @param {boolean} options.facadeEnabled Whether the dungeon supports a facade.
 * @returns {Object}
 */
function makeFakeMapContext({visibleFloors = [{id: 1}, {id: 2}], pullGradient = '', facadeEnabled = false} = {}) {
    return {
        getVisibleFloors: () => visibleFloors,
        getPullGradient: () => pullGradient,
        getMappingVersion: () => ({facade_enabled: facadeEnabled}),
    };
}

/**
 * A StateManager with a fake map context already installed, bypassing setMapContext()'s
 * type-based construction (which has its own tests below).
 *
 * @param {Object} mapContext
 * @returns {StateManager}
 */
function makeStateManager(mapContext = makeFakeMapContext()) {
    const stateManager = new StateManager();
    stateManager._mapContext = mapContext;

    return stateManager;
}

/**
 * Records every payload delivered for `event` on the real Signalable bus.
 *
 * @param {StateManager} stateManager
 * @param {String} event
 * @returns {Array<Object>}
 */
function listenFor(stateManager, event) {
    const received = [];
    stateManager.register(event, {}, (signal) => received.push(signal));

    return received;
}

beforeEach(() => {
    cookieJar.clear();
});

describe('StateManager.setMapContext', () => {
    test.each([
        ['dungeon route', MAP_CONTEXT_TYPE_DUNGEON_ROUTE, 'MapContextDungeonRoute'],
        ['live session', MAP_CONTEXT_TYPE_LIVE_SESSION, 'MapContextLiveSession'],
        ['mapping version edit', MAP_CONTEXT_TYPE_MAPPING_VERSION_EDIT, 'MapContextMappingVersionEdit'],
        ['dungeon explore', MAP_CONTEXT_TYPE_DUNGEON_EXPLORE, 'MapContextDungeonExplore'],
        ['dungeon route search', MAP_CONTEXT_TYPE_DUNGEON_ROUTE_SEARCH, 'MapContextDungeonRouteSearch'],
        ['dungeon route compare', MAP_CONTEXT_TYPE_DUNGEON_ROUTE_COMPARE, 'MapContextDungeonRouteCompare'],
    ])('setMapContext_given%sType_buildsThatContext', (label, type, expectedClass) => {
        const stateManager = new StateManager();

        stateManager.setMapContext({type});

        expect(stateManager.getMapContext()).toBeInstanceOf(global[expectedClass]);
        expect(stateManager.getMapContext().mapContext).toEqual({type});
    });

    test('setMapContext_givenAnUnknownType_leavesTheContextUnchanged', () => {
        const stateManager = new StateManager();
        stateManager.setMapContext({type: MAP_CONTEXT_TYPE_DUNGEON_ROUTE});
        const before = stateManager.getMapContext();
        // The unknown branch only console.error()s; silence it so the run stays readable.
        const consoleError = vi.spyOn(console, 'error').mockImplementation(() => {
        });

        stateManager.setMapContext({type: 'somethingElse'});

        expect(stateManager.getMapContext()).toBe(before);
        expect(consoleError).toHaveBeenCalled();
    });
});

describe('StateManager.isMapAdmin', () => {
    test('isMapAdmin_givenTheMappingEditorContext_returnsTrue', () => {
        const stateManager = new StateManager();

        stateManager.setMapContext({type: MAP_CONTEXT_TYPE_MAPPING_VERSION_EDIT});

        expect(stateManager.isMapAdmin()).toBe(true);
    });

    test.each([
        ['dungeon route', MAP_CONTEXT_TYPE_DUNGEON_ROUTE],
        ['live session', MAP_CONTEXT_TYPE_LIVE_SESSION],
        ['dungeon explore', MAP_CONTEXT_TYPE_DUNGEON_EXPLORE],
        ['dungeon route compare', MAP_CONTEXT_TYPE_DUNGEON_ROUTE_COMPARE],
    ])('isMapAdmin_given%sContext_returnsFalse', (label, type) => {
        const stateManager = new StateManager();

        stateManager.setMapContext({type});

        expect(stateManager.isMapAdmin()).toBe(false);
    });
});

describe('StateManager floor state', () => {
    test('setFloorId_givenAFloor_notifiesSubscribersWithTheCenterAndZoom', () => {
        const stateManager = makeStateManager();
        const received = listenFor(stateManager, 'floorid:changed');

        stateManager.setFloorId(2, [1, 2], 3);

        expect(received).toHaveLength(1);
        expect(received[0].data).toEqual({floorId: 2, center: [1, 2], zoom: 3});
    });

    test('setFloorId_givenNoCenterOrZoom_notifiesWithNulls', () => {
        const stateManager = makeStateManager();
        const received = listenFor(stateManager, 'floorid:changed');

        stateManager.setFloorId(2);

        expect(received[0].data).toEqual({floorId: 2, center: null, zoom: null});
    });

    test('setFloorId_givenTheSameFloorAgain_notifiesAgain', () => {
        // Unlike setMapZoomLevel(), this one has no changed-check: consumers rely on the signal
        // firing on every set, including a re-select of the floor already displayed.
        const stateManager = makeStateManager();
        const received = listenFor(stateManager, 'floorid:changed');

        stateManager.setFloorId(2);
        stateManager.setFloorId(2);

        expect(received).toHaveLength(2);
    });

    test('getCurrentFloor_givenTheCurrentFloorId_returnsThatFloor', () => {
        const floor = {id: 2, name: 'Second floor'};
        const stateManager = makeStateManager(makeFakeMapContext({visibleFloors: [{id: 1}, floor]}));

        stateManager.setFloorId(2);

        expect(stateManager.getCurrentFloor()).toBe(floor);
    });

    test('getCurrentFloor_givenAFloorIdFromTheDom_stillResolvesTheFloor', () => {
        // The real asymmetry both Number() calls exist for: visibleFloors comes from
        // MapContextBase::toArray() with integer ids, while setFloorId() is fed a STRING by the
        // floor <select> (sidebarnavigation.js) and the map's floor switch. Model both sides as
        // strings and the lookup would match without any coercion at all.
        const floor = {id: 2};
        const stateManager = makeStateManager(makeFakeMapContext({visibleFloors: [floor]}));

        stateManager.setFloorId('2');

        expect(stateManager.getCurrentFloor()).toBe(floor);
    });

    test('getCurrentFloor_givenNoFloorSetYet_returnsFalse', () => {
        // getCurrentFloor() answers `false` rather than throwing for a floor it cannot resolve.
        // Callers read `.id`/`.index` straight off the result, so that `false` becomes `undefined`
        // rather than an error - which is exactly why setFloorId() now refuses to create the
        // situation in the first place (see below).
        const stateManager = makeStateManager(makeFakeMapContext({visibleFloors: [{id: 1}]}));

        expect(stateManager.getCurrentFloor()).toBe(false);
    });

    test('setFloorId_givenAFloorThatIsNotVisible_keepsTheCurrentFloorAndDoesNotNotify', () => {
        const stateManager = makeStateManager(makeFakeMapContext({visibleFloors: [{id: 1}]}));
        stateManager.setFloorId(1);
        const received = listenFor(stateManager, 'floorid:changed');
        const consoleError = vi.spyOn(console, 'error').mockImplementation(() => {
        });

        stateManager.setFloorId(99);

        expect(stateManager.getCurrentFloor()).toEqual({id: 1});
        expect(received).toHaveLength(0);
        expect(consoleError).toHaveBeenCalled();
    });

    test('isVisibleFloorId_givenAStringIdFromTheDom_stillMatches', () => {
        // Same coercion asymmetry getCurrentFloor() handles: integer ids from the server, a string
        // id from the floor <select>. Without it the guard above would reject every real switch.
        const stateManager = makeStateManager(makeFakeMapContext({visibleFloors: [{id: 2}]}));

        expect(stateManager.isVisibleFloorId('2')).toBe(true);
        expect(stateManager.isVisibleFloorId('99')).toBe(false);
    });

    test('setFloorId_givenTheContextChangedAfterTheFirstCall_refusesAgainstTheStaleFloorList', () => {
        // The visible-floor lookup is built once and never invalidated - not by setMapContext(),
        // not by setFloorId(). Nothing swaps _mapContext on a live StateManager today:
        // setMapContext() has exactly one caller (statemanager.blade.php, once per page load) and
        // the facade toggle reloads the page rather than rebuilding in place. So this is latent,
        // not live - pinned so that whoever introduces the first in-page context swap finds out
        // here. Since setFloorId() validates against that same lookup, a stale list now surfaces as
        // a refused floor switch (loud) rather than floors resolving against the old list (silent).
        const stateManager = makeStateManager(makeFakeMapContext({visibleFloors: [{id: 1}]}));
        stateManager.setFloorId(1);
        expect(stateManager.getCurrentFloor()).toEqual({id: 1});
        const consoleError = vi.spyOn(console, 'error').mockImplementation(() => {
        });

        stateManager._mapContext = makeFakeMapContext({visibleFloors: [{id: 1, name: 'Renamed'}, {id: 5}]});
        stateManager.setFloorId(5);

        expect(stateManager.getCurrentFloor()).toEqual({id: 1});
        expect(consoleError).toHaveBeenCalled();
    });
});

describe('StateManager.setMapZoomLevel', () => {
    test('setMapZoomLevel_givenANewZoom_notifiesWithBothTheOldAndNewLevel', () => {
        const stateManager = makeStateManager();
        const received = listenFor(stateManager, 'mapzoomlevel:changed');

        stateManager.setMapZoomLevel(5);

        expect(stateManager.getMapZoomLevel()).toBe(5);
        expect(received[0].data).toEqual({mapZoomLevel: 5, previousMapZoomLevel: 2});
    });

    test('setMapZoomLevel_givenTheSameZoom_doesNotNotify', () => {
        const stateManager = makeStateManager();
        const received = listenFor(stateManager, 'mapzoomlevel:changed');

        stateManager.setMapZoomLevel(5);
        stateManager.setMapZoomLevel(5);

        expect(received).toHaveLength(1);
    });
});

describe('StateManager cookie-backed display settings', () => {
    test('setEnemyDisplayType_givenAType_storesItAndNotifies', () => {
        const stateManager = makeStateManager();
        const received = listenFor(stateManager, 'enemydisplaytype:changed');

        stateManager.setEnemyDisplayType(DISPLAY_TYPE_NPC_CLASS);

        expect(stateManager.getEnemyDisplayType()).toBe(DISPLAY_TYPE_NPC_CLASS);
        expect(Cookies.get('enemy_display_type')).toBe(DISPLAY_TYPE_NPC_CLASS);
        expect(received[0].data).toEqual({enemyDisplayType: DISPLAY_TYPE_NPC_CLASS});
    });

    // An unknown type is what EnemyVisual renders as npc_class, and setEnemyDisplayType writes its
    // argument straight to the cookie - so without this fallback one undefined value silently becomes
    // the user's stored preference on every later page load (#4559).
    test.each([
        ['undefined', undefined],
        ['null', null],
        ['an empty string', ''],
        ['the string "undefined"', 'undefined'],
        ['an unknown type', 'not_a_display_type'],
    ])('setEnemyDisplayType_given%s_fallsBackToTheDefaultAndStoresThat', (_label, value) => {
        const stateManager = makeStateManager();
        const received = listenFor(stateManager, 'enemydisplaytype:changed');

        stateManager.setEnemyDisplayType(value);

        expect(stateManager.getEnemyDisplayType()).toBe(DISPLAY_TYPE_DEFAULT);
        expect(Cookies.get('enemy_display_type')).toBe(DISPLAY_TYPE_DEFAULT);
        expect(received[0].data).toEqual({enemyDisplayType: DISPLAY_TYPE_DEFAULT});
    });

    test('setUnkilledEnemyOpacity_givenAnOpacity_storesItAndNotifies', () => {
        const stateManager = makeStateManager();
        const received = listenFor(stateManager, 'unkilledenemyopacity:changed');

        stateManager.setUnkilledEnemyOpacity(0.5);

        expect(stateManager.getUnkilledEnemyOpacity()).toBe(0.5);
        expect(received[0].data).toEqual({opacity: 0.5});
    });

    test('setUnkilledImportantEnemyOpacity_givenAnOpacity_storesItAndNotifies', () => {
        const stateManager = makeStateManager();
        const received = listenFor(stateManager, 'unkilledimportantenemyopacity:changed');

        stateManager.setUnkilledImportantEnemyOpacity(0.8);

        expect(stateManager.getUnkilledImportantEnemyOpacity()).toBe(0.8);
        expect(received[0].data).toEqual({opacity: 0.8});
    });

    test.each([
        ['unkilled enemy', 'getUnkilledEnemyOpacity', 50],
        ['unkilled important enemy', 'getUnkilledImportantEnemyOpacity', 80],
    ])('get%sOpacity_givenNoStoredValue_fallsBackToTheDefault', (label, getter, expected) => {
        // Number(undefined) is NaN, and `opacity: NaN%` is dropped by the browser - rendering
        // unkilled enemies fully opaque. Same missing-cookie scenario getKillZonePathWeight()
        // guards against; these must match the defaults map.js first writes the cookies with.
        expect(makeStateManager()[getter]()).toBe(expected);
    });

    test.each([
        ['aggressiveness', 'setEnemyAggressivenessBorder', 'hasEnemyAggressivenessBorder', 'enemyaggressivenessborder:changed'],
        ['dangerous', 'setEnemyDangerousBorder', 'hasEnemyDangerousBorder', 'enemydangerousborder:changed'],
    ])('set%sBorder_givenABoolean_storesItAsAFlagAndNotifies', (label, setter, getter, event) => {
        const stateManager = makeStateManager();
        const received = listenFor(stateManager, event);

        stateManager[setter](true);
        expect(stateManager[getter]()).toBe(true);

        stateManager[setter](false);
        expect(stateManager[getter]()).toBe(false);

        expect(received.map((signal) => signal.data)).toEqual([{visible: true}, {visible: false}]);
    });

    test('hasEnemyAggressivenessBorder_givenNoStoredValue_returnsFalse', () => {
        // parseInt(undefined) is NaN, which is never 1 - the unset cookie must read as "off".
        expect(makeStateManager().hasEnemyAggressivenessBorder()).toBe(false);
    });

    test.each([
        ['heatmap tooltips', 'setHeatmapShowTooltips', 'map_heatmap_show_tooltips', 'heatmapshowtooltips:changed', 'visible'],
        ['heatmap on top', 'setHeatmapShowOnTop', 'map_heatmap_show_on_top', 'heatmapshowontop:changed', 'onTop'],
    ])('set%s_givenABoolean_storesOneOrZeroAndNotifies', (label, setter, cookie, event, payloadKey) => {
        const stateManager = makeStateManager();
        const received = listenFor(stateManager, event);

        stateManager[setter](true);

        expect(Cookies.get(cookie)).toBe('1');
        expect(received[0].data).toEqual({[payloadKey]: true});

        stateManager[setter](false);

        expect(Cookies.get(cookie)).toBe('0');
        expect(received[1].data).toEqual({[payloadKey]: false});
    });

    test('getMapFacadeStyle_givenNoStoredValue_defaultsToFacade', () => {
        expect(makeStateManager().getMapFacadeStyle()).toBe(MAP_FACADE_STYLE_FACADE);
    });

    test('setMapFacadeStyle_givenAStyle_storesItAndNotifies', () => {
        const stateManager = makeStateManager();
        const received = listenFor(stateManager, 'mapfacadestyle:changed');

        stateManager.setMapFacadeStyle(MAP_FACADE_STYLE_SPLIT_FLOORS);

        expect(stateManager.getMapFacadeStyle()).toBe(MAP_FACADE_STYLE_SPLIT_FLOORS);
        expect(received).toHaveLength(1);
    });

    test('getMapNumberStyle_givenNoStoredValue_defaultsToEnemyForces', () => {
        expect(makeStateManager().getMapNumberStyle()).toBe(NUMBER_STYLE_ENEMY_FORCES);
    });

    test('setMapNumberStyle_givenAStyle_storesItAndNotifies', () => {
        const stateManager = makeStateManager();
        const received = listenFor(stateManager, 'mapnumberstyle:changed');

        stateManager.setMapNumberStyle(NUMBER_STYLE_PERCENTAGE);

        expect(stateManager.getMapNumberStyle()).toBe(NUMBER_STYLE_PERCENTAGE);
        expect(received).toHaveLength(1);
    });

    test('getKillZonePathWeight_givenNoStoredValue_fallsBackToTheDefaultWeight', () => {
        // parseInt(undefined) is NaN; returning that would draw invisible lines. The cookie really
        // can be missing - cookie-less headless renders reject the secure cookie.
        expect(makeStateManager().getKillZonePathWeight()).toBe(c.map.polyline.killzonepath.weight);
    });

    test('setKillZonePathWeight_givenAWeight_storesItAndNotifies', () => {
        const stateManager = makeStateManager();
        const received = listenFor(stateManager, 'killzonepathweight:changed');

        stateManager.setKillZonePathWeight(9);

        expect(stateManager.getKillZonePathWeight()).toBe(9);
        expect(received[0].data).toEqual({weight: 9});
    });

    test('getKillZonePathWalked_givenNoStoredValue_returnsTrue', () => {
        expect(makeStateManager().getKillZonePathWalked()).toBe(true);
    });

    test.each([false, true])('setKillZonePathWalked_given%s_storesItAndNotifies', (walked) => {
        const stateManager = makeStateManager();
        const received = listenFor(stateManager, 'killzonepathwalked:changed');

        stateManager.setKillZonePathWalked(walked);

        expect(stateManager.getKillZonePathWalked()).toBe(walked);
        expect(received[0].data).toEqual({walked: walked});
    });

    test('getMapZoomSpeed_givenAStoredValue_parsesItBackToANumber', () => {
        const stateManager = makeStateManager();

        stateManager.setMapZoomSpeed(3);

        expect(stateManager.getMapZoomSpeed()).toBe(3);
    });

    test('getMapZoomSpeed_givenNoStoredValue_returnsTheDefault', () => {
        // Mirrors getKillZonePathWeight()'s isNaN() guard: a missing cookie now falls back to the
        // same default (50) that map.js/mapsettings.blade.php use when first setting the cookie,
        // instead of returning NaN.
        expect(makeStateManager().getMapZoomSpeed()).toBe(50);
    });
});

describe('StateManager.isCurrentDungeonFacadeEnabled', () => {
    test('isCurrentDungeonFacadeEnabled_givenAFacadeDungeonAndTheFacadeStyle_returnsTrue', () => {
        const stateManager = makeStateManager(makeFakeMapContext({facadeEnabled: true}));

        stateManager.setMapFacadeStyle(MAP_FACADE_STYLE_FACADE);

        expect(stateManager.isCurrentDungeonFacadeEnabled()).toBe(true);
    });

    test('isCurrentDungeonFacadeEnabled_givenAFacadeDungeonButSplitFloors_returnsFalse', () => {
        const stateManager = makeStateManager(makeFakeMapContext({facadeEnabled: true}));

        stateManager.setMapFacadeStyle(MAP_FACADE_STYLE_SPLIT_FLOORS);

        expect(stateManager.isCurrentDungeonFacadeEnabled()).toBe(false);
    });

    test('isCurrentDungeonFacadeEnabled_givenADungeonWithoutAFacade_returnsFalse', () => {
        const stateManager = makeStateManager(makeFakeMapContext({facadeEnabled: false}));

        stateManager.setMapFacadeStyle(MAP_FACADE_STYLE_FACADE);

        expect(stateManager.isCurrentDungeonFacadeEnabled()).toBe(false);
    });

    test('isCurrentDungeonFacadeEnabled_givenAPageWhoseMappingIsOnSplitFloors_returnsFalse', () => {
        const stateManager = makeStateManager(makeFakeMapContext({facadeEnabled: true}));
        stateManager._map = {options: {mapFacadeStyleForMappingVersion: MAP_FACADE_STYLE_SPLIT_FLOORS}};

        stateManager.setMapFacadeStyle(MAP_FACADE_STYLE_FACADE);

        expect(stateManager.isCurrentDungeonFacadeEnabled()).toBe(false);
    });
});

describe('StateManager facade navigation', () => {
    const facadeFloor = {id: 1, facade: true, facade_navigation: true};
    const zoneFloor = {id: 2, facade: false, facade_navigation: false};
    const otherZoneFloor = {id: 3, facade: false, facade_navigation: false};

    /**
     * @param {Object} options
     * @param {String} options.mapFacadeStyleForMappingVersion The style the page's mapping was converted to.
     * @param {boolean} options.facadeNavigation Whether the facade floor offers facade navigation.
     * @param {String} options.mapFacadeStyle The viewer's map facade style.
     * @param {Function} options.mapContextClass The class of the map context.
     * @returns {StateManager}
     */
    function makeFacadeNavigationStateManager({
        mapFacadeStyleForMappingVersion,
        facadeNavigation = true,
        mapFacadeStyle = MAP_FACADE_STYLE_FACADE,
        mapContextClass = MapContextDungeonExplore,
    }) {
        const mapContext = Object.assign(
            Object.create(mapContextClass.prototype),
            makeFakeMapContext({
                visibleFloors: [{...facadeFloor, facade_navigation: facadeNavigation}, zoneFloor, otherZoneFloor],
                facadeEnabled: true,
            }),
        );
        const stateManager = makeStateManager(mapContext);
        stateManager._map = {options: {mapFacadeStyleForMappingVersion: mapFacadeStyleForMappingVersion}};
        stateManager.setMapFacadeStyle(mapFacadeStyle);

        return stateManager;
    }

    test('setFloorId_givenTheFacadePageAndAFloorBehindIt_requiresAPageLoadInsteadOfChanging', () => {
        const stateManager = makeFacadeNavigationStateManager({mapFacadeStyleForMappingVersion: MAP_FACADE_STYLE_FACADE});
        const changed = listenFor(stateManager, 'floorid:changed');
        const pageLoads = listenFor(stateManager, 'floorid:pageloadrequired');

        stateManager.setFloorId('2');

        expect(changed).toHaveLength(0);
        expect(pageLoads).toHaveLength(1);
        expect(pageLoads[0].data).toEqual({floorId: 2});
    });

    test('setFloorId_givenAFloorBehindTheFacadeAndTheFacadeFloor_requiresAPageLoadInsteadOfChanging', () => {
        const stateManager = makeFacadeNavigationStateManager({mapFacadeStyleForMappingVersion: MAP_FACADE_STYLE_SPLIT_FLOORS});
        const changed = listenFor(stateManager, 'floorid:changed');
        const pageLoads = listenFor(stateManager, 'floorid:pageloadrequired');

        stateManager.setFloorId(1);

        expect(changed).toHaveLength(0);
        expect(pageLoads).toHaveLength(1);
        expect(pageLoads[0].data).toEqual({floorId: 1});
    });

    test('setFloorId_givenAFloorBehindTheFacadeAndAnotherOne_changesInPlace', () => {
        const stateManager = makeFacadeNavigationStateManager({mapFacadeStyleForMappingVersion: MAP_FACADE_STYLE_SPLIT_FLOORS});
        const changed = listenFor(stateManager, 'floorid:changed');
        const pageLoads = listenFor(stateManager, 'floorid:pageloadrequired');

        stateManager.setFloorId(3);

        expect(pageLoads).toHaveLength(0);
        expect(changed).toHaveLength(1);
        expect(stateManager.getCurrentFloor()).toBe(otherZoneFloor);
    });

    test('setFloorId_givenAFacadeWithoutFacadeNavigation_changesInPlace', () => {
        const stateManager = makeFacadeNavigationStateManager({
            mapFacadeStyleForMappingVersion: MAP_FACADE_STYLE_FACADE,
            facadeNavigation:                false,
        });
        const changed = listenFor(stateManager, 'floorid:changed');
        const pageLoads = listenFor(stateManager, 'floorid:pageloadrequired');

        stateManager.setFloorId(2);

        expect(pageLoads).toHaveLength(0);
        expect(changed).toHaveLength(1);
    });

    test('setFloorId_givenTheSplitFloorsStyle_changesInPlace', () => {
        const stateManager = makeFacadeNavigationStateManager({
            mapFacadeStyleForMappingVersion: MAP_FACADE_STYLE_SPLIT_FLOORS,
            mapFacadeStyle:                  MAP_FACADE_STYLE_SPLIT_FLOORS,
        });
        const changed = listenFor(stateManager, 'floorid:changed');
        const pageLoads = listenFor(stateManager, 'floorid:pageloadrequired');

        stateManager.setFloorId(1);

        expect(pageLoads).toHaveLength(0);
        expect(changed).toHaveLength(1);
    });

    test('setFloorId_givenTheMappingEditor_changesInPlace', () => {
        const stateManager = makeFacadeNavigationStateManager({
            mapFacadeStyleForMappingVersion: MAP_FACADE_STYLE_SPLIT_FLOORS,
            mapContextClass:                 MapContextMappingVersionEdit,
        });
        const changed = listenFor(stateManager, 'floorid:changed');
        const pageLoads = listenFor(stateManager, 'floorid:pageloadrequired');

        stateManager.setFloorId(1);

        expect(pageLoads).toHaveLength(0);
        expect(changed).toHaveLength(1);
    });
});

describe('StateManager.setDungeonMap', () => {
    /**
     * A fake DungeonMap carrying the defaults setDungeonMap() applies.
     *
     * @param {Object} options Overrides of the map's options.
     * @returns {Object}
     */
    function makeFakeDungeonMap(options = {}) {
        return {
            register: vi.fn(),
            unregister: vi.fn(),
            options: {
                defaultEnemyDisplayType: DISPLAY_TYPE_NPC_CLASS,
                defaultHeatmapShowTooltips: true,
                defaultHeatmapShowOnTop: false,
                defaultUnkilledEnemyOpacity: 40,
                defaultUnkilledImportantEnemyOpacity: 70,
                defaultEnemyAggressivenessBorder: true,
                mapFacadeStyle: MAP_FACADE_STYLE_SPLIT_FLOORS,
                floorId: 2,
                ...options,
            },
        };
    }

    afterEach(() => {
        window.history.replaceState({}, '', window.location.pathname);
    });

    test('setDungeonMap_givenAMap_appliesItsDefaults', () => {
        const stateManager = makeStateManager();
        const floorChanges = listenFor(stateManager, 'floorid:changed');

        stateManager.setDungeonMap(makeFakeDungeonMap());

        expect(stateManager.getEnemyDisplayType()).toBe(DISPLAY_TYPE_NPC_CLASS);
        expect(Cookies.get('map_heatmap_show_tooltips')).toBe('1');
        expect(Cookies.get('map_heatmap_show_on_top')).toBe('0');
        expect(stateManager.getUnkilledEnemyOpacity()).toBe(40);
        expect(stateManager.getUnkilledImportantEnemyOpacity()).toBe(70);
        expect(stateManager.hasEnemyAggressivenessBorder()).toBe(true);
        expect(stateManager.getMapFacadeStyle()).toBe(MAP_FACADE_STYLE_SPLIT_FLOORS);
        expect(floorChanges.map((signal) => signal.data.floorId)).toEqual([2]);
    });

    test('setDungeonMap_givenAnUnforcedStyle_storesItAsTheViewersStyle', () => {
        const stateManager = makeStateManager();
        Cookies.set('map_facade_style', MAP_FACADE_STYLE_FACADE);

        stateManager.setDungeonMap(makeFakeDungeonMap({mapFacadeStyleForced: false}));

        expect(Cookies.get('map_facade_style')).toBe(MAP_FACADE_STYLE_SPLIT_FLOORS);
    });

    test('setDungeonMap_givenAForcedStyle_usesItWithoutStoringIt', () => {
        const stateManager = makeStateManager();
        Cookies.set('map_facade_style', MAP_FACADE_STYLE_FACADE);
        const received = listenFor(stateManager, 'mapfacadestyle:changed');

        stateManager.setDungeonMap(makeFakeDungeonMap({mapFacadeStyleForced: true}));

        expect(stateManager.getMapFacadeStyle()).toBe(MAP_FACADE_STYLE_SPLIT_FLOORS);
        expect(Cookies.get('map_facade_style')).toBe(MAP_FACADE_STYLE_FACADE);
        expect(received).toHaveLength(1);
    });

    test('setMapFacadeStyle_givenAForcedStyle_replacesIt', () => {
        const stateManager = makeStateManager();
        stateManager.setDungeonMap(makeFakeDungeonMap({mapFacadeStyleForced: true}));

        stateManager.setMapFacadeStyle(MAP_FACADE_STYLE_FACADE);

        expect(stateManager.getMapFacadeStyle()).toBe(MAP_FACADE_STYLE_FACADE);
        expect(Cookies.get('map_facade_style')).toBe(MAP_FACADE_STYLE_FACADE);
    });

    test('setDungeonMap_givenADisplayInTheUrlHash_appliesItOnceTheMapObjectGroupsLoaded', () => {
        window.history.replaceState({}, '', `${window.location.pathname}#foo=bar&display=enemy_forces`);
        const stateManager = makeStateManager();
        const dungeonMap = makeFakeDungeonMap();

        stateManager.setDungeonMap(dungeonMap);
        const displayTypeBeforeLoad = stateManager.getEnemyDisplayType();
        const [event, listener, onMapObjectGroupsLoaded] = dungeonMap.register.mock.calls[0];
        onMapObjectGroupsLoaded();

        expect(displayTypeBeforeLoad).toBe(DISPLAY_TYPE_NPC_CLASS);
        expect(event).toBe('map:mapobjectgroupsloaded');
        expect(listener).toBe(stateManager);
        expect(stateManager.getEnemyDisplayType()).toBe('enemy_forces');
    });

    test('setDungeonMap_givenAHashWithoutADisplay_keepsTheMapDefault', () => {
        window.history.replaceState({}, '', `${window.location.pathname}#foo=bar`);
        const stateManager = makeStateManager();
        const dungeonMap = makeFakeDungeonMap();

        stateManager.setDungeonMap(dungeonMap);
        dungeonMap.register.mock.calls[0][2]();

        expect(stateManager.getEnemyDisplayType()).toBe(DISPLAY_TYPE_NPC_CLASS);
    });

    test('setDungeonMap_givenNoUrlHash_doesNotWaitForTheMapObjectGroups', () => {
        const stateManager = makeStateManager();
        const dungeonMap = makeFakeDungeonMap();

        stateManager.setDungeonMap(dungeonMap);

        expect(dungeonMap.register).not.toHaveBeenCalled();
        expect(stateManager.getEnemyDisplayType()).toBe(DISPLAY_TYPE_NPC_CLASS);
    });

    test('setDungeonMap_givenAPreviousMap_unregistersFromIt', () => {
        const stateManager = makeStateManager();
        const previousMap = makeFakeDungeonMap();
        stateManager.setDungeonMap(previousMap);

        stateManager.setDungeonMap(makeFakeDungeonMap());

        expect(previousMap.unregister).toHaveBeenCalledWith('map:mapobjectgroupsloaded', stateManager);
    });
});

describe('StateManager.setMdtMappingModeEnabled', () => {
    test('setMdtMappingModeEnabled_givenTrue_notifiesSubscribers', () => {
        const stateManager = makeStateManager();
        const received = listenFor(stateManager, 'mdtmappingmodeenabled:changed');

        stateManager.setMdtMappingModeEnabled(true);

        expect(stateManager.getMdtMappingModeEnabled()).toBe(true);
        expect(received[0].data).toEqual({mdtmappingmodeenabled: true});
    });
});

describe('StateManager user state', () => {
    test('userHasRole_givenNoUser_returnsFalse', () => {
        expect(makeStateManager().userHasRole('admin')).toBe(false);
    });

    test('userHasRole_givenAUserWithThatRole_returnsTrue', () => {
        const stateManager = makeStateManager();

        stateManager.setUserData({roles: [{name: 'user'}, {name: 'admin'}]});

        expect(stateManager.userHasRole('admin')).toBe(true);
        expect(stateManager.userHasRole('moderator')).toBe(false);
    });

    test('getUser_givenUserData_returnsIt', () => {
        const stateManager = makeStateManager();
        const userData = {name: 'Wotuu', roles: []};

        stateManager.setUserData(userData);

        expect(stateManager.getUser()).toBe(userData);
    });

    test('hasPatreonBenefit_givenTheBenefit_returnsTrue', () => {
        const stateManager = makeStateManager();

        stateManager.setPatreonBenefits(['adfree', 'animated-polylines']);

        expect(stateManager.hasPatreonBenefit('adfree')).toBe(true);
        expect(stateManager.hasPatreonBenefit('unlimited-dungeonroutes')).toBe(false);
    });

    test('hasPatreonBenefit_givenNoBenefits_returnsFalse', () => {
        expect(makeStateManager().hasPatreonBenefit('adfree')).toBe(false);
    });
});

describe('StateManager snackbars', () => {
    test('addSnackbar_givenHtml_returnsAnIncrementingIdAndNotifies', () => {
        const stateManager = makeStateManager();
        const received = listenFor(stateManager, 'snackbar:add');

        const first = stateManager.addSnackbar('<div>one</div>');
        const second = stateManager.addSnackbar('<div>two</div>');

        expect(first).toBe('snackbar-1');
        expect(second).toBe('snackbar-2');
        expect(received[0].data).toEqual({
            id: 'snackbar-1',
            html: '<div>one</div>',
            compact: false,
            onDomAdded: null,
        });
    });

    test('addSnackbar_givenOptions_passesThemAlong', () => {
        const stateManager = makeStateManager();
        const received = listenFor(stateManager, 'snackbar:add');
        const onDomAdded = () => {
        };

        stateManager.addSnackbar('<div>one</div>', {compact: true, onDomAdded});

        expect(received[0].data.compact).toBe(true);
        expect(received[0].data.onDomAdded).toBe(onDomAdded);
    });

    test('addSnackbar_givenANonFunctionOnDomAdded_passesNull', () => {
        const stateManager = makeStateManager();
        const received = listenFor(stateManager, 'snackbar:add');

        stateManager.addSnackbar('<div>one</div>', {onDomAdded: 'not a function'});

        expect(received[0].data.onDomAdded).toBeNull();
    });

    test('removeSnackbar_givenAKnownId_notifiesAndForgetsIt', () => {
        const stateManager = makeStateManager();
        const received = listenFor(stateManager, 'snackbar:remove');
        const snackbarId = stateManager.addSnackbar('<div>one</div>');

        stateManager.removeSnackbar(snackbarId);

        expect(received).toHaveLength(1);
        expect(received[0].data).toEqual({id: snackbarId});
        expect(stateManager.snackbarIds).toEqual([]);
    });

    test('removeSnackbar_givenTheSameIdTwice_onlyNotifiesOnce', () => {
        const stateManager = makeStateManager();
        const received = listenFor(stateManager, 'snackbar:remove');
        const snackbarId = stateManager.addSnackbar('<div>one</div>');

        stateManager.removeSnackbar(snackbarId);
        stateManager.removeSnackbar(snackbarId);

        expect(received).toHaveLength(1);
    });

    test('removeSnackbar_givenAnUnknownId_doesNotNotify', () => {
        const stateManager = makeStateManager();
        const received = listenFor(stateManager, 'snackbar:remove');

        stateManager.removeSnackbar('snackbar-999');

        expect(received).toHaveLength(0);
    });
});

describe('StateManager.updateKillZones', () => {
    test('updateKillZones_givenKillZones_flattensThemIntoTheSaveShape', () => {
        const stateManager = makeStateManager();

        stateManager.updateKillZones([{
            id: 1,
            floor_id: 2,
            color: '#ff0000',
            enemies: [10, 11],
            layer: {getLatLng: () => ({lat: 1.5, lng: 2.5})},
        }]);

        expect(stateManager.killZones).toEqual([{
            id: 1,
            floor_id: 2,
            color: '#ff0000',
            killzonenemies: [{enemy_id: 10}, {enemy_id: 11}],
            lat: 1.5,
            lng: 2.5,
        }]);
    });

    test('updateKillZones_givenAKillZoneWithoutALayer_sendsNullCoordinates', () => {
        const stateManager = makeStateManager();

        stateManager.updateKillZones([{id: 1, floor_id: 2, color: '#ff0000', enemies: [], layer: null}]);

        expect(stateManager.killZones[0].lat).toBeNull();
        expect(stateManager.killZones[0].lng).toBeNull();
        expect(stateManager.killZones[0].killzonenemies).toEqual([]);
    });

    test('updateKillZones_givenAnEmptyList_clearsThePreviousOne', () => {
        const stateManager = makeStateManager();
        stateManager.updateKillZones([{id: 1, floor_id: 2, color: '#ff0000', enemies: [], layer: null}]);

        stateManager.updateKillZones([]);

        expect(stateManager.killZones).toEqual([]);
    });
});

describe('StateManager.getPullGradientHandlers', () => {
    test('getPullGradientHandlers_givenAStoredGradient_parsesThePercentagesAndColors', () => {
        const stateManager = makeStateManager(makeFakeMapContext({pullGradient: '0% #ff0000, 100% #00ff00'}));

        expect(stateManager.getPullGradientHandlers()).toEqual([[0, '#ff0000'], [100, '#00ff00']]);
    });

    test('getPullGradientHandlers_givenNoStoredGradient_returnsTheDefaults', () => {
        const stateManager = makeStateManager(makeFakeMapContext({pullGradient: ''}));

        expect(stateManager.getPullGradientHandlers()).toBe(c.map.editsidebar.pullGradient.defaultHandlers);
    });

    test('getPullGradientHandlers_givenAHandlerWithoutAColor_skipsIt', () => {
        const stateManager = makeStateManager(
            makeFakeMapContext({pullGradient: '0% #ff0000, 50% notacolor, 100% #00ff00'})
        );
        const consoleWarn = vi.spyOn(console, 'warn').mockImplementation(() => {
        });

        expect(stateManager.getPullGradientHandlers()).toEqual([[0, '#ff0000'], [100, '#00ff00']]);
        expect(consoleWarn).toHaveBeenCalled();
    });

    test.each([
        ['no space between the stop and the color', '0%#ff0000, 100%#00ff00'],
        ['no color at all', 'red'],
        ['nothing parseable', 'a,b'],
    ])('getPullGradientHandlers_given%s_fallsBackToTheDefaultsInsteadOfThrowing', (label, pullGradient) => {
        // Not every stored pull_gradient is well-formed, so these really can be stored. Dereferencing the missing color token threw
        // a TypeError - verified against a live route carrying '0% #ff0000,'. The blast radius is
        // the route's own editor rather than its viewers: the three callers are the pull settings
        // tab's init, createNewPull() and the sidebar's drag-reorder, all edit-mode only.
        const stateManager = makeStateManager(makeFakeMapContext({pullGradient}));
        vi.spyOn(console, 'warn').mockImplementation(() => {
        });

        expect(stateManager.getPullGradientHandlers()).toBe(c.map.editsidebar.pullGradient.defaultHandlers);
    });

    test('getPullGradientHandlers_givenATrailingComma_keepsTheHandlersThatParsed', () => {
        // The empty trailing segment is skipped rather than throwing, and the one handler that did
        // parse is kept - see below for why a single handler is not replaced by the defaults.
        const stateManager = makeStateManager(makeFakeMapContext({pullGradient: '0% #ff0000,'}));
        vi.spyOn(console, 'warn').mockImplementation(() => {
        });

        expect(stateManager.getPullGradientHandlers()).toEqual([[0, '#ff0000']]);
    });

    test('getPullGradientHandlers_givenOnlyOneUsableHandler_keepsIt', () => {
        // grapick lets the user remove stops down to a single one, and handler:remove persists
        // immediately - so a one-stop gradient is real, saved data. It also renders correctly:
        // pickHexFromHandlers()'s length assert only logs, and handlers[0] === handlers[length - 1]
        // makes every weight resolve to that color. Substituting the defaults here would show the
        // user a gradient they did not save and write it back over theirs on the next edit.
        const stateManager = makeStateManager(makeFakeMapContext({pullGradient: '50% #ff0000'}));

        expect(stateManager.getPullGradientHandlers()).toEqual([[50, '#ff0000']]);
    });
});

describe('StateManager echo state', () => {
    test('isEchoEnabled_givenAFreshStateManager_returnsFalse', () => {
        expect(makeStateManager().isEchoEnabled()).toBe(false);
    });

    test('enableLaravelEcho_givenAnAppKey_enablesEchoAndStoresTheKey', () => {
        const stateManager = makeStateManager();

        stateManager.enableLaravelEcho('app-key');

        expect(stateManager.isEchoEnabled()).toBe(true);
        expect(stateManager.getLaravelEchoAppKey()).toBe('app-key');
    });
});

// ---------------------------------------------------------------------------
// Coverage for the cookie read cache (#4409). The map display settings below are read once per
// enemy per visual refresh; on the Black Temple facade (552 enemies) going through Cookies.get()
// every time cost ~95ms of a single zoom step, because each call re-parses document.cookie.
//
// The cache is only safe as long as every write to those cookies drops it again, so that is what
// these tests pin down - both the setters here and the direct writes Map#_initDefaults() makes.
// ---------------------------------------------------------------------------
describe('StateManager cookie read cache', () => {
    /**
     * Wraps the jar so a test can count how many reads actually reached it.
     * @returns {function(): Number}
     */
    function countCookieReads() {
        const original = global.Cookies.get;
        let reads = 0;

        global.Cookies.get = (key) => {
            reads++;

            return original(key);
        };

        return () => reads;
    }

    afterEach(() => {
        // Restore the plain jar for whatever runs next.
        global.Cookies.get = (key) => cookieJar.get(key);
    });

    test('hasEnemyAggressivenessBorder_givenRepeatedReads_readsTheCookieOnlyOnce', () => {
        const stateManager = makeStateManager();
        stateManager.setEnemyAggressivenessBorder(true);
        const reads = countCookieReads();

        for (let i = 0; i < 10; i++) {
            expect(stateManager.hasEnemyAggressivenessBorder()).toBe(true);
        }

        expect(reads()).toBe(1);
    });

    test('getUnkilledEnemyOpacity_givenNoStoredValue_cachesTheAbsenceInsteadOfRereading', () => {
        // The absent cookie must be cached too - it is the case that hits on a cookie-less render,
        // and a truthiness check instead of hasOwnProperty would go back to the jar every time.
        const stateManager = makeStateManager();
        const reads = countCookieReads();

        expect(stateManager.getUnkilledEnemyOpacity()).toBe(50);
        expect(stateManager.getUnkilledEnemyOpacity()).toBe(50);

        expect(reads()).toBe(1);
    });

    test('setUnkilledEnemyOpacity_givenAPreviouslyReadValue_invalidatesTheCache', () => {
        const stateManager = makeStateManager();
        stateManager.setUnkilledEnemyOpacity(50);
        expect(stateManager.getUnkilledEnemyOpacity()).toBe(50);

        stateManager.setUnkilledEnemyOpacity(90);

        expect(stateManager.getUnkilledEnemyOpacity()).toBe(90);
    });

    test('setEnemyDangerousBorder_givenAPreviouslyReadValue_invalidatesTheCache', () => {
        const stateManager = makeStateManager();
        stateManager.setEnemyDangerousBorder(true);
        expect(stateManager.hasEnemyDangerousBorder()).toBe(true);

        stateManager.setEnemyDangerousBorder(false);

        expect(stateManager.hasEnemyDangerousBorder()).toBe(false);
    });

    test('invalidateCookieCache_givenACookieWrittenOutsideASetter_makesTheNewValueVisible', () => {
        // Map#_initDefaults() writes these cookies with Cookies.set directly rather than through a
        // setter, so it calls invalidateCookieCache() itself; without that call a getter that ran
        // first would keep serving the pre-defaults view of the jar for the rest of the session.
        const stateManager = makeStateManager();
        expect(stateManager.hasEnemyDangerousBorder()).toBe(false);

        Cookies.set('map_enemy_dangerous_border', 1);
        expect(stateManager.hasEnemyDangerousBorder()).toBe(false);

        stateManager.invalidateCookieCache();

        expect(stateManager.hasEnemyDangerousBorder()).toBe(true);
    });
});
