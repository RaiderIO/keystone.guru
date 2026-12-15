import {c} from '../constants.js';
import {DungeonMap} from '../dungeonmap.js';
import {Enemy} from '../models/enemy.js';
import {KillZone} from '../models/killzone.js';
import {RouteOverlayRing} from '../routeoverlay/routeoverlayring.js';

const {signalsOf} = require('../../test/signals');
// EnemyVisual#_cleanupCircleMenu is the only place that ends RaidMarkerSelectMapState, so it must run
// even when the circle menu's DOM is already gone (#3703).
//
// The radial lives inside the enemy's divIcon, which is destroyed the moment the enemy's layer is
// removed from the map - a floor switch does that for every enemy on the old floor, and deliberately
// keeps the map state. The fade-out path resolved the radial with a jQuery selector and called
// .delay().queue() on it, which is a silent no-op on an empty set: the map state then stayed active
// for the rest of the session, suppressing every enemy tooltip on the map.
//
// The mirror image matters just as much: the user can start another map state while the menu is open
// ("New pull" leaves the radial on screen), so a cleanup triggered by the enemy being hidden must not
// clear whatever state is running then - and neither must the re-open that follows a rebuild (#3723).
//
// Most tests here call the method off
// the prototype with a fake `this`, since EnemyVisual's constructor pulls in the whole
// EnemyVisualMain* hierarchy; the ones covering what that constructor wires up stub setVisualType()
// instead, which is the only part of it that needs that hierarchy.
//
// What the circle menu plugin's own jQuery state does on a detached radial - the reason cleaning up
// off `_circleMenu` rather than off a selector matters at all - is covered against real jQuery and
// the real plugin in enemyvisual.circlemenu.test.js.


// EnemyVisual reaches the map states as bare globals; restored once the file is done.
const originalGlobals = Object.fromEntries(
    ['MapState', 'MapObjectMapState', 'RaidMarkerSelectMapState', 'EditMapState', 'DeleteMapState', 'EnemySelection']
        .map((name) => [name, global[name]])
);

afterAll(() => {
    Object.assign(global, originalGlobals);
});

// The real calculateMargin() depends on the enemy size settings, which these tests have no use for.
beforeEach(() => {
    vi.spyOn(c.map.enemy, 'calculateMargin').mockReturnValue(4);
});

afterEach(() => {
    vi.restoreAllMocks();
});

// The real chain, so the `instanceof RaidMarkerSelectMapState` guards are the real ones.
const {MapState} = require('../mapstate/mapstate');
global.MapState = MapState;
const {MapObjectMapState} = require('../mapstate/mapobjectmapstate');
global.MapObjectMapState = MapObjectMapState;
const {RaidMarkerSelectMapState} = require('../mapstate/raidmarkerselectmapstate');
global.RaidMarkerSelectMapState = RaidMarkerSelectMapState;

const {EnemyVisual} = require('./enemyvisual');
const {fakeMapObjectGroupManager} = require('#test/fixtures/mapObjectGroupManager');

// Called at the top of _cleanupCircleMenu.
global.removeStrayTooltips = () => {
};

/**
 * A stand-in for the jQuery set the circle menu plugin hands back. It always holds exactly one
 * element - the plugin's set does not shrink when the enemy's icon is removed from the DOM - so
 * whether that element is still attached is what decides the fade-out.
 */
function makeFakeSet(attached) {
    const element = document.createElement('ul');
    if (attached) {
        document.body.appendChild(element);
    }

    const set = {
        length: 1,
        0: element,
        delayCalls: 0,
        queueCalls: 0,
        delay() {
            set.delayCalls++;

            return set;
        },
        queue() {
            set.queueCalls++;

            return set;
        },
        find() {
            return {
                each() {
                },
            };
        },
        remove() {
            element.remove();

            return set;
        },
        dequeue() {
        },
    };

    return set;
}

/**
 * A map state instance without running its constructor, which asserts on collaborators (DungeonMap,
 * MapObject) these tests have no use for. Only its type matters here.
 */
