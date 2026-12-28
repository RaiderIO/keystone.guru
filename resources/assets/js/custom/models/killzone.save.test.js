import {fakeMapObjectGroupManager} from '#test/fixtures/mapObjectGroupManager';
import {MAP_OBJECT_GROUP_ENEMY, MAP_OBJECT_GROUP_KILLZONE} from '../constants.ts';
import {DungeonMap} from '../dungeonmap.ts';
import {KillZoneMapObjectGroup} from '../mapobjectgroups/killzonemapobjectgroup.ts';
import {EditKillZoneEnemySelection} from '../mapstate/enemyselection/editkillzoneenemyselection.ts';
import {Signalable} from '../signalable.ts';
import {Enemy} from './enemy.ts';
import {KillZone} from './killzone.ts';

const {signalsOf} = require('../../test/signals');
// ---------------------------------------------------------------------------
// KillZone.save() round trips against the real MapObject.save(), with $.ajax captured so each
// test decides when, and with what, a request answers. The pull is built through its real constructor
// chain on a bare DungeonMap: the save response handling under test lives in MapObject.save().
// ---------------------------------------------------------------------------

global._ = require('lodash');

global.EnemySelection = class EnemySelection {
    static SIGNALS = signalsOf('EnemySelection');
};
global.SelectKillZoneEnemySelectionOverpull = class SelectKillZoneEnemySelectionOverpull {
};
global.defaultAjaxErrorFn = () => {
};

const fakeState = {
    register: () => {},
    unregister: () => {},
    isMapAdmin: () => false,
    getCurrentFloor: () => ({id: 1}),
    getMapContext: () => ({
        register: () => {},
        unregister: () => {},
        getPublicKey: () => 'abcdefg',
    }),
};
global.getState = () => fakeState;

/** @type {Object[]} Every $.ajax() call, with its data serialized at call time like jQuery does. */
let ajaxRequests = [];

global.$ = Object.assign(() => ({attr() {}, removeAttr() {}, addClass: () => ({refreshTooltips() {}})}), {
    fn: {},
    inArray: (value, array) => (Array.isArray(array) ? array.indexOf(value) : -1),
    each: (obj, callback) => Object.keys(obj ?? {}).forEach((key) => callback(key, obj[key])),
    ajax: (options) => ajaxRequests.push({...options, sentData: JSON.parse(JSON.stringify(options.data))}),
});


/**
 * A fake enemy that, like the real Enemy.setKillZone(), signals killzone:detached to the pull it leaves.
 *
 * @param {Number} id
 * @returns {Enemy}
 */
function makeFakeEnemy(id) {
    const listeners = [];

    return Object.assign(Object.create(Enemy.prototype), {
        id,
        floor_id: 2,
        enemy_pack_id: null,
        _killZone: null,
        setKillZone(killZone) {
            const previous = this._killZone;
            this._killZone = killZone;

            if (previous !== null && (killZone === null || previous.id !== killZone.id)) {
                listeners.filter((listener) => listener.name === 'killzone:detached')
                    .forEach((listener) => listener.fn({context: this, data: {previous: previous}}));
            }
        },
        getKillZone() {
            return this._killZone;
        },
        register(name, listener, fn) {
            listeners.push({name, listener, fn});
        },
        unregister(name, listener) {
            listeners.splice(0, listeners.length,
                ...listeners.filter((candidate) => !(candidate.name === name && candidate.listener === listener)));
        },
        isAwakenedNpc: () => false,
        isLinkedToLastBoss: () => false,
        isObsolete: () => false,
        shouldBeIgnored: () => false,
        getEnemyForces: () => 10,
        isSelectable: () => false,
        setSelectable: () => {},
    });
}

/**
 * A saved pull holding enemies 1-3, out of enemies 1-5 that exist on the map.
 *
 * @returns {{killZone: KillZone, enemies: Object}}
 */
