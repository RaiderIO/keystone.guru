import {fakeMapObjectGroupManager} from '#test/fixtures/mapObjectGroupManager';
import {MAP_OBJECT_GROUP_ENEMY, MAP_OBJECT_GROUP_KILLZONE} from '../constants.ts';
import {DungeonMap} from '../dungeonmap.ts';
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

global.$ = Object.assign(() => ({attr() {}, removeAttr() {}}), {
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
        [MAP_OBJECT_GROUP_KILLZONE]: {...genericGroup, refreshChainedPulls: () => {}},
    };

    const map = Object.assign(Object.create(DungeonMap.prototype), {
        options: {edit: true, noUI: true, factions: [], teemingOptions: []},
        register: () => {},
        unregister: () => {},
        leafletMap: {closePopup: () => {}, removeLayer: () => {}},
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