function makeMapState(cls) {
    return Object.create(cls.prototype);
}

/**
 * Builds the collaborators _cleanupCircleMenu touches: an open circle menu, an enemy with an id, and a
 * map recording what it was asked to set. `this` is created off the prototype so the method's
 * `console.assert(this instanceof EnemyVisual)` holds.
 */
function makeCleanupContext(radialAttached, activeMapState = makeMapState(RaidMarkerSelectMapState)) {
    const radial = makeFakeSet(radialAttached);
    const setMapStateCalls = [];
    const signals = [];

    const self = Object.create(EnemyVisual.prototype);
    self._circleMenu = radial;
    self.enemy = {id: 42};
    self.map = {
        getMapState: () => activeMapState,
        setMapState: (mapState) => setMapStateCalls.push(mapState),
    };
    self.signal = (name) => signals.push(name);

    return {self, radial, setMapStateCalls, signals};
}

describe('EnemyVisual#_cleanupCircleMenu (#3703)', () => {
    afterEach(() => {
        document.body.innerHTML = '';
    });

    test('_cleanupCircleMenu_givenTheRadialDomIsGone_cleansUpWithoutWaitingForTheFadeOut', () => {
        // Arrange: the enemy was hidden (floor switch), taking the radial's DOM with it
        const {self, radial, setMapStateCalls} = makeCleanupContext(false);

        // Act: the default fade-out path
        const result = EnemyVisual.prototype._cleanupCircleMenu.call(self, true);

        // Assert: nothing to animate, so the plugin's handlers come off and the map state ends now
        // rather than 500ms from now - long enough for a pending open hook to start a state for a
        // menu nobody can see
        expect(result).toBe(true);
        expect(radial.delayCalls).toBe(0);
        expect(radial.queueCalls).toBe(0);
        expect(setMapStateCalls).toEqual([null]);
        expect(self._circleMenu).toBeNull();
    });

    test('_cleanupCircleMenu_givenTheRadialIsStillThere_fadesOutBeforeEndingTheMapState', () => {
        // Arrange
        const {self, radial, setMapStateCalls} = makeCleanupContext(true);

        // Act
        EnemyVisual.prototype._cleanupCircleMenu.call(self, true);

        // Assert: the 500ms fade-out is preserved - the state ends only when the queue runs
        expect(radial.delayCalls).toBe(1);
        expect(radial.queueCalls).toBe(1);
        expect(setMapStateCalls).toEqual([]);
        expect(self._circleMenu).not.toBeNull();
    });

    test('_cleanupCircleMenu_givenNoFadeOut_endsTheMapStateImmediately', () => {
        // Arrange
        const {self, radial, setMapStateCalls, signals} = makeCleanupContext(true);

        // Act: what buildVisual() and the hidden branch of the shown/hidden handler use
        EnemyVisual.prototype._cleanupCircleMenu.call(self, false);

        // Assert
        expect(radial.delayCalls).toBe(0);
        expect(setMapStateCalls).toEqual([null]);
        expect(signals).toContain('circlemenu:close');
    });

    test('_cleanupCircleMenu_givenAnotherMapStateWasStarted_leavesItRunning', () => {
        // Arrange: the menu stayed on screen while the user hit "New pull", then the enemy was hidden
        const pullBuilding = makeMapState(MapObjectMapState);
        const {self, setMapStateCalls, signals} = makeCleanupContext(false, pullBuilding);

        // Act
        EnemyVisual.prototype._cleanupCircleMenu.call(self, false);

        // Assert: the menu is cleaned up, but the selection the user is in the middle of survives
        expect(self._circleMenu).toBeNull();
        expect(signals).toContain('circlemenu:close');
        expect(setMapStateCalls).toEqual([]);
    });

    test('_cleanupCircleMenu_givenNoOpenCircleMenu_doesNothing', () => {
        // Arrange
        const {self, setMapStateCalls} = makeCleanupContext(false);
        self._circleMenu = null;

        // Act
        const result = EnemyVisual.prototype._cleanupCircleMenu.call(self, false);

        // Assert: hiding an enemy that never had a menu open must not clear an unrelated map state
        expect(result).toBe(false);
        expect(setMapStateCalls).toEqual([]);
    });
});

