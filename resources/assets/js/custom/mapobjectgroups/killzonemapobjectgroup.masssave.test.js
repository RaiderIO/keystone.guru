import {KillZoneMapObjectGroup} from './killzonemapobjectgroup.ts';

globalThis._ = require('lodash');

/**
 * @param {Number} id
 * @param {Number} index
 * @returns {Object}
 */
function buildKillZone(id, index) {
    return {
        id: id,
        index: index,
        layer: null,
        _deleted: false,
        _isDeleteInFlight: false,
        getIndex() {
            return this.index;
        },
        setIndex(newIndex) {
            this.index = newIndex;
        },
        getSaveData() {
            return {id: this.id, index: this.index};
        },
        trackSave: () => () => false,
        setSynced: vi.fn(),
        onSaveSuccess: vi.fn(),
        localDelete: vi.fn(),
        cleanup: vi.fn(),
        register: vi.fn(),
        unregister: vi.fn(),
    };
}

/**
 * A group that bypasses the MapObjectGroup constructor chain, which wants a real map manager.
 *
 * @param {Object[]} killZones
 * @returns {KillZoneMapObjectGroup}
 */
function buildGroup(killZones) {
    const group = Object.create(KillZoneMapObjectGroup.prototype);
    group.names = ['killzone'];
    group.objects = Object.fromEntries(killZones.map(killZone => [`killzone-${killZone.id}`, killZone]));
    group.signal = vi.fn();
    group.manager = {map: {options: {edit: true}}};

    return group;
}

/**
 * Deletes the kill zone the way MapObject.delete()'s success handler does.
 *
 * @param {KillZoneMapObjectGroup} group
 * @param {Object} killZone
 * @param {boolean} massDelete
 */
function completeDelete(group, killZone, massDelete = false) {
    killZone._deleted = true;
    group._onObjectDeleted({context: killZone, data: {mass_delete: massDelete}});
}

