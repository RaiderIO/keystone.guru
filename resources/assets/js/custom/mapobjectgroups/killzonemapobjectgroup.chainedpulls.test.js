import {ChainedPulls} from '../killzonevisuals/chainedpulls.ts';
import {KillZone} from '../models/killzone.ts';
import {KillZoneMapObjectGroup} from './killzonemapobjectgroup.ts';

globalThis._ = require('lodash');

// ---------------------------------------------------------------------------
// The group keeps the chained marking of its pulls current. The pulls carry the real KillZone rule for what they are
// chained into and a stand-in for their drawing that remembers whether it is marked.
// ---------------------------------------------------------------------------

/**
 * @param {Boolean[]} chained Per pull, in route order, whether it is chained.
 * @returns {{group: KillZoneMapObjectGroup, killZones: KillZone[]}}
 */
function buildGroup(chained) {
    const group = Object.create(KillZoneMapObjectGroup.prototype);
    const map = {options: {edit: true}, mapObjectGroupManager: {getKillZoneMapObjectGroup: () => group}};

    const killZones = chained.map((isChained, index) => Object.assign(Object.create(KillZone.prototype), {
        id: index + 1,
        index: index + 1,
        chained: isChained,
        map: map,
        layer: null,
        visual: {
            isChained: false,
            setChained(isChained) {
                this.isChained = isChained;
            },
        },
        getSaveData: () => ({}),
        trackSave: () => () => false,
        unregister: () => {},
    }));

    group.names = ['killzone'];
    group.manager = {map};
    group.objects = Object.fromEntries(killZones.map(killZone => [`killzone-${killZone.id}`, killZone]));
    group.chainedPulls = new ChainedPulls();
    group.signal = vi.fn();
    group._initialized = true;
    group.refreshChainedPulls();
    group.signal.mockClear();

    return {group, killZones};
}

/**
 * @param {KillZone[]} killZones
 * @returns {Number[]} The ids of the pulls that are marked.
 */
const markedIds = (killZones) => killZones.filter(killZone => killZone.visual.isChained).map(killZone => killZone.id);

/**
 * @param {KillZoneMapObjectGroup} group
 * @returns {Number}
 */
const countChangedSignals = (group) => group.signal.mock.calls.filter(([name]) => name === 'chainedpulls:changed').length;

