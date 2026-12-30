import {fakeMapObjectGroupManager} from '#test/fixtures/mapObjectGroupManager';
import {c, MAP_OBJECT_GROUP_ENEMY, MAP_OBJECT_GROUP_KILLZONE, NUMBER_STYLE_PERCENTAGE} from '../constants.ts';
import {DungeonMap} from '../dungeonmap.ts';
import {KillZoneVisual} from '../killzonevisuals/killzonevisual.ts';
import {MapContextLiveSession} from '../mapcontext/mapcontextlivesession.ts';
import {Signalable} from '../signalable.ts';
import {Enemy} from './enemy.ts';
import {KillZone} from './killzone.ts';

const {signalsOf} = require('../../test/signals');
// ---------------------------------------------------------------------------
// KillZone is built through its real constructor chain on a bare DungeonMap whose mapObjectGroupManager resolves
// fake enemy collaborators. Every signal a kill zone sends is recorded on its `_sentSignals` before it is sent, so
// tests can assert on them. Heavy, Leaflet-coupled methods (e.g. `redrawConnectionsToEnemies`) are replaced on the
// instance with `vi.fn()` to isolate the unit under test.
// ---------------------------------------------------------------------------

// Collaborator classes the covered methods only reference through `instanceof`.
global.EnemySelection = class EnemySelection {
    static SIGNALS = signalsOf('EnemySelection');

    constructor(mapObject = null) {
        this._mapObject = mapObject;
    }

    getMapObject() {
        return this._mapObject;
    }

    register() {}

    unregister() {}
};

// getState() is called from the constructor; provide a fake that satisfies the event registrations it performs. The
// map context keeps the handler registered last per event, so a test can fire the one of the kill zone it just built.
const fakeMapContext = {
    handlers: {},
    register(name, listener, fn) {
        this.handlers[name] = fn;
    },
    unregister: () => {},
};
let currentMapContext = fakeMapContext;
let currentMapZoomLevel = 1;
const fakeState = {
    register: () => {},
    unregister: () => {},
    getMapContext: () => currentMapContext,
    getMapZoomLevel: () => currentMapZoomLevel,
};
let originalGetState;
const originalSignal = Signalable.prototype.signal;

// Lodash for the spell comparison.
global._ = require('lodash');

// cleanup() iterates the enemy group's objects via `$.each`; the shared setup's `$` stub does not define it.
global.$.each = (obj, callback) => {
    Object.keys(obj ?? {}).forEach((key) => callback(key, obj[key]));
};

beforeEach(() => {
    originalGetState = global.getState;
    global.getState = () => fakeState;
    // The zoom level at which pulls show their percentage
    vi.spyOn(c.map.killzone, 'getCurrentFloorPercentageDisplayZoom').mockReturnValue(3);
    vi.spyOn(Signalable.prototype, 'signal').mockImplementation(function (name, data) {
        if (this instanceof KillZone) {
            (this._sentSignals ??= []).push({event: name, data: data});
        }

        return originalSignal.call(this, name, data);
    });
});

afterEach(() => {
    global.getState = originalGetState;
    vi.restoreAllMocks();
});

/**
 * A fake enemy collaborator. Tracks its assigned kill zone and answers the classification
 * questions KillZone asks with defaults for an enemy with no special classification (not
 * awakened or linked to the last boss).
 */
function makeFakeEnemy(id) {
    // KillZone._enemySelected() asserts `enemy instanceof Enemy`, so build off that prototype.
    return Object.assign(Object.create(Enemy.prototype), {
        id,
        enemy_pack_id: null,
        _killZone: null,
        setKillZone(killZone) {
            this._killZone = killZone;
        },
        getKillZone() {
            return this._killZone;
        },
        register() {},
        unregister() {},
        isAwakenedNpc: () => false,
        isLinkedToLastBoss: () => false,
        isObsolete: () => false,
        getEnemyForces: () => 10,
        getPackBuddies: () => [],
    });
}

/**
 * Builds a pack of fake enemies that all know each other as pack buddies.
 *
 * @param {Number} packId
 * @param {Number[]} ids
 * @returns {Object[]}
 */
function makeFakeEnemyPack(packId, ids) {
    const pack = ids.map((id) => {
        const enemy = makeFakeEnemy(id);
        enemy.enemy_pack_id = packId;
        return enemy;
    });

    // getPackBuddies() is pushed onto by _enemySelected(), so hand out a fresh array each call.
    pack.forEach((enemy) => {
        enemy.getPackBuddies = () => pack.filter((buddy) => buddy !== enemy);
    });

    return pack;
}

/**
 * @param {Object} enemy
 * @param {Object} [context]
 * @returns {Object}
 */
function enemySelectedEvent(enemy, context = {}) {
    return {data: {enemy: enemy, ignorePackBuddies: false}, context: context};
}

/**
 * A fake DungeonMap exposing only what KillZone touches: an event bus and a
 * mapObjectGroupManager whose enemy group resolves the provided enemies by id.
 *
 * @param {Object} enemiesById
 * @param {Object} [options]
 * @param {boolean} [options.hideKillZoneGroup] Mirrors MapObjectGroupManager.getByName()
 *   returning `null` for a group a page hides via its `hiddenMapObjectGroups` option - e.g.
 *   Explore mode hiding the 'killzone' group.
 */