function makeSavedKillZone() {
    const enemies = {};
    [1, 2, 3, 4, 5].forEach((id) => (enemies[id] = makeFakeEnemy(id)));

    const enemyGroup = {
        register: () => {},
        unregister: () => {},
        findMapObjectById: (id) => enemies[id] ?? null,
        setMapObjectVisibility: () => {},
        objects: enemies,
    };
    const genericGroup = {register: () => {}, unregister: () => {}, findMapObjectById: () => null};
    const groups = {
        [MAP_OBJECT_GROUP_ENEMY]: enemyGroup,
        [MAP_OBJECT_GROUP_KILLZONE]: {...genericGroup, refreshChainedPulls: () => {}, warnIfRouteReplaced: () => false},
    };

    const map = Object.assign(Object.create(DungeonMap.prototype), {
        options: {edit: true, noUI: true, factions: [], teemingOptions: []},
        register: () => {},
        unregister: () => {},
        leafletMap: {closePopup: () => {}, removeLayer: () => {}},
        editableLayers: {getLayers: () => []},
        mapObjectGroupManager: fakeMapObjectGroupManager((name) => groups[name] ?? genericGroup),
    });

    const killZone = new KillZone(map, null);
    killZone.id = 5;
    killZone.floor_id = 1;
    killZone.redrawConnectionsToEnemies = vi.fn();
    [1, 2, 3].forEach((id) => killZone._addEnemy(enemies[id]));
    killZone.setSynced(true);

    return {killZone, enemies};
}

/**
 * Answers a captured request the way the server does: with the pull as it was sent.
 *
 * @param {Object} request
 * @param {Object} overrides
 */
function respondWithSentKillZone(request, overrides = {}) {
    request.success({...request.sentData, enemy_forces: 30, ...overrides});
    request.complete();
}

/**
 * @param {Object} request
 */
function respondWithServerError(request) {
    request.error({status: 500}, 'error', 'Internal Server Error');
    request.complete?.();
}

const sorted = (ids) => [...ids].sort((a, b) => a - b);

beforeEach(() => {
    ajaxRequests = [];
});