describe('KillZoneMapObjectGroup chained pulls', () => {
    beforeEach(() => {
        vi.stubGlobal('getState', () => ({getMapContext: () => ({getPublicKey: () => 'abc123'})}));
        vi.stubGlobal('$', {ajax: vi.fn()});
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('load_givenAChainedPull_marksItOnceEveryPullIsLoaded', () => {
        // Arrange
        const {group, killZones} = buildGroup([false, false, true]);
        killZones.forEach(killZone => killZone.visual.setChained(false));
        group.objects = {};
        group.chainedPulls = new ChainedPulls();
        group._initialized = false;
        group._getRawObjects = () => killZones;
        const markedDuringLoad = [];
        // Not in route order: a half loaded route would chain a pull into the wrong one
        group.loadMapObject = (killZone) => {
            group.objects[killZone.id] = killZone;
            group._onObjectChanged({context: killZone});
            markedDuringLoad.push(...markedIds(killZones));
        };

        // Act
        group.load();

        // Assert
        expect(markedDuringLoad).toEqual([]);
        expect(markedIds(killZones)).toEqual([2, 3]);
    });

    it('setChained_givenThePullIsToggled_marksAndUnmarksBothPulls', () => {
        // Arrange
        const {group, killZones} = buildGroup([false, false, false]);

        // Act
        killZones[1].setChained(true);
        const afterOn = markedIds(killZones);
        killZones[1].setChained(false);

        // Assert
        expect(afterOn).toEqual([1, 2]);
        expect(markedIds(killZones)).toEqual([]);
        expect(countChangedSignals(group)).toBe(2);
    });

    it.each([
        ['the pull itself', 2, [], 0],
        ['the pull before it', 1, [1, 3], 0],
        ['the first pull while the second is chained', 0, [], 1],
    ])('onObjectDeleted_given%s_marksWhatIsLeftOfTheChain', (description, deletedIndex, expectedMarkedIds, chainedIndex) => {
        // Arrange
        const {group, killZones} = buildGroup([false, chainedIndex === 1, chainedIndex !== 1]);
        const markedBefore = markedIds(killZones);

        // Act
        group._onObjectDeleted({context: killZones[deletedIndex], data: {}});

        // Assert
        expect(markedBefore).toHaveLength(2);
        expect(markedIds(killZones.filter((killZone, index) => index !== deletedIndex))).toEqual(expectedMarkedIds);
    });

    // The pulls are in the order they reached this client in, which is not that of their ids
    it.each([
        ['ThePullsOfTwoUsers', [30, 20, 10], 20, 10],
        ['TheLowestId', [30, 20, 10], 10, null],
        ['AnUnsavedPull', [-1, 20, 10], -1, 20],
        ['ASavedPullNextToAnUnsavedOne', [-1, 20, 10], 20, 10],
    ])('getChainedPreviousKillZone_givenTheSameIndexFor%s_returnsTheOneWithTheIdBeforeIt', (_name, ids, chainedId, expectedId) => {
        // Arrange
        const {killZones} = buildGroup(ids.map(id => id === chainedId));
        killZones.forEach((killZone, i) => Object.assign(killZone, {id: ids[i], index: 1}));

        // Act
        const result = killZones.find(killZone => killZone.id === chainedId).getChainedPreviousKillZone();

        // Assert
        expect(result?.id ?? null).toBe(expectedId);
    });

    it('getCumulative_givenPullsWithTheSameIndex_countsOnlyThoseWithALowerIdAndThePullItself', () => {
        // Arrange
        const {killZones} = buildGroup([false, false, false]);
        killZones.forEach((killZone, i) => Object.assign(killZone, {
            id: [30, 10, 20][i],
            index: 1,
            getEnemyForces: () => killZone.id,
            getShroudedEnemyStacks: () => killZone.id,
        }));

        // Act
        const enemyForces = killZones.map(killZone => killZone.getEnemyForcesCumulative());
        const shroudedStacks = killZones.map(killZone => killZone.getShroudedEnemyStacksCumulative());

        // Assert
        expect(enemyForces).toEqual([60, 10, 30]);
        expect(shroudedStacks).toEqual([61, 11, 31]);
    });

    it('massSave_givenPullsInAnotherOrder_marksTheNewPairs', () => {
        // Arrange - the sidebar sets the new indices, then saves them
        const {group, killZones} = buildGroup([false, false, true]);
        killZones[0].setIndex(2);
        killZones[1].setIndex(1);

        // Act
        group.massSave(['index', 'color']);

        // Assert
        expect(markedIds(killZones)).toEqual([1, 3]);
    });

    it('onObjectChanged_givenAnotherUserChainsAPull_marksBothPulls', () => {
        // Arrange - what an incoming message changes, it changes without setChained()
        const {group, killZones} = buildGroup([false, false]);
        killZones[1].chained = true;

        // Act
        group._onObjectChanged({context: killZones[1]});

        // Assert
        expect(markedIds(killZones)).toEqual([1, 2]);
        expect(countChangedSignals(group)).toBe(1);
    });

    it('onObjectChanged_givenTheChainsStayTheSame_touchesNoDrawing', () => {
        // Arrange
        const {group, killZones} = buildGroup([false, true]);
        killZones.forEach(killZone => (killZone.visual.setChained = vi.fn()));

        // Act
        group._onObjectChanged({context: killZones[0]});

        // Assert
        expect(markedIds(killZones)).toEqual([1, 2]);
        killZones.forEach(killZone => expect(killZone.visual.setChained).not.toHaveBeenCalled());
        expect(countChangedSignals(group)).toBe(0);
    });
});