function makeFakeMap(enemiesById = {}, options = {}) {
    const enemyGroup = {
        register: () => {},
        unregister: () => {},
        findMapObjectById: (id) => enemiesById[id] ?? null,
        setMapObjectVisibility: () => {},
        objects: {},
    };
    const genericGroup = {
        register: () => {},
        unregister: () => {},
        signal: options.signal ?? (() => {}),
        findMapObjectById: () => null,
    };

    return Object.assign(Object.create(DungeonMap.prototype), {
        options: {edit: false, noUI: true, factions: [], teemingOptions: []},
        register: () => {},
        unregister: () => {},
        mapObjectGroupManager: fakeMapObjectGroupManager((name) => {
            if (name === MAP_OBJECT_GROUP_ENEMY) {
                return enemyGroup;
            }
            if (name === MAP_OBJECT_GROUP_KILLZONE && options.hideKillZoneGroup) {
                return null;
            }
            return genericGroup;
        }),
    });
}

const emittedSignalsOf = (killZone, event) => (killZone._sentSignals ?? []).filter((signal) => signal.event === event);

describe('KillZone constructor', () => {
    it('constructor_givenAMap_drawsThroughAKillZoneVisualOwnedByThePull', () => {
        // Act
        const killZone = new KillZone(makeFakeMap(), null);

        // Assert
        expect(killZone.visual).toBeInstanceOf(KillZoneVisual);
        expect(killZone.visual.owner).toBe(killZone);
    });

    it('initializes the documented defaults without wiring a real map', () => {
        const killZone = new KillZone(makeFakeMap(), null);

        expect(killZone.id).toBe(0);
        expect(killZone.label).toBe('KillZone');
        expect(killZone.enemies).toEqual([]);
        expect(killZone.spellIds).toEqual([]);
    });

    // Regression test for the Explore-mode "killZoneMapObjectGroup.register is not a
    // function" crash: EditKillZoneEnemySelection.isEnemySelectable() builds a throwaway
    // KillZone on every enemy click, even on pages (like Explore) whose hiddenMapObjectGroups
    // option means no KillZoneMapObjectGroup was ever instantiated.
    it('does not throw when the killzone map object group is hidden for the current page', () => {
        expect(() => new KillZone(makeFakeMap({}, {hideKillZoneGroup: true}), null)).not.toThrow();
    });
});

describe('KillZone._addEnemy', () => {
    it('adds the enemy id, attaches the kill zone and signals once', () => {
        const killZone = new KillZone(makeFakeMap(), null);
        const enemy = makeFakeEnemy(42);
        killZone._sentSignals = [];

        killZone._addEnemy(enemy);

        expect(killZone.enemies).toEqual([42]);
        expect(enemy.getKillZone()).toBe(killZone);
        expect(emittedSignalsOf(killZone, 'killzone:enemyadded')).toHaveLength(1);
    });

    it('does not add the same enemy twice nor signal again', () => {
        const killZone = new KillZone(makeFakeMap(), null);
        const enemy = makeFakeEnemy(42);
        killZone._sentSignals = [];

        killZone._addEnemy(enemy);
        killZone._addEnemy(enemy);

        expect(killZone.enemies).toEqual([42]);
        expect(emittedSignalsOf(killZone, 'killzone:enemyadded')).toHaveLength(1);
    });
});

describe('KillZone._removeEnemy', () => {
    it('removes the enemy id, detaches it and signals removal', () => {
        const enemy = makeFakeEnemy(42);
        const killZone = new KillZone(makeFakeMap({42: enemy}), null);
        killZone._addEnemy(enemy);
        killZone._sentSignals = [];

        killZone._removeEnemy(enemy);

        expect(killZone.enemies).toEqual([]);
        expect(enemy.getKillZone()).toBeNull();
        expect(emittedSignalsOf(killZone, 'killzone:enemyremoved')).toHaveLength(1);
    });

    it('does nothing when the enemy is not part of the kill zone', () => {
        const enemy = makeFakeEnemy(42);
        const killZone = new KillZone(makeFakeMap({42: enemy}), null);
        killZone._sentSignals = [];

        killZone._removeEnemy(enemy);

        expect(killZone.enemies).toEqual([]);
        expect(emittedSignalsOf(killZone, 'killzone:enemyremoved')).toHaveLength(0);
    });
});

describe('KillZone._getAttributes', () => {
    it('appends the kill-zone specific attributes onto the base attributes', () => {
        const killZone = new KillZone(makeFakeMap(), null);

        const names = killZone._getAttributes(true).map((attribute) => attribute.name);

        expect(names).toEqual(expect.arrayContaining([
            'floor_id', 'color', 'description', 'lat', 'lng', 'index', 'enemies', 'spells', 'killzone_paths',
        ]));
    });

    it('returns the cached attributes on a subsequent unforced call', () => {
        const killZone = new KillZone(makeFakeMap(), null);

        const first = killZone._getAttributes(true);
        const second = killZone._getAttributes(false);

        expect(second).toBe(first);
    });
});