describe('KillZone.save', () => {
    it('save_givenNoLocalChangeWhileInFlight_appliesTheResponseEnemies', () => {
        // Arrange
        const {killZone} = makeSavedKillZone();
        killZone.save();

        // Act
        respondWithSentKillZone(ajaxRequests[0], {enemies: [1, 2]});

        // Assert
        expect(sorted(killZone.enemies)).toEqual([1, 2]);
        expect(ajaxRequests).toHaveLength(1);
    });

    it('save_givenEnemyAddedWhileInFlight_keepsTheAddedEnemy', () => {
        // Arrange
        const {killZone, enemies} = makeSavedKillZone();
        killZone.save();
        killZone._addEnemy(enemies[4]);

        // Act
        respondWithSentKillZone(ajaxRequests[0]);

        // Assert
        expect(sorted(killZone.enemies)).toEqual([1, 2, 3, 4]);
        expect(enemies[4].getKillZone()).toBe(killZone);
    });

    it('save_givenEnemyRemovedWhileInFlight_keepsTheEnemyRemoved', () => {
        // Arrange
        const {killZone, enemies} = makeSavedKillZone();
        killZone.save();
        killZone._removeEnemy(enemies[2]);

        // Act
        respondWithSentKillZone(ajaxRequests[0]);

        // Assert
        expect(sorted(killZone.enemies)).toEqual([1, 3]);
        expect(enemies[2].getKillZone()).toBeNull();
    });

    it('save_givenEnemyAddedWhileInFlight_savesTheNewerEnemiesAgain', () => {
        // Arrange
        const {killZone, enemies} = makeSavedKillZone();
        killZone.save();
        killZone._addEnemy(enemies[4]);

        // Act
        respondWithSentKillZone(ajaxRequests[0]);

        // Assert
        expect(ajaxRequests).toHaveLength(2);
        expect(ajaxRequests[1].type).toBe('PUT');
        expect(sorted(ajaxRequests[1].sentData.enemies)).toEqual([1, 2, 3, 4]);
    });

    it('save_givenOverlappingSavesAndOlderAnsweredFirst_keepsTheEnemyAddedBetweenThem', () => {
        // Arrange
        const {killZone, enemies} = makeSavedKillZone();
        killZone.save();
        killZone._addEnemy(enemies[4]);
        killZone.save();
        const [olderSave] = ajaxRequests;

        // Act
        respondWithSentKillZone(olderSave);

        // Assert
        expect(sorted(killZone.enemies)).toEqual([1, 2, 3, 4]);
    });

    it('save_givenOverlappingSavesAndNewerAnsweredFirst_keepsTheEnemyAddedBetweenThem', () => {
        // Arrange
        const {killZone, enemies} = makeSavedKillZone();
        killZone.save();
        killZone._addEnemy(enemies[4]);
        killZone.save();
        const [olderSave, newerSave] = ajaxRequests;

        // Act
        respondWithSentKillZone(newerSave);
        respondWithSentKillZone(olderSave);

        // Assert
        expect(sorted(killZone.enemies)).toEqual([1, 2, 3, 4]);
    });

    it('save_givenNewerSaveFailsAndOlderSaveSucceedsLate_keepsAndResavesTheNewerEnemies', () => {
        // Arrange
        const {killZone, enemies} = makeSavedKillZone();
        killZone.save();
        killZone._addEnemy(enemies[4]);
        killZone.save();
        const [olderSave, newerSave] = ajaxRequests;

        // Act
        respondWithServerError(newerSave);
        respondWithSentKillZone(olderSave);

        // Assert
        expect(sorted(killZone.enemies)).toEqual([1, 2, 3, 4]);
        expect(ajaxRequests).toHaveLength(3);
        expect(sorted(ajaxRequests[2].sentData.enemies)).toEqual([1, 2, 3, 4]);
    });

    it('save_givenOverlappingSavesAndNewerAnsweredFirst_keepsTheNewerColorAndEnemies', () => {
        // Arrange
        const {killZone, enemies} = makeSavedKillZone();
        killZone.save();
        killZone._addEnemy(enemies[4]);
        killZone.color = '#00ff00';
        killZone.save();
        const [olderSave, newerSave] = ajaxRequests;

        // Act
        respondWithSentKillZone(newerSave);
        respondWithSentKillZone(olderSave);

        // Assert
        expect(killZone.color).toBe('#00ff00');
        expect(sorted(killZone.enemies)).toEqual([1, 2, 3, 4]);
    });

    it('save_givenOverlappingSavesAndNewerAnsweredFirst_doesNotSaveTheOlderStateAgain', () => {
        // Arrange
        const {killZone, enemies} = makeSavedKillZone();
        killZone.save();
        killZone._addEnemy(enemies[4]);
        killZone.color = '#00ff00';
        killZone.save();
        const [olderSave, newerSave] = ajaxRequests;

        // Act
        respondWithSentKillZone(newerSave);
        respondWithSentKillZone(olderSave);

        // Assert
        expect(ajaxRequests).toHaveLength(2);
    });

    it('save_givenOverlappingSavesAndNewerAnsweredFirst_signalsOnlyTheNewerEnemyForces', () => {
        // Arrange
        const {killZone, enemies} = makeSavedKillZone();
        const signalledEnemyForces = [];
        killZone.register('killzone:changed', 'test', (event) => signalledEnemyForces.push(event.data.enemy_forces));
        killZone.save();
        killZone._addEnemy(enemies[4]);
        killZone.save();
        const [olderSave, newerSave] = ajaxRequests;

        // Act
        respondWithSentKillZone(newerSave, {enemy_forces: 40});
        respondWithSentKillZone(olderSave, {enemy_forces: 30});

        // Assert
        expect(signalledEnemyForces).toEqual([40]);
    });

    it('save_givenOverlappingSavesAndServerChangedTheEnemies_doesNotSaveAgain', () => {
        // Arrange
        const {killZone} = makeSavedKillZone();
        killZone.save();
        killZone.save();
        const [olderSave, newerSave] = ajaxRequests;

        // Act
        respondWithSentKillZone(olderSave, {enemies: [1, 2]});
        respondWithSentKillZone(newerSave, {enemies: [1, 2]});

        // Assert
        expect(sorted(killZone.enemies)).toEqual([1, 2]);
        expect(ajaxRequests).toHaveLength(2);
    });

    it('save_givenEnemiesFromAnotherUserAppliedWhileInFlight_doesNotSaveAgain', () => {
        // Arrange
        const {killZone} = makeSavedKillZone();
        killZone.save();
        killZone.loadRemoteMapObject({...ajaxRequests[0].sentData, enemies: [1, 2, 3, 5]});

        // Act
        respondWithSentKillZone(ajaxRequests[0]);

        // Assert
        expect(ajaxRequests).toHaveLength(1);
    });

    it('save_givenNewerOfTwoUnchangedSavesFails_doesNotRetryWhenTheOlderSucceeds', () => {
        // Arrange
        const {killZone} = makeSavedKillZone();
        killZone.save();
        killZone.save();
        const [olderSave, newerSave] = ajaxRequests;

        // Act
        respondWithServerError(newerSave);
        respondWithSentKillZone(olderSave);

        // Assert
        expect(ajaxRequests).toHaveLength(2);
    });

    it('save_givenColorAndIndexMassSavedWhileInFlight_keepsTheLocalColorAndIndex', () => {
        // Arrange
        const {killZone, enemies} = makeSavedKillZone();
        killZone.save();
        // KillZoneMapObjectGroup.massSave() writes these without going through save()
        killZone.color = '#222222';
        killZone.index = 4;
        killZone._removeEnemy(enemies[2]);

        // Act
        respondWithSentKillZone(ajaxRequests[0]);

        // Assert
        expect(killZone.color).toBe('#222222');
        expect(killZone.index).toBe(4);
    });

    it('save_givenColorAndIndexMassSavedWhileInFlight_resavesTheLocalColorAndLeavesTheIndexToTheMassSave', () => {
        // Arrange
        const {killZone, enemies} = makeSavedKillZone();
        killZone.save();
        killZone.color = '#222222';
        killZone.index = 4;
        killZone._removeEnemy(enemies[2]);

        // Act
        respondWithSentKillZone(ajaxRequests[0]);

        // Assert
        expect(ajaxRequests).toHaveLength(2);
        expect(ajaxRequests[1].sentData.color).toBe('#222222');
        expect(ajaxRequests[1].sentData).not.toHaveProperty('index');
        expect(killZone.index).toBe(4);
    });

    it('save_givenEnemyAddedWhileInFlight_keepsThePullVisibleByDefault', () => {
        // Arrange
        const {killZone, enemies} = makeSavedKillZone();
        killZone.save();
        killZone._addEnemy(enemies[4]);

        // Act
        respondWithSentKillZone(ajaxRequests[0]);

        // Assert
        expect(killZone.isDefaultVisible()).toBe(true);
    });

    it('save_givenOlderSaveFailsAfterNewerSucceeded_staysSynced', () => {
        // Arrange
        const {killZone, enemies} = makeSavedKillZone();
        killZone.save();
        killZone._addEnemy(enemies[4]);
        killZone.save();
        const [olderSave, newerSave] = ajaxRequests;

        // Act
        respondWithSentKillZone(newerSave);
        respondWithServerError(olderSave);

        // Assert
        expect(killZone.synced).toBe(true);
    });

    it('save_givenDeleteInFlightWhenAnOutdatedResponseArrives_doesNotSaveAgain', () => {
        // Arrange
        const {killZone, enemies} = makeSavedKillZone();
        killZone.save();
        killZone._addEnemy(enemies[4]);
        killZone.delete();

        // Act
        respondWithSentKillZone(ajaxRequests[0]);

        // Assert
        expect(ajaxRequests).toHaveLength(2);
        expect(ajaxRequests[1].sentData).toEqual({_method: 'DELETE'});
    });

    it('save_givenDeleteFailedWhenAnOutdatedResponseArrives_savesAgain', () => {
        // Arrange
        const {killZone, enemies} = makeSavedKillZone();
        killZone.save();
        killZone._addEnemy(enemies[4]);
        killZone.delete();
        respondWithServerError(ajaxRequests[1]);

        // Act
        respondWithSentKillZone(ajaxRequests[0]);

        // Assert
        expect(ajaxRequests).toHaveLength(3);
        expect(sorted(ajaxRequests[2].sentData.enemies)).toEqual([1, 2, 3, 4]);
    });

    it('save_givenPullDeletedWhileInFlight_doesNotSaveItAgain', () => {
        // Arrange
        const {killZone} = makeSavedKillZone();
        killZone.save();
        // Detaching from its enemies changes the pull's enemies too
        killZone.localDelete();

        // Act
        respondWithSentKillZone(ajaxRequests[0]);

        // Assert
        expect(killZone.enemies).toEqual([]);
        expect(ajaxRequests).toHaveLength(1);
    });
});