// ---------------------------------------------------------------------------
// Rebuilding the visual re-opens a circle menu that was open, and re-opening it starts a
// RaidMarkerSelectMapState. Several of the map states that trigger that rebuild in the first place
// (EditMapState, DeleteMapState, the EnemySelection states) would therefore be replaced by a raid
// marker selection the user never asked for (#3723).
// ---------------------------------------------------------------------------

global.EditMapState = class EditMapState extends MapState {
};
global.DeleteMapState = class DeleteMapState extends MapState {
};
global.EnemySelection = class EnemySelection extends MapState {
    static SIGNALS = signalsOf('EnemySelection');

    // Matching the real base, which the states that draw a selection border override.
    drawsEnemyEditBorder() {
        return false;
    }
};
global.Handlebars = {templates: {map_enemy_visual_template: () => '<div></div>'}};
global.getState = () => ({
    getEnemyDisplayType: () => 'enemy_forces',
    getMapZoomLevel: () => 1,
    getUnkilledEnemyOpacity: () => 50,
    getUnkilledImportantEnemyOpacity: () => 100,
});

// buildVisual() merges its template data with $.extend.
global.$ = Object.assign(() => makeFakeSet(true), {
    extend: (target, ...sources) => Object.assign(target, ...sources),
});

/**
 * An EnemyVisual whose circle menu was open when the rebuild started. Everything buildVisual() does
 * beyond deciding whether to put that menu back - resolving jQuery selectors, sizing the icon,
 * creating modifiers - is stubbed out on the instance.
 */
function makeBuildVisualContext(activeMapState) {
    const initCalls = [];

    const self = Object.create(EnemyVisual.prototype);
    self._highlighted = false;
    self._modifiers = [];
    self.enemy = {
        id: 42,
        is_mdt: false,
        getKillZone: () => null,
        getOverpulledKillZone: () => null,
        getStateOverlay: () => null,
        isImportant: () => false,
        isDeletable: () => false,
        isSelectable: () => false,
        isEditable: () => false,
    };
    self.layer = {
        setIcon: () => {
        },
    };
    self.mainVisual = {
        _getTemplateData: () => ({}),
        getSize: () => ({iconSize: [30, 30]}),
    };
    self.map = {
        getMapState: () => activeMapState,
        mapObjectGroupManager: fakeMapObjectGroupManager(() => ({isMapObjectVisible: () => true})),
    };
    self.signal = () => {
    };

    // The menu was open: report it as cleaned up, then record whether it is put back.
    self._cleanupCircleMenu = () => true;
    self._initCircleMenu = (fadeIn) => initCalls.push(fadeIn);
    self._createModifiers = () => [];
    self.refreshJQuerySelectors = () => {
    };
    self.refreshSize = () => {
    };

    return {self, initCalls};
}