describe('KillZone.onSaveSuccess', () => {
    it('emits killzone:changed carrying the saved enemy forces', () => {
        const killZone = new KillZone(makeFakeMap(), null);
        // Isolate from the heavy, Leaflet-coupled redraw.
        killZone.redrawConnectionsToEnemies = vi.fn();
        killZone._sentSignals = [];

        killZone.onSaveSuccess({enemy_forces: 123}, true);

        const changed = emittedSignalsOf(killZone, 'killzone:changed');
        expect(changed).toHaveLength(1);
        expect(changed[0].data).toEqual({enemy_forces: 123, mass_save: true});
        expect(killZone.redrawConnectionsToEnemies).toHaveBeenCalledOnce();
    });
});

describe('KillZone.removeKillArea', () => {
    it('unsets the layer through the killzone group, clears the floor and saves', () => {
        const killZoneGroup = {register: () => {}, unregister: () => {}, setLayerToMapObject: vi.fn()};
        const map = makeFakeMap();
        map.mapObjectGroupManager = fakeMapObjectGroupManager(
            (name) => name === MAP_OBJECT_GROUP_KILLZONE ? killZoneGroup : null,
        );
        const killZone = new KillZone(map, null);
        killZone.floor_id = 12;
        killZone.redrawConnectionsToEnemies = vi.fn();
        killZone.save = vi.fn();

        killZone.removeKillArea();

        expect(killZoneGroup.setLayerToMapObject).toHaveBeenCalledExactlyOnceWith(null, killZone);
        expect(killZone.floor_id).toBeNull();
        expect(killZone.redrawConnectionsToEnemies).toHaveBeenCalledOnce();
        expect(killZone.save).toHaveBeenCalledOnce();
    });
});

describe('KillZone.cleanup', () => {
    // Regression test: EditKillZoneEnemySelection.isEnemySelectable() always calls
    // cleanup() on its throwaway KillZone, including on pages where the killzone map
    // object group was never instantiated (see the constructor test above).
    it('does not throw when the killzone map object group is hidden for the current page', () => {
        const killZone = new KillZone(makeFakeMap({}, {hideKillZoneGroup: true}), null);

        expect(() => killZone.cleanup()).not.toThrow();
    });
});

describe('KillZone.toString', () => {
    it('describes itself by its pull index', () => {
        const killZone = new KillZone(makeFakeMap(), null);
        killZone.setIndex(7);

        expect(killZone.toString()).toBe('Pull 7');
    });
});

describe('KillZone._mapStateChanged', () => {
    /**
     * @param {KillZone} killZone
     * @param {?Object} previousMapState
     * @param {?Object} newMapState
     */
    const fireMapStateChanged = (killZone, previousMapState, newMapState) => killZone._mapStateChanged({
        data: {previousMapState: previousMapState, newMapState: newMapState},
    });

    /**
     * @param {Number} id
     * @returns {KillZone}
     */
    function makeSelectableKillZone(id) {
        const killZone = new KillZone(makeFakeMap(), null);
        killZone.id = id;
        // Isolate from the heavy, Leaflet-coupled redraw - the redraw is what is being counted.
        killZone.redrawConnectionsToEnemies = vi.fn();

        return killZone;
    }

    it('redraws when this kill zone becomes the selected one', () => {
        const killZone = makeSelectableKillZone(5);

        fireMapStateChanged(killZone, null, new EnemySelection({id: 5}));

        expect(killZone.redrawConnectionsToEnemies).toHaveBeenCalledOnce();
    });

    it('redraws when this kill zone stops being the selected one', () => {
        const killZone = makeSelectableKillZone(5);

        fireMapStateChanged(killZone, new EnemySelection({id: 5}), null);

        expect(killZone.redrawConnectionsToEnemies).toHaveBeenCalledOnce();
    });

    // The regression this pins (#4589): every pull redrew its enemy hull on every map state change,
    // three addLayer plus up to three removeLayer calls each, for a visually identical result.
    it('does not redraw when another kill zone is the target of the selection', () => {
        const killZone = makeSelectableKillZone(5);

        fireMapStateChanged(killZone, new EnemySelection({id: 6}), new EnemySelection({id: 7}));

        expect(killZone.redrawConnectionsToEnemies).not.toHaveBeenCalled();
    });

    it('does not redraw when neither map state is an enemy selection', () => {
        const killZone = makeSelectableKillZone(5);

        fireMapStateChanged(killZone, null, {});

        expect(killZone.redrawConnectionsToEnemies).not.toHaveBeenCalled();
    });
});