describe('KillZone chained flag', () => {
    it('save_givenChainedPull_sendsTheFlagAndKeepsItFromTheResponse', () => {
        // Arrange
        const {killZone} = makeSavedKillZone();
        killZone.setChained(true);

        // Act
        killZone.save();
        respondWithSentKillZone(ajaxRequests[0]);

        // Assert
        expect(ajaxRequests[0].sentData.chained).toBe(1);
        expect(killZone.chained).toBe(true);
    });

    it('save_givenChainedWhileInFlight_isNotRolledBackByTheResponse', () => {
        // Arrange
        const {killZone} = makeSavedKillZone();
        killZone.save();
        killZone.setChained(true);
        killZone.save();

        // Act
        respondWithSentKillZone(ajaxRequests[0]);

        // Assert
        expect(ajaxRequests[0].sentData.chained).toBe(0);
        expect(killZone.chained).toBe(true);
    });

    it('getSaveData_givenTheFieldsOfAReorder_leavesTheFlagOut', () => {
        // Arrange
        const {killZone} = makeSavedKillZone();
        killZone.setChained(true);

        // Act
        const reorderData = killZone.getSaveData(['index', 'color']);

        // Assert
        expect(Object.keys(reorderData).sort()).toEqual(['color', 'id', 'index']);
        expect(killZone.getSaveData().chained).toBe(1);
    });

    it('loadRemoteMapObject_givenFlagOfAnotherUser_takesItOver', () => {
        // Arrange
        const {killZone} = makeSavedKillZone();

        // Act
        killZone.loadRemoteMapObject({id: 5, chained: true});
        const chainedAfterOn = killZone.chained;
        killZone.loadRemoteMapObject({id: 5, chained: false});

        // Assert
        expect(chainedAfterOn).toBe(true);
        expect(killZone.chained).toBe(false);
    });

    /**
     * @param {Object[]} pulls Pairs of an index and a chained flag.
     * @returns {KillZone[]}
     */
    function makePulls(pulls) {
        const group = {objects: {}};
        const map = {mapObjectGroupManager: {getKillZoneMapObjectGroup: () => group}};
        const killZones = pulls.map(([index, chained]) =>
            Object.assign(Object.create(KillZone.prototype), {id: index * 10, index, chained, map}));
        // Not in index order: the objects of the group are not either
        [...killZones].reverse().forEach((killZone) => (group.objects[killZone.id] = killZone));

        return killZones;
    }

    it('getChainedPreviousKillZone_givenChainedPull_returnsThePullRightBeforeIt', () => {
        // Arrange - the gap is what a pull deleted by somebody else leaves behind
        const [, second, fourth] = makePulls([[1, false], [2, false], [4, true]]);

        // Act & Assert
        expect(fourth.getChainedPreviousKillZone()).toBe(second);
    });

    it('getChainedPreviousKillZone_givenPullThatIsNotChained_returnsNull', () => {
        // Arrange
        const [, second] = makePulls([[1, false], [2, false]]);

        // Act & Assert
        expect(second.getChainedPreviousKillZone()).toBeNull();
        expect(second.getPreviousKillZone()).not.toBeNull();
    });

    it('getChainedPreviousKillZone_givenChainedPullThatBecomesFirst_hasNoEffectUntilItMovesAgain', () => {
        // Arrange
        const [first, second] = makePulls([[1, false], [2, true]]);

        // Act
        first.setIndex(2);
        second.setIndex(1);
        const whileFirst = second.getChainedPreviousKillZone();
        first.setIndex(1);
        second.setIndex(2);

        // Assert
        expect(whileFirst).toBeNull();
        expect(second.chained).toBe(true);
        expect(second.getChainedPreviousKillZone()).toBe(first);
    });
});