describe('EnemyVisual#buildVisual circle menu re-open (#3723)', () => {
    test('buildVisual_givenNoMapState_reopensTheCircleMenu', () => {
        // Arrange: the rebuild came from something that leaves no map state behind (a killzone
        // attach, an enemy being marked obsolete)
        const {self, initCalls} = makeBuildVisualContext(null);

        // Act
        EnemyVisual.prototype.buildVisual.call(self);

        // Assert: back on screen, without fading in a second time
        expect(initCalls).toEqual([false]);
    });

    test('buildVisual_givenTheUserStartedAnotherMapState_leavesTheCircleMenuClosed', () => {
        // Arrange: the menu was open when the user hit "Edit", which rebuilds every enemy visual
        const {self, initCalls} = makeBuildVisualContext(new global.EditMapState());

        // Act
        EnemyVisual.prototype.buildVisual.call(self);

        // Assert: re-opening would have replaced EditMapState with a RaidMarkerSelectMapState
        expect(initCalls).toEqual([]);
    });

    test('buildVisual_givenAPullIsBeingBuilt_leavesTheCircleMenuClosed', () => {
        // Arrange: the most common way to get here - attaching the enemy to a killzone rebuilds its
        // visual while the enemy selection for that pull is still running
        const {self, initCalls} = makeBuildVisualContext(new global.EnemySelection());

        // Act
        EnemyVisual.prototype.buildVisual.call(self);

        // Assert
        expect(initCalls).toEqual([]);
    });

    test('buildVisual_givenReopeningIsNotWanted_leavesTheCircleMenuClosed', () => {
        // Arrange: assigning a raid marker rebuilds the visual with the menu deliberately closed
        const {self, initCalls} = makeBuildVisualContext(null);

        // Act
        EnemyVisual.prototype.buildVisual.call(self, false);

        // Assert
        expect(initCalls).toEqual([]);
    });

    test('_canReopenCircleMenu_givenOurOwnMapState_returnsTrue', () => {
        // Arrange: a cleanup that ran while the menu's own state was active leaves it in place, so
        // the re-open has to accept it too
        const self = Object.create(EnemyVisual.prototype);
        self.map = {getMapState: () => makeMapState(RaidMarkerSelectMapState)};

        // Act & Assert
        expect(EnemyVisual.prototype._canReopenCircleMenu.call(self)).toBe(true);
    });
});

// ---------------------------------------------------------------------------
// The hidden branch of the shown/hidden handler is what makes the cleanup happen on a floor switch at
// all. It is wired up in the constructor, so covering it means running that constructor (#3723).
// ---------------------------------------------------------------------------

/**
 * A real EnemyVisual, with setVisualType() - the one part of the constructor that needs the whole
 * EnemyVisualMain* hierarchy - stubbed out. Also returns the callbacks it registered on the enemy.
 */
function makeVisual() {
    const handlers = {};

    const enemy = Object.assign(Object.create(Enemy.prototype), {
        id: 42,
        shouldBeVisible: () => true,
        isVisible: () => false,
        register: (events, context, callback) => {
            for (const event of [].concat(events)) {
                handlers[event] = callback;
            }
        },
        unregister: () => {
        },
    });
    const map = Object.assign(Object.create(DungeonMap.prototype), {
        getMapState: () => null,
        register: () => {
        },
        unregister: () => {
        },
    });

    vi.spyOn(EnemyVisual.prototype, 'setVisualType').mockImplementation(() => {
    });

    const visual = new EnemyVisual(map, enemy, new L.Layer());

    return {visual, handlers};
}

describe('EnemyVisual shown/hidden handling (#3723)', () => {
    test('constructor_givenTheEnemyIsHidden_cleansUpTheCircleMenuWithoutFadingOut', () => {
        // Arrange
        const {visual, handlers} = makeVisual();
        const cleanupCalls = [];
        visual._cleanupCircleMenu = (fadeOut) => cleanupCalls.push(fadeOut);

        // Act: a floor switch hides every enemy on the old floor, destroying the radial's DOM
        handlers.hidden({data: {visible: false}});

        // Assert: nothing is left to animate out, and the cleanup must not be skipped - it is the
        // only thing that can end a RaidMarkerSelectMapState
        expect(cleanupCalls).toEqual([false]);
    });

    test('constructor_givenTheEnemyIsShownWithoutAVisual_buildsItInsteadOfCleaningUp', () => {
        // Arrange
        const {visual, handlers} = makeVisual();
        const cleanupCalls = [];
        let buildCalls = 0;
        visual._cleanupCircleMenu = (fadeOut) => cleanupCalls.push(fadeOut);
        visual.buildVisual = () => buildCalls++;

        // Act
        handlers.shown({data: {visible: true}});

        // Assert
        expect(buildCalls).toBe(1);
        expect(cleanupCalls).toEqual([]);
    });

    test('cleanup_givenAnOpenCircleMenu_cleansItUpWithoutFadingOut', () => {
        // Arrange
        const {visual} = makeVisual();
        const cleanupCalls = [];
        visual._cleanupCircleMenu = (fadeOut) => cleanupCalls.push(fadeOut);

        // Act: the visual is being discarded (a layer swap, the map being torn down)
        visual.cleanup();

        // Assert: a queued cleanup would call setMapState(null) 500ms later on behalf of a visual
        // that no longer exists - and it has already unregistered from map:mapstatechanged by then
        expect(cleanupCalls).toEqual([false]);
    });
});