describe('KillZone._enemySelected', () => {
    /**
     * @param {Object[]} enemies
     * @returns {KillZone}
     */
    function makeSavedKillZone(enemies) {
        const enemiesById = {};
        enemies.forEach((enemy) => (enemiesById[enemy.id] = enemy));

        const killZone = new KillZone(makeFakeMap(enemiesById), null);
        killZone.id = 5;
        killZone.redrawConnectionsToEnemies = vi.fn();
        killZone._sentSignals = [];

        return killZone;
    }

    // The regression this pins (#4590): each pack buddy emitted its own killzone:enemyadded, and every
    // one of those fans out to a killzone:changed that rebinds tooltips and updates every sidebar row.
    it('collapses a pack add into a single killzone:enemieschanged signal', () => {
        const pack = makeFakeEnemyPack(7, [1, 2, 3]);
        const killZone = makeSavedKillZone(pack);

        killZone._enemySelected(enemySelectedEvent(pack[0]));

        // _enemySelected() walks the pack buddies before the clicked enemy itself.
        expect(killZone.enemies).toEqual([2, 3, 1]);
        expect(emittedSignalsOf(killZone, 'killzone:enemyadded')).toHaveLength(0);

        const changed = emittedSignalsOf(killZone, 'killzone:enemieschanged');
        expect(changed).toHaveLength(1);
        expect(changed[0].data).toEqual({previousForces: 0, newForces: 30});
    });

    it('collapses a pack removal into a single killzone:enemieschanged signal', () => {
        const pack = makeFakeEnemyPack(7, [1, 2, 3]);
        const killZone = makeSavedKillZone(pack);
        pack.forEach((enemy) => killZone._addEnemy(enemy));
        killZone._sentSignals = [];

        killZone._enemySelected(enemySelectedEvent(pack[0]));

        expect(killZone.enemies).toEqual([]);
        expect(emittedSignalsOf(killZone, 'killzone:enemyremoved')).toHaveLength(0);

        const changed = emittedSignalsOf(killZone, 'killzone:enemieschanged');
        expect(changed).toHaveLength(1);
        expect(changed[0].data).toEqual({previousForces: 30, newForces: 0});
    });

    it('still signals per enemy when the enemy is not part of a pack', () => {
        const enemy = makeFakeEnemy(1);
        enemy.enemy_pack_id = 0;
        const killZone = makeSavedKillZone([enemy]);

        killZone._enemySelected(enemySelectedEvent(enemy));

        expect(emittedSignalsOf(killZone, 'killzone:enemyadded')).toHaveLength(1);
        expect(emittedSignalsOf(killZone, 'killzone:enemieschanged')).toHaveLength(0);
    });
});

describe('KillZone._enemySelected guards', () => {
    /**
     * @param {Object[]} enemies
     * @returns {KillZone}
     */
    function makeKillZone(enemies) {
        const enemiesById = {};
        enemies.forEach((enemy) => (enemiesById[enemy.id] = enemy));

        const killZone = new KillZone(makeFakeMap(enemiesById), null);
        killZone.id = 5;
        killZone.redrawConnectionsToEnemies = vi.fn();
        killZone._sentSignals = [];

        return killZone;
    }

    it('ignores the selection while the kill zone is not saved yet', () => {
        const enemy = makeFakeEnemy(1);
        enemy.enemy_pack_id = 0;
        const killZone = makeKillZone([enemy]);
        killZone.id = 0;
        const consoleWarn = vi.spyOn(console, 'warn').mockImplementation(() => {});

        killZone._enemySelected(enemySelectedEvent(enemy));

        expect(killZone.enemies).toEqual([]);
        expect(killZone.redrawConnectionsToEnemies).not.toHaveBeenCalled();
        expect(consoleWarn).toHaveBeenCalledTimes(1);
    });

    it('adds only the clicked enemy when asked to ignore its pack buddies', () => {
        const pack = makeFakeEnemyPack(7, [1, 2, 3]);
        const killZone = makeKillZone(pack);

        killZone._enemySelected({data: {enemy: pack[0], ignorePackBuddies: true}, context: {}});

        expect(killZone.enemies).toEqual([1]);
    });

    it('redraws the pull the enemy was taken from', () => {
        const enemy = makeFakeEnemy(1);
        enemy.enemy_pack_id = 0;
        const previousKillZone = {id: 9, redrawConnectionsToEnemies: vi.fn()};
        enemy.setKillZone(previousKillZone);
        const killZone = makeKillZone([enemy]);

        killZone._enemySelected(enemySelectedEvent(enemy));

        expect(killZone.enemies).toEqual([1]);
        expect(killZone.redrawConnectionsToEnemies).toHaveBeenCalledOnce();
        expect(previousKillZone.redrawConnectionsToEnemies).toHaveBeenCalledOnce();
    });
});

describe('KillZone._mapStateChanged listener wiring', () => {
    afterEach(() => {
        currentMapContext = fakeMapContext;
    });

    /**
     * @param {boolean} edit
     * @returns {{killZone: KillZone, selection: EnemySelection}}
     */
    function makeKillZoneAndItsSelection(edit) {
        const killZone = new KillZone(makeFakeMap(), null);
        killZone.id = 5;
        killZone.map.options.edit = edit;
        killZone.redrawConnectionsToEnemies = vi.fn();
        const selection = new EnemySelection({id: 5});
        vi.spyOn(selection, 'register');
        vi.spyOn(selection, 'unregister');

        return {killZone, selection};
    }

    it('listens to the enemy selection of this kill zone on an editable map', () => {
        const {killZone, selection} = makeKillZoneAndItsSelection(true);

        killZone._mapStateChanged({data: {previousMapState: null, newMapState: selection}});

        expect(selection.register).toHaveBeenCalledWith('enemyselection:enemyselected', killZone, expect.any(Function));
    });

    it('stops listening once the enemy selection of this kill zone ends', () => {
        const {killZone, selection} = makeKillZoneAndItsSelection(true);

        killZone._mapStateChanged({data: {previousMapState: selection, newMapState: null}});

        expect(selection.unregister).toHaveBeenCalledWith('enemyselection:enemyselected', killZone);
        expect(selection.register).not.toHaveBeenCalled();
    });

    it('does not listen to the enemy selection in a live session on a read-only map', () => {
        currentMapContext = Object.assign(Object.create(MapContextLiveSession.prototype), {
            register: () => {},
            unregister: () => {},
        });
        const {killZone, selection} = makeKillZoneAndItsSelection(false);

        killZone._mapStateChanged({data: {previousMapState: null, newMapState: selection}});

        expect(killZone.redrawConnectionsToEnemies).toHaveBeenCalledOnce();
        expect(selection.register).not.toHaveBeenCalled();
    });

    it('does not listen to the enemy selection on a read-only map outside a live session', () => {
        const {killZone, selection} = makeKillZoneAndItsSelection(false);

        killZone._mapStateChanged({data: {previousMapState: null, newMapState: selection}});

        expect(killZone.redrawConnectionsToEnemies).toHaveBeenCalledOnce();
        expect(selection.register).not.toHaveBeenCalled();
    });
});