describe('Editing the enemies of a pull', () => {
    /**
     * @param {KillZone} killZone
     * @param {(function(): void)|null} edit
     * @param {EditKillZoneEnemySelection|null} previous
     * @returns {EditKillZoneEnemySelection}
     */
    function selectPull(killZone, edit = null, previous = null) {
        const selection = new EditKillZoneEnemySelection(killZone.map, killZone, previous);
        selection.start();
        edit?.();

        return selection;
    }

    /**
     * @returns {{killZone: KillZone, enemies: Object}}
     */
    function makeSelectableKillZone() {
        const {killZone, enemies} = makeSavedKillZone();
        Object.assign(killZone.map.mapObjectGroupManager.getKillZoneMapObjectGroup(), {
            objects: {'killzone-5': killZone},
            findMapObjectById: (id) => id === killZone.id ? killZone : null,
        });

        return {killZone, enemies};
    }

    it.each([
        ['delete', 'delete'],
        ['save', 'save'],
    ])('stop_givenTheLastRequestOfThePullFailed_savesTheChangedEnemies (%s)', (name, method) => {
        // Arrange
        const {killZone, enemies} = makeSelectableKillZone();
        killZone[method]();
        respondWithServerError(ajaxRequests[0]);

        // Act
        selectPull(killZone, () => killZone._addEnemy(enemies[4])).stop();

        // Assert
        expect(ajaxRequests).toHaveLength(2);
        expect(ajaxRequests[1].type).toBe('PUT');
        expect(sorted(ajaxRequests[1].sentData.enemies)).toEqual([1, 2, 3, 4]);
    });

    it('stop_givenThePullChangedInTheNextSelectionAfterItsSaveFailed_savesTheChangedEnemies', () => {
        // Arrange: the next selection starts while the save of the previous one is still on its way
        const {killZone, enemies} = makeSelectableKillZone();
        const previous = selectPull(killZone, () => killZone._addEnemy(enemies[4]));
        const next = selectPull(killZone, null, previous);
        previous.stop();
        respondWithServerError(ajaxRequests[0]);

        // Act
        killZone._addEnemy(enemies[5]);
        next.stop();

        // Assert
        expect(ajaxRequests).toHaveLength(2);
        expect(sorted(ajaxRequests[1].sentData.enemies)).toEqual([1, 2, 3, 4, 5]);
    });
});