describe('KillZoneMapObjectGroup massSave', () => {
    let originalGetState;
    let originalJquery;
    let ajaxCalls;

    beforeEach(() => {
        vi.stubGlobal('showErrorNotification', vi.fn());
        originalGetState = globalThis.getState;
        originalJquery = globalThis.$;
        ajaxCalls = [];
        globalThis.getState = () => ({
            getMapContext: () => ({getPublicKey: () => 'abc123'}),
        });
        globalThis.$ = {ajax: vi.fn((options) => ajaxCalls.push(options))};
    });

    afterEach(() => {
        globalThis.getState = originalGetState;
        globalThis.$ = originalJquery;
        vi.unstubAllGlobals();
    });

    it('massSave_givenAKillZoneWhoseDeleteIsInFlight_leavesItOutOfThePayload', () => {
        // Arrange
        const kept = buildKillZone(1, 1);
        const deleting = buildKillZone(2, 2);
        deleting._isDeleteInFlight = true;
        const group = buildGroup([kept, deleting]);

        // Act
        group.massSave(['index']);

        // Assert
        expect(ajaxCalls).toHaveLength(1);
        expect(ajaxCalls[0].data.killzones).toEqual([{id: 1, index: 1}]);
    });

    it('massSave_givenAKillZoneWhoseDeleteIsInFlight_doesNotMarkItSynced', () => {
        // Arrange
        const kept = buildKillZone(1, 1);
        const deleting = buildKillZone(2, 2);
        deleting._isDeleteInFlight = true;
        const group = buildGroup([kept, deleting]);
        group.massSave(['index']);

        // Act
        ajaxCalls[0].success({enemy_forces: 0});

        // Assert
        expect(kept.setSynced).toHaveBeenCalled();
        expect(deleting.setSynced).not.toHaveBeenCalled();
    });

    it('massSave_givenAPullDeletedDuringTheRequest_leavesThatPullAlone', () => {
        // Arrange
        const kept = buildKillZone(1, 1);
        const deleted = buildKillZone(2, 2);
        const group = buildGroup([kept, deleted]);
        group.massSave(['index']);
        completeDelete(group, deleted);

        // Act
        ajaxCalls[0].success({enemy_forces: 0});

        // Assert
        expect(ajaxCalls[0].data.killzones.map(killZone => killZone.id)).toEqual([1, 2]);
        expect(kept.onSaveSuccess).toHaveBeenCalledOnce();
        expect(deleted.setSynced).not.toHaveBeenCalled();
        expect(deleted.onSaveSuccess).not.toHaveBeenCalled();
    });

    it('massSave_givenTheResponseHasNewPaths_drawsThem', () => {
        // Arrange
        const killZonePathGroup = {refresh: vi.fn()};
        const group = buildGroup([buildKillZone(1, 1)]);
        group.manager.getKillZonePathMapObjectGroup = () => killZonePathGroup;
        const paths = [{points: [], from_kill_zone_id: null, to_kill_zone_id: 1}];
        group.massSave(['index']);

        // Act
        ajaxCalls[0].success({enemy_forces: 0, killzone_paths: paths});

        // Assert
        expect(killZonePathGroup.refresh.mock.calls).toEqual([[paths]]);
    });

    it.each([
        ['StillLeadToThatPull', 2, 0],
        ['LeaveThatPullOut', 1, 1],
    ])('massSave_givenAPullDeletedDuringTheRequestAndPathsThat%s_drawsOnlyCurrentPaths', (_, toKillZoneId, expectedDraws) => {
        // Arrange
        const killZonePathGroup = {refresh: vi.fn()};
        const deleted = buildKillZone(2, 2);
        const group = buildGroup([buildKillZone(1, 1), deleted]);
        group.manager.getKillZonePathMapObjectGroup = () => killZonePathGroup;
        group.massSave(['index']);
        completeDelete(group, deleted);

        // Act
        ajaxCalls[0].success({enemy_forces: 0, killzone_paths: [{points: [], from_kill_zone_id: null, to_kill_zone_id: toKillZoneId}]});

        // Assert
        expect(killZonePathGroup.refresh).toHaveBeenCalledTimes(expectedDraws);
    });

    it('massSave_givenAPullTheServerNoLongerHas_removesItAndRenumbersTheRest', () => {
        // Arrange
        const first = buildKillZone(1, 1);
        const gone = buildKillZone(2, 2);
        const third = buildKillZone(3, 3);
        const group = buildGroup([first, gone, third]);
        gone.localDelete.mockImplementation(massDelete => completeDelete(group, gone, massDelete));
        group.massSave(['index']);

        // Act
        ajaxCalls[0].success({enemy_forces: 0, killzone_ids: [1, null, 3]});

        // Assert
        expect(ajaxCalls[0].data.killzones.map(killZone => killZone.id)).toEqual([1, 2, 3]);
        expect(group.findMapObjectById(2)).toBeNull();
        expect(gone.cleanup).toHaveBeenCalledOnce();
        expect(gone.setSynced).not.toHaveBeenCalled();
        expect(gone.onSaveSuccess).not.toHaveBeenCalled();
        expect(first.onSaveSuccess).toHaveBeenCalledOnce();
        expect(third.onSaveSuccess).toHaveBeenCalledOnce();
        expect(ajaxCalls[1].data.killzones).toEqual([{id: 3, index: 2}]);
    });

    it('massSave_givenSeveralPullsTheServerNoLongerHas_savesTheOrderOfTheRestOnce', () => {
        // Arrange
        const pulls = [1, 2, 3, 4, 5, 6].map(id => buildKillZone(id, id));
        const group = buildGroup(pulls);
        pulls.forEach(pull => pull.localDelete.mockImplementation(massDelete => completeDelete(group, pull, massDelete)));
        group.massSave(['index']);

        // Act
        ajaxCalls[0].success({enemy_forces: 0, killzone_ids: [1, null, 3, null, null, 6]});

        // Assert
        expect(Object.values(group.objects).map(pull => [pull.id, pull.index])).toEqual([[1, 1], [3, 2], [6, 3]]);
        expect(ajaxCalls).toHaveLength(2);
        expect(ajaxCalls[1].data.killzones).toEqual([{id: 3, index: 2}, {id: 6, index: 3}]);
        expect(showErrorNotification).not.toHaveBeenCalled();
    });

    it.each([
        {name: 'every pull', ids: [1, 2, 3], answer: [null, null, null]},
        {name: 'the only pull', ids: [1], answer: [null]},
        {name: 'every pull but one added since', ids: [1, 2, 9], answer: [null, null, 9]},
    ])('massSave_givenTheServerHasNoneOfThePulls_keepsThePageAndAsksForAReload ($name)', ({ids, answer}) => {
        // Arrange
        const pulls = ids.map((id, position) => buildKillZone(id, position + 1));
        const group = buildGroup(pulls);
        const refreshPaths = vi.fn();
        group.manager.getKillZonePathMapObjectGroup = () => ({refresh: refreshPaths});
        group.massSave(['index']);

        // Act
        ajaxCalls[0].success({enemy_forces: 0, killzone_ids: answer, killzone_paths: []});

        // Assert
        expect(Object.values(group.objects)).toEqual(pulls);
        pulls.forEach(pull => {
            expect(pull.localDelete).not.toHaveBeenCalled();
            expect(pull.onSaveSuccess).not.toHaveBeenCalled();
        });
        expect(refreshPaths).not.toHaveBeenCalled();
        expect(showErrorNotification.mock.calls).toEqual([['js.killzone_route_replaced']]);
        expect(ajaxCalls).toHaveLength(1);
    });

    it('massSave_givenTheOnlySavedPullIsGoneButOthersAreLeft_removesThatPull', () => {
        // Arrange - somebody else deleted the last pull while its new order was on its way
        const last = buildKillZone(3, 3);
        const group = buildGroup([buildKillZone(1, 1), buildKillZone(2, 2), last]);
        last.localDelete.mockImplementation(massDelete => completeDelete(group, last, massDelete));
        group.massSave(['index'], null, [last]);

        // Act
        ajaxCalls[0].success({enemy_forces: 0, killzone_ids: [null]});

        // Assert
        expect(Object.values(group.objects).map(pull => pull.id)).toEqual([1, 2]);
        expect(ajaxCalls).toHaveLength(1);
        expect(showErrorNotification).not.toHaveBeenCalled();
    });

    it('massSave_givenEverySavedPullIsGoneButOthersAreLeft_removesThosePulls', () => {
        // Arrange - somebody else deleted the last two pulls while their new order was on its way
        const deleted = [buildKillZone(3, 3), buildKillZone(4, 4)];
        const group = buildGroup([buildKillZone(1, 1), buildKillZone(2, 2), ...deleted]);
        deleted.forEach(pull => pull.localDelete.mockImplementation(massDelete => completeDelete(group, pull, massDelete)));
        group.massSave(['index'], null, deleted);

        // Act
        ajaxCalls[0].success({enemy_forces: 0, killzone_ids: [null, null]});

        // Assert
        expect(Object.values(group.objects).map(pull => pull.id)).toEqual([1, 2]);
        expect(showErrorNotification).not.toHaveBeenCalled();
    });

    it('massSave_givenTheRouteWasReplaced_sendsNothingAndCompletes', () => {
        // Arrange
        const onComplete = vi.fn();
        const group = buildGroup([buildKillZone(1, 1)]);
        group._isRouteReplaced = true;

        // Act
        group.massSave(['color'], onComplete);
        group.deleteAll();

        // Assert
        expect(ajaxCalls).toEqual([]);
        expect(onComplete).toHaveBeenCalledTimes(1);
        expect(showErrorNotification.mock.calls).toEqual(Array(2).fill(['js.killzone_route_replaced']));
    });

    it('massSave_givenAPullTheServerNoLongerHas_ignoresLinesThatStillLeadToIt', () => {
        // Arrange
        const killZonePathGroup = {refresh: vi.fn()};
        const group = buildGroup([buildKillZone(1, 1), buildKillZone(2, 2)]);
        group.manager.getKillZonePathMapObjectGroup = () => killZonePathGroup;
        group.massSave(['index']);

        // Act
        ajaxCalls[0].success({enemy_forces: 0, killzone_ids: [1, null], killzone_paths: [{points: [], from_kill_zone_id: 1, to_kill_zone_id: 2}]});

        // Assert
        expect(killZonePathGroup.refresh).not.toHaveBeenCalled();
    });

    it('massSave_givenAPullTheServerNoLongerHasWhoseOwnDeleteIsInFlight_leavesItToThatDelete', () => {
        // Arrange
        const gone = buildKillZone(2, 2);
        const group = buildGroup([buildKillZone(1, 1), gone]);
        group.massSave(['index']);
        gone._isDeleteInFlight = true;

        // Act
        ajaxCalls[0].success({enemy_forces: 0, killzone_ids: [1, null]});

        // Assert
        expect(gone.onSaveSuccess).not.toHaveBeenCalled();
        expect(gone.localDelete).not.toHaveBeenCalled();
    });

    it('onObjectDeleted_givenTwoPullsDeletedInQuickSuccession_neverSavesAPullBeingDeletedAndEndsContiguous', () => {
        // Arrange
        const first = buildKillZone(1, 1);
        const deletedFirst = buildKillZone(2, 2);
        const deletedSecond = buildKillZone(3, 3);
        const fourth = buildKillZone(4, 4);
        const fifth = buildKillZone(5, 5);
        const group = buildGroup([first, deletedFirst, deletedSecond, fourth, fifth]);
        deletedFirst._isDeleteInFlight = true;
        deletedSecond._isDeleteInFlight = true;

        // Act
        completeDelete(group, deletedFirst);
        completeDelete(group, deletedSecond);

        // Assert
        expect(ajaxCalls).toHaveLength(2);
        expect(ajaxCalls[0].data.killzones).toEqual([{id: 4, index: 3}, {id: 5, index: 4}]);
        expect(ajaxCalls[1].data.killzones).toEqual([{id: 4, index: 2}, {id: 5, index: 3}]);
        expect([first, fourth, fifth].map(killZone => killZone.getIndex())).toEqual([1, 2, 3]);
    });

    it('onObjectDeleted_givenALaterPull_savesOnlyItsIndexAndColor', () => {
        // Arrange - this client has not received the chained flag and the enemy somebody else just added
        const deleted = buildKillZone(1, 1);
        const later = buildKillZone(2, 2);
        const attributes = {color: '#ff0000', chained: 0, enemies: [], description: ''};
        later.getSaveData = (fields) => Object.fromEntries(
            Object.entries({id: later.id, index: later.index, ...attributes})
                .filter(([name]) => fields === '*' || name === 'id' || fields.includes(name)),
        );
        const group = buildGroup([deleted, later]);

        // Act
        completeDelete(group, deleted);

        // Assert
        expect(ajaxCalls).toHaveLength(1);
        expect(ajaxCalls[0].data.killzones).toEqual([{id: 2, index: 1, color: '#ff0000'}]);
    });

    it('onObjectDeleted_givenLaterPullsWithTheSameIndex_numbersThemInTheOrderOfTheirIds', () => {
        // Arrange - the pull with the highest id reached this client first
        const deleted = buildKillZone(1, 1);
        const pulls = [buildKillZone(9, 2), buildKillZone(5, 2), buildKillZone(7, 2)];
        const group = buildGroup([deleted, ...pulls]);

        // Act
        completeDelete(group, deleted);

        // Assert
        expect(pulls.map(pull => [pull.id, pull.index])).toEqual([[9, 3], [5, 1], [7, 2]]);
    });

    it.each([
        {page: 'edit', edit: true, requests: 1},
        {page: 'view', edit: false, requests: 0},
    ])('onObjectDeleted_givenALaterPull_renumbersItAndSavesOnlyOnAnEditPage ($page page)', ({edit, requests}) => {
        // Arrange
        const deleted = buildKillZone(1, 1);
        const later = buildKillZone(2, 2);
        const group = buildGroup([deleted, later]);
        group.manager.map.options.edit = edit;

        // Act
        completeDelete(group, deleted);

        // Assert
        expect(later.index).toBe(1);
        expect(ajaxCalls).toHaveLength(requests);
    });

    it('onObjectDeleted_givenPullsMassDeletedOutOfIndexOrder_savesNone', () => {
        // Arrange
        const first = buildKillZone(1, 1);
        const second = buildKillZone(2, 3);
        const third = buildKillZone(3, 2);
        const group = buildGroup([first, second, third]);

        // Act
        for (const killZone of [third, second, first]) {
            killZone._deleted = true;
            group._onObjectDeleted({context: killZone, data: {mass_delete: true}});
        }

        // Assert
        expect(group.objects).toEqual({});
        expect(ajaxCalls).toHaveLength(0);
    });

    it('onObjectDeleted_givenAMassDelete_tellsTheGroupsListenersSo', () => {
        // Arrange
        const deletedOneByOne = buildKillZone(1, 1);
        const massDeleted = buildKillZone(2, 2);
        const group = buildGroup([deletedOneByOne, massDeleted]);

        // Act
        group._onObjectDeleted({context: massDeleted, data: {mass_delete: true}});
        group._onObjectDeleted({context: deletedOneByOne, data: {mass_delete: false}});

        // Assert
        const deletedSignals = group.signal.mock.calls.filter(([name]) => name === 'object:deleted');
        expect(deletedSignals.map(([, data]) => data.mass_delete)).toEqual([true, false]);
    });

    it('onObjectDeleted_givenAPullTheGroupListensTo_stopsListeningToEveryPullSignal', () => {
        // Arrange
        const killZone = buildKillZone(1, 1);
        const group = buildGroup([]);
        group._createMapObject = () => killZone;
        group._createNewMapObject(1, null, {});
        const registered = killZone.register.mock.calls.map(([name]) => name).filter(name => name.startsWith('killzone:'));

        // Act
        completeDelete(group, killZone);

        // Assert
        const unregistered = killZone.unregister.mock.calls.map(([name]) => name).filter(name => name.startsWith('killzone:'));
        expect(registered.length).toBeGreaterThan(0);
        expect(unregistered.toSorted()).toEqual(registered.toSorted());
    });
});