describe('KillZone remote enemies and spells', () => {
    it('does not reapply the remote enemies when they equal the current ones', () => {
        const killZone = new KillZone(makeFakeMap(), null);
        killZone.enemies = [1, 2];
        killZone.setEnemies = vi.fn();

        killZone._setEnemiesFromRemote([1, 2]);

        expect(killZone.setEnemies).not.toHaveBeenCalled();
    });

    it('skips a remote object that carries no enemies or spells', () => {
        const killZone = new KillZone(makeFakeMap(), null);
        killZone.setEnemies = vi.fn();
        killZone.setSpells = vi.fn();

        expect(() => killZone._setEnemiesFromRemote(undefined)).not.toThrow();
        expect(() => killZone._setSpellsFromRemote(undefined)).not.toThrow();

        expect(killZone.setEnemies).not.toHaveBeenCalled();
        expect(killZone.setSpells).not.toHaveBeenCalled();
    });

    it.each([
        ['another order', [2, 1]],
        ['an extra enemy', [1, 2, 3]],
        ['a missing enemy', [1]],
    ])('applies the remote enemies when they differ by %s', (label, remoteEnemies) => {
        const killZone = new KillZone(makeFakeMap(), null);
        killZone.enemies = [1, 2];
        killZone.setEnemies = vi.fn();

        killZone._setEnemiesFromRemote(remoteEnemies);

        expect(killZone.setEnemies).toHaveBeenCalledWith(remoteEnemies);
    });

    it('does not reapply the remote spells when they hold the same ids in any order', () => {
        const killZone = new KillZone(makeFakeMap(), null);
        killZone.spellIds = [10, 20];
        killZone.setSpells = vi.fn();

        killZone._setSpellsFromRemote([{id: '20'}, {id: '10'}]);

        expect(killZone.setSpells).not.toHaveBeenCalled();
    });

    it('applies the remote spells as numeric ids when they differ', () => {
        const killZone = new KillZone(makeFakeMap(), null);
        killZone.spellIds = [10];
        killZone.setSpells = vi.fn();

        killZone._setSpellsFromRemote([{id: '10'}, {id: '30'}]);

        expect(killZone.setSpells).toHaveBeenCalledWith([10, 30]);
    });
});

describe('KillZone._enemyDetached', () => {
    /**
     * @returns {{killZone: KillZone, enemy: Object}}
     */
    function makeKillZoneWithEnemy() {
        const enemy = makeFakeEnemy(42);
        const killZone = new KillZone(makeFakeMap({42: enemy}), null);
        killZone.id = 5;
        killZone.redrawConnectionsToEnemies = vi.fn();
        killZone._addEnemy(enemy);

        return {killZone, enemy};
    }

    it.each([
        ['no previous kill zone', () => null],
        ['this kill zone as the previous one', () => ({id: 5})],
    ])('removes the enemy given %s', (label, makePrevious) => {
        const {killZone, enemy} = makeKillZoneWithEnemy();

        killZone._enemyDetached({data: {previous: makePrevious()}, context: enemy});

        expect(killZone.enemies).toEqual([]);
        expect(killZone.redrawConnectionsToEnemies).toHaveBeenCalledOnce();
    });

    it('keeps the enemy when it detached from another kill zone', () => {
        const {killZone, enemy} = makeKillZoneWithEnemy();

        killZone._enemyDetached({data: {previous: {id: 6}}, context: enemy});

        expect(killZone.enemies).toEqual([42]);
        expect(killZone.redrawConnectionsToEnemies).not.toHaveBeenCalled();
    });
});