describe('A new pull that has no id yet', () => {
    /**
     * Pulls 1 and 2 are saved, and pull 3 has been sent to the server.
     *
     * @returns {{group: KillZoneMapObjectGroup, first: KillZone, second: KillZone, created: KillZone}}
     */
    function makeRouteWithPendingPull() {
        const {map} = makeSavedKillZone().killZone;
        const group = Object.assign(Object.create(KillZoneMapObjectGroup.prototype), new Signalable(), {
            names: [MAP_OBJECT_GROUP_KILLZONE],
            objects: {},
            manager: {map, getKillZonePathMapObjectGroup: () => null},
            _initialized: false,
        });
        const enemyGroup = map.mapObjectGroupManager.getEnemyMapObjectGroup();
        const otherGroup = {register: () => {}, unregister: () => {}, findMapObjectById: () => null};
        map.mapObjectGroupManager.getByName = (name) => ({
            [MAP_OBJECT_GROUP_ENEMY]: enemyGroup,
            [MAP_OBJECT_GROUP_KILLZONE]: group,
        })[name] ?? otherGroup;

        const [first, second, created] = [101, 102, -1].map((id, position) => {
            const killZone = group._createNewMapObject(id, null, {});
            killZone.redrawConnectionsToEnemies = () => {};

            return Object.assign(killZone, {floor_id: 1, index: position + 1, color: '#aaaaaa'});
        });
        created.save();

        return {group, first, second, created};
    }

    beforeEach(() => {
        globalThis.showErrorNotification = vi.fn();
    });

    afterEach(() => {
        vi.restoreAllMocks();
        delete globalThis.showErrorNotification;
    });

    describe('KillZone.delete', () => {
        /**
         * Pulls 1 and 2, whose delete of pull 1 is waiting for its answer.
         */
        function makeRouteWithPendingDelete() {
            const {group, first, second} = makeRouteWithPendingPull();
            const scheduleFetchAndRefresh = vi.fn();
            const pathGroup = {scheduleFetchAndRefresh};
            group.manager.getKillZonePathMapObjectGroup = () => pathGroup;
            first.map.mapObjectGroupManager.getKillZonePathMapObjectGroup = () => pathGroup;
            const onDeleted = vi.fn();
            first.register(KillZone.SIGNALS.OBJECT_DELETED, {}, onDeleted);
            const defaultError = vi.spyOn(globalThis, 'defaultAjaxErrorFn');
            ajaxRequests = [];
            first.delete();

            return {group, first, second, scheduleFetchAndRefresh, onDeleted, defaultError};
        }

        it('delete_givenThePullIsAlreadyDeletedOnTheServer_removesItAndSavesTheOrderWithoutAnError', () => {
            // Arrange
            const {group, first, second, scheduleFetchAndRefresh, onDeleted, defaultError} = makeRouteWithPendingDelete();

            // Act
            ajaxRequests[0].error({status: 404}, 'error', 'Not Found');

            // Assert
            expect(defaultError).not.toHaveBeenCalled();
            expect(onDeleted).toHaveBeenCalledTimes(1);
            expect(Object.values(group.objects)).not.toContain(first);
            expect(second.index).toBe(1);
            expect(ajaxRequests).toHaveLength(2);
            expect(ajaxRequests[1].sentData.killzones).toEqual([{id: 102, index: 1, color: '#aaaaaa'}]);
            expect(scheduleFetchAndRefresh.mock.calls).toEqual([['abcdefg']]);
        });

        it('delete_givenTheMessageAboutTheOtherDeleteCameFirst_doesNothingMore', () => {
            // Arrange
            const {first, scheduleFetchAndRefresh, onDeleted, defaultError} = makeRouteWithPendingDelete();
            first.localDelete();
            first.cleanup();

            // Act
            ajaxRequests[0].error({status: 404}, 'error', 'Not Found');

            // Assert
            expect(defaultError).not.toHaveBeenCalled();
            expect(onDeleted).toHaveBeenCalledTimes(1);
            expect(ajaxRequests).toHaveLength(2);
            expect(scheduleFetchAndRefresh).not.toHaveBeenCalled();
        });

        it.each([[0], [403], [500]])('delete_givenTheDeleteFailed_keepsThePullAndShowsTheError (%i)', (status) => {
            // Arrange
            const {group, first, onDeleted, defaultError} = makeRouteWithPendingDelete();
            const onDeleteError = vi.fn();
            first.register(KillZone.SIGNALS.DELETE_ERROR, {}, onDeleteError);

            // Act
            ajaxRequests[0].error({status}, 'error', '');

            // Assert
            expect(defaultError).toHaveBeenCalledTimes(1);
            expect(onDeleteError).toHaveBeenCalledTimes(1);
            expect(onDeleted).not.toHaveBeenCalled();
            expect(Object.values(group.objects)).toContain(first);
        });
    });

    /**
     * @param {KillZone} killZone
     * @returns {Object}
     */
    function enemiesOf(killZone) {
        return killZone.map.mapObjectGroupManager.getEnemyMapObjectGroup().objects;
    }

    /** Selects the pull, adds enemy 4 to it and leaves it again. */
    function editEnemiesOf(killZone) {
        const selection = new EditKillZoneEnemySelection(killZone.map, killZone);
        selection.start();
        killZone._addEnemy(enemiesOf(killZone)[4]);
        selection.stop();
    }

    it('save_givenAnotherPullIsDeletedMeanwhile_savesTheNewIndex', () => {
        // Arrange
        const {first, second, created} = makeRouteWithPendingPull();

        // Act
        first.localDelete();
        respondWithSentKillZone(ajaxRequests[0], {id: 103, order_revision: 10});

        // Assert
        expect([second.index, created.index]).toEqual([1, 2]);
        expect(ajaxRequests.map(({type}) => type)).toEqual(['POST', 'PUT', 'PUT']);
        expect(ajaxRequests[0].sentData.index).toBe(3);
        expect(ajaxRequests[2].sentData.killzones).toEqual([{id: 103, color: '#aaaaaa', index: 2}]);
    });

    it('save_givenItGotAnotherColorMeanwhile_savesTheNewColor', () => {
        // Arrange
        const {created} = makeRouteWithPendingPull();

        // Act
        created.color = '#bbbbbb';
        respondWithSentKillZone(ajaxRequests[0], {id: 103, order_revision: 10});

        // Assert
        expect(created.color).toBe('#bbbbbb');
        expect(ajaxRequests).toHaveLength(2);
        expect(ajaxRequests[1].sentData.killzones).toEqual([{id: 103, color: '#bbbbbb'}]);
    });

    it('save_givenNothingChangedMeanwhile_sendsNoOtherRequest', () => {
        // Arrange
        const {created} = makeRouteWithPendingPull();

        // Act
        respondWithSentKillZone(ajaxRequests[0], {id: 103, order_revision: 10});

        // Assert
        expect(created.id).toBe(103);
        expect(ajaxRequests).toHaveLength(1);
    });

    it('createNewPull_givenCreatingThePreviousPullFailed_savesThatPullAgain', () => {
        // Arrange
        const {group, created} = makeRouteWithPendingPull();
        respondWithServerError(ajaxRequests[0]);

        // Act
        const newPull = group.createNewPull();

        // Assert
        expect(newPull).toBeNull();
        expect(ajaxRequests.map(({type}) => type)).toEqual(['POST', 'POST']);
        expect(ajaxRequests[1].sentData.index).toBe(3);

        respondWithSentKillZone(ajaxRequests[1], {id: 103, order_revision: 10});
        expect(created.id).toBe(103);
        expect(group.hasPendingObject()).toBe(false);
    });

    it('createNewPull_givenThePreviousPullIsStillBeingCreated_sendsNothing', () => {
        // Arrange
        const {group} = makeRouteWithPendingPull();

        // Act
        const newPull = group.createNewPull();

        // Assert
        expect(newPull).toBeNull();
        expect(ajaxRequests).toHaveLength(1);
    });

    it('stop_givenThePullChangedAfterCreatingItFailed_savesItWithTheChange', () => {
        // Arrange
        const {created} = makeRouteWithPendingPull();
        respondWithServerError(ajaxRequests[0]);

        // Act
        editEnemiesOf(created);

        // Assert
        expect(ajaxRequests.map(({type}) => type)).toEqual(['POST', 'POST']);
        expect(ajaxRequests[1].sentData.enemies).toEqual([4]);
    });

    it.each([
        ['no answer', 0],
        ['an unreadable answer', 201],
        ['an answer of a server in between', 502],
    ])('createNewPull_givenTheServerMayHaveStoredThePreviousPull_asksForAReloadInsteadOfSavingIt (%s)', (name, status) => {
        // Arrange
        const {group, created} = makeRouteWithPendingPull();
        const defaultError = vi.spyOn(globalThis, 'defaultAjaxErrorFn');

        // Act
        ajaxRequests[0].error({status}, 'error', '');
        ajaxRequests[0].complete();

        // Assert
        expect(showErrorNotification.mock.calls).toEqual([['js.killzone_possibly_stored']]);
        expect(defaultError).not.toHaveBeenCalled();

        expect(group.createNewPull()).toBeNull();
        editEnemiesOf(created);
        expect(showErrorNotification).toHaveBeenCalledTimes(3);
        expect(ajaxRequests).toHaveLength(1);
    });

    it('save_givenTheRouteWasReplaced_sendsNothingAboutAnyPull', () => {
        // Arrange
        const {group, first, created} = makeRouteWithPendingPull();
        respondWithServerError(ajaxRequests[0]);
        group._isRouteReplaced = true;
        ajaxRequests = [];
        showErrorNotification.mockClear();
        const onDeleteError = vi.fn();
        first.register(KillZone.SIGNALS.DELETE_ERROR, {}, onDeleteError);

        // Act
        first.save();
        created.retryFailedCreate();
        first.delete();

        // Assert
        expect(ajaxRequests).toEqual([]);
        expect(first._isDeleteInFlight).toBe(false);
        expect(onDeleteError).toHaveBeenCalledTimes(1);
        expect(showErrorNotification.mock.calls).toEqual(Array(3).fill(['js.killzone_route_replaced']));
    });

    it.each([[403], [422], [500]])('save_givenCreatingThePullIsRefused_showsTheErrorOfTheServer (%i)', (status) => {
        // Arrange
        makeRouteWithPendingPull();
        const defaultError = vi.spyOn(globalThis, 'defaultAjaxErrorFn');

        // Act
        ajaxRequests[0].error({status}, 'error', '');

        // Assert
        expect(defaultError).toHaveBeenCalledTimes(1);
        expect(showErrorNotification).not.toHaveBeenCalled();
    });

    it('save_givenNoAnswerForAPullThatHasAnId_showsTheDefaultError', () => {
        // Arrange
        const {first} = makeRouteWithPendingPull();
        const defaultError = vi.spyOn(globalThis, 'defaultAjaxErrorFn');
        first.save();

        // Act
        ajaxRequests[1].error({status: 0}, 'error', '');

        // Assert
        expect(defaultError).toHaveBeenCalledTimes(1);
        expect(showErrorNotification).not.toHaveBeenCalled();
    });

    it('stop_givenThePreviousSelectionChangedAnotherPullWithoutAnId_savesTheChangedNewPull', () => {
        // Arrange: the first new pull changes while it is being created, and is then saved
        const {group, created: earlier} = makeRouteWithPendingPull();
        const previous = new EditKillZoneEnemySelection(earlier.map, earlier);
        previous.start();
        earlier._addEnemy(enemiesOf(earlier)[4]);
        respondWithSentKillZone(ajaxRequests[0], {id: 103, order_revision: 10});
        const created = Object.assign(group._createNewMapObject(-1, null, {}), {floor_id: 1, index: 4, color: '#aaaaaa'});
        created.redrawConnectionsToEnemies = () => {};
        ajaxRequests = [];
        created.save();
        const selection = new EditKillZoneEnemySelection(created.map, created, previous);
        previous.stop();
        selection.start();
        respondWithServerError(ajaxRequests[0]);

        // Act
        created._addEnemy(enemiesOf(created)[5]);
        selection.stop();

        // Assert
        expect(ajaxRequests.map(({type}) => type)).toEqual(['POST', 'POST']);
        expect(ajaxRequests[1].sentData.enemies).toEqual([5]);
    });
});