describe('EnemyVisual#_createModifiers', () => {
    beforeEach(() => {
        global.EnemyVisualModifierRaidMarker = class {
            constructor(enemyvisual, index) {
                this.name = 'raidmarker';
                this.index = index;
            }
        };
        global.EnemyVisualModifierTruesight = class {
            constructor(enemyvisual, index) {
                this.name = 'truesight';
                this.index = index;
            }
        };
        global.EnemyVisualModifierTeeming = class {
            constructor(enemyvisual, index) {
                this.name = 'teeming';
                this.index = index;
            }
        };
    });

    test('_createModifiers_givenEliteNpcWithTruesight_createsTruesightModifierOnly', () => {
        // Arrange
        const self = {
            enemy: {
                raid_marker_key: '',
                teeming: 'hidden',
                npc: {classification_id: 2, truesight: true},
            },
        };

        // Act
        const modifiers = EnemyVisual.prototype._createModifiers.call(self);

        // Assert
        expect(modifiers.map(modifier => modifier.name)).toEqual(['truesight']);
    });

    test('_createModifiers_givenNormalNpcWithoutTruesight_createsNoModifiers', () => {
        // Arrange
        const self = {
            enemy: {
                raid_marker_key: '',
                teeming: 'hidden',
                npc: {classification_id: 1, truesight: false},
            },
        };

        // Act
        const modifiers = EnemyVisual.prototype._createModifiers.call(self);

        // Assert
        expect(modifiers).toEqual([]);
    });

    test('_createModifiers_givenNullNpc_createsNoTruesightModifier', () => {
        // Arrange
        const self = {
            enemy: {
                raid_marker_key: 'skull',
                teeming: 'hidden',
                npc: null,
            },
        };

        // Act
        const modifiers = EnemyVisual.prototype._createModifiers.call(self);

        // Assert
        expect(modifiers.map(modifier => modifier.name)).toEqual(['raidmarker']);
    });

    test('_createModifiers_givenRaidMarkerTruesightAndVisibleTeeming_createsAllThreeAtTheirOwnIndex', () => {
        // Arrange
        const self = {
            enemy: {
                raid_marker_key: 'skull',
                teeming: 'visible',
                npc: {classification_id: 1, truesight: true},
            },
        };

        // Act
        const modifiers = EnemyVisual.prototype._createModifiers.call(self);

        // Assert
        expect(modifiers.map(modifier => [modifier.name, modifier.index])).toEqual([
            ['raidmarker', 0],
            ['truesight', 2],
            ['teeming', 4],
        ]);
    });

    test('_createModifiers_givenNoRaidMarkerKey_createsNoRaidMarkerModifier', () => {
        // Arrange
        const self = {
            enemy: {
                raid_marker_key: null,
                teeming: 'visible',
                npc: null,
            },
        };

        // Act
        const modifiers = EnemyVisual.prototype._createModifiers.call(self);

        // Assert
        expect(modifiers.map(modifier => modifier.name)).toEqual(['teeming']);
    });
});

// ---------------------------------------------------------------------------
// The route overlay ring: which routes on the map pull the enemy comes from the map's RouteOverlayManager, never
// from the enemy's own pull.
// ---------------------------------------------------------------------------