describe('KillZone teeming changes', () => {
    /**
     * @returns {{killZone: KillZone, teemingEnemy: Object, regularEnemy: Object}}
     */
    function makeKillZoneWithTeemingEnemy() {
        const teemingEnemy = Object.assign(makeFakeEnemy(1), {teeming: 'visible'});
        const regularEnemy = Object.assign(makeFakeEnemy(2), {teeming: null});
        const killZone = new KillZone(makeFakeMap({1: teemingEnemy, 2: regularEnemy}), null);
        killZone.id = 5;
        killZone.save = vi.fn();
        killZone.redrawConnectionsToEnemies = vi.fn();
        killZone._addEnemy(teemingEnemy);
        killZone._addEnemy(regularEnemy);

        return {killZone, teemingEnemy, regularEnemy};
    }

    it('drops and saves its teeming-only enemies when teeming is turned off', () => {
        const {killZone, teemingEnemy} = makeKillZoneWithTeemingEnemy();

        fakeMapContext.handlers['teeming:changed']({data: {teeming: false}});

        expect(killZone.enemies).toEqual([2]);
        expect(teemingEnemy.getKillZone()).toBeNull();
        expect(killZone.save).toHaveBeenCalledOnce();
        expect(killZone.redrawConnectionsToEnemies).toHaveBeenCalledOnce();
    });

    it('keeps its enemies and does not save when teeming is turned on', () => {
        const {killZone} = makeKillZoneWithTeemingEnemy();

        fakeMapContext.handlers['teeming:changed']({data: {teeming: true}});

        expect(killZone.enemies).toEqual([1, 2]);
        expect(killZone.save).not.toHaveBeenCalled();
    });
});

describe('KillZone redraws on zoom and number style changes', () => {
    afterEach(() => {
        currentMapZoomLevel = 1;
    });

    /**
     * @param {boolean} visible
     * @returns {KillZone}
     */
    function makeRedrawableKillZone(visible = true) {
        const killZone = new KillZone(makeFakeMap(), null);
        killZone.isVisible = () => visible;
        killZone.redrawConnectionsToEnemies = vi.fn();
        killZone.bindTooltip = vi.fn();

        return killZone;
    }

    it.each([
        ['zooming in onto the percentage zoom level', 2, 3, 1],
        ['zooming out from the percentage zoom level', 3, 2, 1],
        ['zooming in past the percentage zoom level', 3, 4, 0],
        ['zooming in below the percentage zoom level', 1, 2, 0],
    ])('redraws only when %s', (label, previousMapZoomLevel, mapZoomLevel, expectedRedraws) => {
        const killZone = makeRedrawableKillZone();

        killZone._mapZoomLevelChanged({data: {mapZoomLevel: mapZoomLevel, previousMapZoomLevel: previousMapZoomLevel}});

        expect(killZone.redrawConnectionsToEnemies).toHaveBeenCalledTimes(expectedRedraws);
    });

    it('does not redraw an invisible pull when the zoom level crosses the percentage zoom level', () => {
        const killZone = makeRedrawableKillZone(false);

        killZone._mapZoomLevelChanged({data: {mapZoomLevel: 3, previousMapZoomLevel: 2}});

        expect(killZone.redrawConnectionsToEnemies).not.toHaveBeenCalled();
    });

    it.each([
        [true, 1],
        [false, 0],
    ])('redraws on a number style change only when visible (%s)', (visible, expectedRedraws) => {
        const killZone = makeRedrawableKillZone(visible);

        killZone._numberStyleChanged({});

        expect(killZone.redrawConnectionsToEnemies).toHaveBeenCalledTimes(expectedRedraws);
    });

    it.each([
        ['an earlier pull changed while the percentages show', 2, 3, 1],
        ['a later pull changed', 7, 3, 0],
        ['an earlier pull changed while zoomed out too far for percentages', 2, 2, 0],
    ])('rebinds its tooltip only when %s', (label, changedIndex, mapZoomLevel, expectedBinds) => {
        const killZone = makeRedrawableKillZone();
        killZone.index = 5;
        currentMapZoomLevel = mapZoomLevel;

        killZone._onKillZoneChanged({data: {killzone: {index: changedIndex}}});

        expect(killZone.bindTooltip).toHaveBeenCalledTimes(expectedBinds);
    });
});

describe('KillZone._enemySelected - pulls losing pack buddies', () => {
    /**
     * A pack whose enemies, like the real Enemy.setKillZone(), signal killzone:detached to the pull they leave.
     *
     * @param {Number[]} ids
     * @returns {Object[]}
     */
    function makeDetachingEnemyPack(ids) {
        const pack = makeFakeEnemyPack(7, ids);
        pack.forEach((enemy) => {
            const listeners = [];
            enemy.register = (name, listener, fn) => listeners.push({name, listener, fn});
            enemy.unregister = (name, listener) => listeners.splice(0, listeners.length,
                ...listeners.filter((candidate) => !(candidate.name === name && candidate.listener === listener)));
            enemy.setKillZone = function (killZone) {
                const previous = this._killZone;
                this._killZone = killZone;
                if (previous !== null && (killZone === null || previous.id !== killZone.id)) {
                    listeners.filter((listener) => listener.name === 'killzone:detached')
                        .forEach((listener) => listener.fn({context: this, data: {previous: previous}}));
                }
            };
        });

        return pack;
    }

    /**
     * Saved pulls on one map, each holding the given enemies.
     *
     * @param {Object[]} enemies Every enemy on the map.
     * @param {Object<Number, Number[]>} enemyIdsByKillZoneId
     * @param {Object} [mapOptions] See makeFakeMap().
     * @returns {Object<Number, KillZone>}
     */
    function makeSavedKillZones(enemies, enemyIdsByKillZoneId, mapOptions = {}) {
        const enemiesById = {};
        enemies.forEach((enemy) => (enemiesById[enemy.id] = enemy));
        const map = makeFakeMap(enemiesById, mapOptions);

        const killZones = {};
        Object.entries(enemyIdsByKillZoneId).forEach(([id, enemyIds]) => {
            const killZone = new KillZone(map, null);
            killZone.id = Number(id);
            killZone.redrawConnectionsToEnemies = vi.fn();
            enemyIds.forEach((enemyId) => killZone._addEnemy(enemiesById[enemyId]));
            killZone._sentSignals = [];
            killZones[id] = killZone;
        });

        return killZones;
    }

    it('_enemySelected_givenPackTakenFromAnotherPull_signalsTheLosingPullOnce', () => {
        // Arrange
        const pack = makeDetachingEnemyPack([1, 2, 3]);
        const killZones = makeSavedKillZones(pack, {5: [], 6: [1, 2, 3]});

        // Act
        killZones[5]._enemySelected(enemySelectedEvent(pack[0]));

        // Assert
        expect(killZones[6].enemies).toEqual([]);
        expect(emittedSignalsOf(killZones[6], 'killzone:enemyremoved')).toHaveLength(0);
        const changed = emittedSignalsOf(killZones[6], 'killzone:enemieschanged');
        expect(changed).toHaveLength(1);
        expect(changed[0].data).toEqual({previousForces: 30, newForces: 0});
    });

    it.each([
        ['the whole pack', false, {6: [1, 2], 7: [3]}],
        ['one enemy without its pack', true, {6: [1]}],
    ])('_enemySelected_givenEnemiesOfOtherPulls_announcesWhatWasTakenFromWhich (%s)', (label, ignorePackBuddies, expected) => {
        // Arrange
        const signal = vi.fn();
        const pack = makeDetachingEnemyPack([1, 2, 3, 4]);
        const killZones = makeSavedKillZones(pack, {5: [], 6: [1, 2], 7: [3]}, {signal});

        // Act
        killZones[5]._enemySelected({data: {enemy: pack[0], ignorePackBuddies}});

        // Assert
        expect(signal).toHaveBeenCalledOnce();
        const [name, {killZone, takenEnemies}] = signal.mock.calls[0];
        expect(name).toBe('killzone:enemiestaken');
        expect(killZone).toBe(killZones[5]);
        expect(Object.fromEntries([...takenEnemies].map(([losing, enemies]) => [losing.id, enemies.map(({id}) => id).sort()]))).toEqual(expected);
    });

    it.each([
        ['added from no pull', {5: [], 6: []}],
        ['removed from this pull', {5: [1, 2, 3], 6: []}],
        ['removed while a buddy is in another pull', {5: [1, 2], 6: [3]}],
    ])('_enemySelected_givenNoEnemyChangesPull_announcesNothing (%s)', (label, enemyIdsByKillZoneId) => {
        // Arrange
        const signal = vi.fn();
        const pack = makeDetachingEnemyPack([1, 2, 3]);
        const killZones = makeSavedKillZones(pack, enemyIdsByKillZoneId, {signal});
        const countBefore = killZones[5].enemies.length;

        // Act
        killZones[5]._enemySelected(enemySelectedEvent(pack[0]));

        // Assert
        expect(killZones[5].enemies.length).not.toBe(countBefore);
        expect(signal).not.toHaveBeenCalled();
    });

    it('addEnemies_givenEnemiesOfAnotherPull_movesThemWithOneSignalAndRedrawPerPull', () => {
        // Arrange
        const pack = makeDetachingEnemyPack([1, 2, 3]);
        const killZones = makeSavedKillZones(pack, {5: [3], 6: [1, 2]});

        // Act
        killZones[5].addEnemies([pack[0], pack[1]]);

        // Assert
        expect([...killZones[5].enemies].sort()).toEqual([1, 2, 3]);
        expect(killZones[6].enemies).toEqual([]);
        expect(emittedSignalsOf(killZones[5], 'killzone:enemieschanged').map(({data}) => data)).toEqual([{previousForces: 10, newForces: 30}]);
        expect(emittedSignalsOf(killZones[6], 'killzone:enemieschanged').map(({data}) => data)).toEqual([{previousForces: 20, newForces: 0}]);
        expect(killZones[5].redrawConnectionsToEnemies).toHaveBeenCalledOnce();
        expect(killZones[6].redrawConnectionsToEnemies).toHaveBeenCalledOnce();
    });

    it('_enemySelected_givenPackTakenFromAnotherPull_redrawsTheLosingPullOnce', () => {
        // Arrange
        const pack = makeDetachingEnemyPack([1, 2, 3]);
        const killZones = makeSavedKillZones(pack, {5: [], 6: [1, 2, 3]});

        // Act
        killZones[5]._enemySelected(enemySelectedEvent(pack[0]));

        // Assert
        expect(killZones[6].redrawConnectionsToEnemies).toHaveBeenCalledOnce();
    });

    it('_enemySelected_givenPackSpreadOverTwoOtherPulls_signalsAndRedrawsEachOnce', () => {
        // Arrange
        const pack = makeDetachingEnemyPack([1, 2, 3, 4]);
        const unrelatedEnemy = makeFakeEnemy(9);
        const killZones = makeSavedKillZones([...pack, unrelatedEnemy], {5: [], 6: [1, 2, 9], 7: [3]});

        // Act
        killZones[5]._enemySelected(enemySelectedEvent(pack[3]));

        // Assert
        expect(killZones[5].enemies).toEqual([1, 2, 3, 4]);
        expect(emittedSignalsOf(killZones[6], 'killzone:enemieschanged').map((signal) => signal.data))
            .toEqual([{previousForces: 30, newForces: 10}]);
        expect(emittedSignalsOf(killZones[7], 'killzone:enemieschanged').map((signal) => signal.data))
            .toEqual([{previousForces: 10, newForces: 0}]);
        expect(killZones[6].redrawConnectionsToEnemies).toHaveBeenCalledOnce();
        expect(killZones[7].redrawConnectionsToEnemies).toHaveBeenCalledOnce();
    });

    it('_enemySelected_givenPackRemovedFromThisPull_leavesThePullHoldingTheRestAlone', () => {
        // Arrange
        const pack = makeDetachingEnemyPack([1, 2, 3]);
        const killZones = makeSavedKillZones(pack, {5: [1, 2], 6: [3]});

        // Act
        killZones[5]._enemySelected(enemySelectedEvent(pack[0]));

        // Assert
        expect(killZones[5].enemies).toEqual([]);
        expect(killZones[6].enemies).toEqual([3]);
        expect(killZones[6]._sentSignals).toEqual([]);
        expect(killZones[6]._isBulkUpdating).toBe(false);
    });
});