describe('EnemyVisual route overlay ring', () => {
    let originalTemplate = null;
    let originalGetState = null;
    let templateData = null;

    /**
     * @param {String[]} ringColors The colours of the arcs the manager returns for enemy 42, at full strength
     * @param {Object|null} killZone
     * @returns {Object}
     */
    function makeRingContext(ringColors, killZone = null) {
        return makeRingArcsContext(ringColors.map(color => ({color: color, opacity: 1})), killZone);
    }

    /**
     * @param {RouteOverlayRingArc[]} ringArcs What the manager returns for enemy 42
     * @param {Object|null} killZone
     * @returns {Object}
     */
    function makeRingArcsContext(ringArcs, killZone = null) {
        const {self} = makeBuildVisualContext(null);
        self.enemy.getKillZone = () => killZone;
        self.enemy.getOverpulledKillZoneId = () => null;
        self.isHighlighted = () => false;
        self.map.routeOverlayManager = {
            getEnemyRingArcs: (enemyId) => enemyId === 42 ? ringArcs : [],
        };

        return self;
    }

    beforeEach(() => {
        c.map.routeOverlay = {ringWidth: 3};
        originalTemplate = Handlebars.templates.map_enemy_visual_template;
        Handlebars.templates.map_enemy_visual_template = (data) => {
            templateData = data;

            return '<div></div>';
        };
        originalGetState = global.getState;
        global.getState = () => ({
            ...originalGetState(),
            getMapZoomLevel: () => 4,
            hasEnemyAggressivenessBorder: () => false,
        });
        templateData = null;
    });

    afterEach(() => {
        Handlebars.templates.map_enemy_visual_template = originalTemplate;
        global.getState = originalGetState;
        delete c.map.routeOverlay;
    });

    test('buildVisual_givenRoutesPullingTheEnemy_drawsTheRingAtFullOpacityWithoutFading', () => {
        // Arrange
        const self = makeRingContext(['#56B4E9', '#F0E442']);

        // Act
        EnemyVisual.prototype.buildVisual.call(self);

        // Assert
        expect(templateData.route_overlay_ring_style).toBe('--route-overlay-ring-width: 3px; background: conic-gradient(#56B4E9 0deg 180deg, #F0E442 180deg 360deg);');
        expect(templateData.root_classes).not.toContain('map_enemy_visual_fade');
        expect(templateData.root_style).toBe('opacity: 100%');
        expect(self._hasRouteOverlayRing).toBe(true);
    });

    test('buildVisual_givenAnotherRouteEmphasised_drawsItsArcDimmed', () => {
        // Arrange
        const self = makeRingArcsContext([{color: '#56B4E9', opacity: 1}, {color: '#F0E442', opacity: 0.25}]);

        // Act
        EnemyVisual.prototype.buildVisual.call(self);

        // Assert
        expect(templateData.route_overlay_ring_style).toBe('--route-overlay-ring-width: 3px; background: conic-gradient(#56B4E9 0deg 180deg, color-mix(in srgb, #F0E442 25%, transparent) 180deg 360deg);');
    });

    test('buildVisual_givenAnEnemyEveryRoutePullsWhileShowingDifferences_ringsItNeutralWithoutFading', () => {
        // Arrange
        const self = makeRingArcsContext([{color: '#A0A5AD', opacity: 1}]);

        // Act
        EnemyVisual.prototype.buildVisual.call(self);

        // Assert
        expect(templateData.route_overlay_ring_style).toBe('--route-overlay-ring-width: 3px; background: conic-gradient(#A0A5AD 0deg 360deg);');
        expect(templateData.root_classes).not.toContain('map_enemy_visual_fade');
    });

    test('buildVisual_givenNoRoutePullingTheEnemy_fadesItWithoutRing', () => {
        // Arrange
        const self = makeRingContext([]);

        // Act
        EnemyVisual.prototype.buildVisual.call(self);

        // Assert
        expect(templateData.route_overlay_ring_style).toBeUndefined();
        expect(templateData.root_classes).toContain('map_enemy_visual_fade');
        expect(templateData.root_style).toBe('opacity: 50%');
        expect(self._hasRouteOverlayRing).toBe(false);
    });

    test('buildVisual_givenNoRouteOverlayManager_drawsNoRing', () => {
        // Arrange
        const self = makeRingContext(['#56B4E9']);
        delete self.map.routeOverlayManager;

        // Act
        EnemyVisual.prototype.buildVisual.call(self);

        // Assert
        expect(templateData.route_overlay_ring_style).toBeUndefined();
    });

    test('buildVisual_givenTheEnemyInOneOfTheMapsOwnPulls_keepsThePullBorderAndAddsTheRing', () => {
        // Arrange
        const killZone = Object.create(KillZone.prototype);
        killZone.color = '#ff0000';
        const self = makeRingContext(['#56B4E9'], killZone);

        // Act
        EnemyVisual.prototype.buildVisual.call(self);

        // Assert
        expect(templateData.outer_border).toBe('4px solid #ff0000');
        expect(templateData.route_overlay_ring_style).toBe(RouteOverlayRing.getDomStyle([{color: '#56B4E9', opacity: 1}], 3));
    });

    /**
     * @param {Boolean} inPull
     * @returns {{self: Object, outer: HTMLElement, ring: HTMLElement}} A built visual whose refreshSize() is real
     */
    function makeSizedContext(inPull) {
        const self = makeRingContext(['#56B4E9'], inPull ? Object.create(KillZone.prototype) : null);
        self.refreshSize = EnemyVisual.prototype.refreshSize;
        self.getCanvasPath = () => null;
        self._refreshModifierVisibility = () => {
        };
        self.mainVisual.refreshSize = () => {
        };
        self.map.leafletMap = {latLngToLayerPoint: () => ({x: 0, y: 0})};
        self.layer.getLatLng = () => null;
        self._hasRouteOverlayRing = true;

        const outer = document.createElement('div');
        const ring = document.createElement('div');
        ring.className = 'route_overlay_ring';
        outer.appendChild(ring);
        self._$mainVisual = [document.createElement('div')];
        self._$mainVisualOuter = [outer];
        self._$mainVisualInner = [document.createElement('div')];

        return {self, outer, ring};
    }

    test('refreshSize_givenARingedEnemyInAPull_putsTheRingOutsideThePullBorder', () => {
        // Arrange
        const {self, outer, ring} = makeSizedContext(true);

        // Act
        EnemyVisual.prototype.refreshSize.call(self, false);

        // Assert
        expect(outer.style.borderWidth).toBe('4px');
        expect(ring.style.inset).toBe('-7px');
    });

    test('refreshSize_givenARingedEnemyOutsideAPull_putsTheRingOutsideItsThinBorder', () => {
        // Arrange
        const {self, outer, ring} = makeSizedContext(false);

        // Act
        EnemyVisual.prototype.refreshSize.call(self, false);

        // Assert
        expect(outer.style.borderWidth).toBe('1px');
        expect(ring.style.inset).toBe('-4px');
    });

    test('refreshRouteOverlayRing_givenTheEnemyOnTheMap_rebuildsTheVisual', () => {
        // Arrange
        let built = 0;
        const self = {
            enemy: {id: 42},
            map: {mapObjectGroupManager: fakeMapObjectGroupManager(() => ({isMapObjectVisible: () => true}))},
            buildVisual: () => built++,
            _forceBuildVisualOnShow: false,
        };

        // Act
        EnemyVisual.prototype.refreshRouteOverlayRing.call(self);

        // Assert
        expect(built).toBe(1);
        expect(self._forceBuildVisualOnShow).toBe(false);
    });

    test('refreshRouteOverlayRing_givenTheEnemyOffTheMap_rebuildsItWhenShown', () => {
        // Arrange
        let built = 0;
        const self = {
            enemy: {id: 42},
            map: {mapObjectGroupManager: fakeMapObjectGroupManager(() => ({isMapObjectVisible: () => false}))},
            buildVisual: () => built++,
            _forceBuildVisualOnShow: false,
        };

        // Act
        EnemyVisual.prototype.refreshRouteOverlayRing.call(self);

        // Assert
        expect(built).toBe(0);
        expect(self._forceBuildVisualOnShow).toBe(true);
    });
});