describe('KillZone as the owner of its visual', () => {
    beforeEach(() => {
        global.$.extend = (target, ...sources) => Object.assign(target, ...sources);
        fakeState.getCurrentFloor = () => ({id: 1});
        fakeState.getKillZonesNumberStyle = () => NUMBER_STYLE_PERCENTAGE;
        currentMapContext = {...fakeMapContext, isDungeonSpeedrunEnabled: () => false};
    });

    afterEach(() => {
        currentMapZoomLevel = 1;
        currentMapContext = fakeMapContext;
    });

    /**
     * @returns {KillZone}
     */
    function makeLabelledKillZone() {
        const map = makeFakeMap();
        map.enemyForcesManager = {getEnemyForcesRequired: () => 200};
        const killZone = new KillZone(map, null);
        killZone.index = 4;
        killZone.color = '#ff0000';
        killZone.spells = [{id: 1}];
        killZone.getEnemyForcesCumulative = () => 50;

        return killZone;
    }

    it.each([
        ['percentage', 3, '4 - 25%'],
        ['enemy_forces', 3, '4 - 50/200'],
        ['percentage', 2, '4'],
    ])('getVisualLabel_given%sStyleAtZoom%s_returnsTheLabelText', (numberStyle, mapZoomLevel, expectedText) => {
        // Arrange
        const killZone = makeLabelledKillZone();
        fakeState.getKillZonesNumberStyle = () => numberStyle;
        currentMapZoomLevel = mapZoomLevel;

        // Act
        const result = killZone.getVisualLabel();

        // Assert
        expect(result).toEqual({text: expectedText, color: '#ff0000', spells: [{id: 1}]});
    });

    it('getVisualLabel_givenSpeedrunDungeon_returnsOnlyThePullNumber', () => {
        // Arrange
        const killZone = makeLabelledKillZone();
        currentMapContext.isDungeonSpeedrunEnabled = () => true;
        currentMapZoomLevel = 3;

        // Act
        const result = killZone.getVisualLabel();

        // Assert
        expect(result.text).toBe('4');
    });

    it('getVisualPolygonOptions_givenColor_colorsTheOutlineAndItsFill', () => {
        // Arrange
        const killZone = makeLabelledKillZone();

        // Act
        const result = killZone.getVisualPolygonOptions();

        // Assert
        expect(result).toEqual({...c.map.killzone.polygonOptions, color: '#ff0000', fillColor: '#ff0000'});
        expect(c.map.killzone.polygonOptions.color).not.toBe('#ff0000');
    });

    it('getVisualPoints_givenKillAreaOnTheCurrentFloor_includesIt', () => {
        // Arrange
        const killZone = new KillZone(makeFakeMap(), {getLatLng: () => ({lat: -30, lng: 30})});
        killZone.floor_id = 1;

        // Act
        const result = killZone.getVisualPoints();

        // Assert
        expect(result.latLngs[0]).toEqual([-30, 30]);
    });

    it('redrawConnectionsToEnemies_givenAnOverriddenRemoval_removesThroughItBeforeRedrawing', () => {
        // Arrange
        const killZone = new KillZone(makeFakeMap(), null);
        killZone.removeExistingConnectionsToEnemies = vi.fn();
        killZone.visual.redraw = vi.fn();

        // Act
        killZone.redrawConnectionsToEnemies();

        // Assert
        expect(killZone.removeExistingConnectionsToEnemies).toHaveBeenCalledOnce();
        expect(killZone.visual.redraw).toHaveBeenCalledOnce();
        expect(killZone.removeExistingConnectionsToEnemies.mock.invocationCallOrder[0])
            .toBeLessThan(killZone.visual.redraw.mock.invocationCallOrder[0]);
    });
});
