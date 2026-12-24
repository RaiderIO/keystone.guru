import {c} from '../constants.ts';
import {compareKillZoneOrder} from '../models/killzoneorder.ts';
import {KillZoneMapObjectGroup} from './killzonemapobjectgroup.ts';

/**
 * @param {number} id
 * @param {number} index
 * @returns {Object}
 */
function buildKillZone(id, index) {
    return {id, index, color: `#00000${id}`, save: vi.fn()};
}

describe('KillZoneMapObjectGroup createNewPull', () => {
    const previous = {};
    let group;

    beforeEach(() => {
        ['_', 'getState'].forEach(name => previous[name] = globalThis[name]);
        globalThis._ = require('lodash');
        globalThis.getState = () => ({getMapContext: () => ({getPullGradientApplyAlways: () => false})});
        vi.spyOn(c.map.killzone.polygonOptions, 'color').mockReturnValue('#ffffff');

        // Without the constructor, which wants a real map
        group = Object.create(KillZoneMapObjectGroup.prototype);
        group.names = ['killzone'];
        group.signal = vi.fn();
        vi.spyOn(group, 'massSave').mockImplementation(() => {});
        vi.spyOn(group, 'loadMapObject').mockImplementation(({index}) => group.objects.new = buildKillZone(-1, index));
    });

    afterEach(() => {
        vi.restoreAllMocks();
        vi.unstubAllGlobals();
        Object.assign(globalThis, previous);
    });

    /** @param {Object[]} killZones */
    function setPulls(killZones) {
        group.objects = Object.fromEntries(killZones.map(killZone => [`killzone-${killZone.id}`, killZone]));
    }

    /** @returns {number[]} The ids of the pulls as the route shows them, -1 for the new one */
    function shownIds() {
        return Object.values(group.objects).sort(compareKillZoneOrder).map(killZone => killZone.id);
    }

    it.each([
        {name: 'no shared index', indexes: [1, 2, 3], after: 2, order: [1, 2, -1, 3], moved: {3: 4}},
        {name: 'the first of two that share an index', indexes: [1, 2, 2, 3], after: 2, order: [1, 2, -1, 3, 4], moved: {3: 4, 4: 5}},
        {name: 'the last of two that share an index', indexes: [1, 2, 2, 3], after: 3, order: [1, 2, 3, -1, 4], moved: {4: 4}},
        {name: 'the first of three that share an index', indexes: [1, 1, 1, 2], after: 1, order: [1, -1, 2, 3, 4], moved: {2: 3, 3: 3, 4: 4}},
        {name: 'the last pull', indexes: [1, 2, 2], after: 3, order: [1, 2, 3, -1], moved: {}},
    ])('createNewPull_givenAPullToFollow_placesItDirectlyBehindThatPull ($name)', ({indexes, after, order, moved}) => {
        // Arrange
        setPulls(indexes.map((index, position) => buildKillZone(position + 1, index)));

        // Act
        const newPull = group.createNewPull([], group.objects[`killzone-${after}`]);

        // Assert
        expect(shownIds()).toEqual(order);
        // A pull that is saved later gets a higher id, so only its own index keeps this place
        expect(Object.values(group.objects).filter(killZone => killZone.index === newPull.index)).toEqual([newPull]);
        const saved = group.massSave.mock.calls.flatMap(([, , killZones]) => killZones);
        expect(Object.fromEntries(saved.map(killZone => [killZone.id, killZone.index]))).toEqual(moved);
        expect(newPull.save).toHaveBeenCalledTimes(1);
    });

    it('createNewPull_givenTheRouteWasReplaced_addsNoPullAndAsksForAReload', () => {
        // Arrange
        vi.stubGlobal('showErrorNotification', vi.fn());
        setPulls([buildKillZone(1, 1), buildKillZone(2, 2)]);
        group._isRouteReplaced = true;

        // Act
        const newPull = group.createNewPull([], group.objects['killzone-1']);

        // Assert
        expect(newPull).toBeNull();
        expect(shownIds()).toEqual([1, 2]);
        expect(group.objects['killzone-2'].index).toBe(2);
        expect(showErrorNotification.mock.calls).toEqual([['js.killzone_route_replaced']]);
    });

    it.each([
        {name: 'lowest id first', keyOrder: [1, 2, 3]},
        {name: 'highest id first', keyOrder: [3, 2, 1]},
    ])('createNewPull_givenTheLastPullsShareAnIndex_followsTheLastShown ($name)', ({keyOrder}) => {
        // Arrange
        const indexes = {1: 1, 2: 2, 3: 2};
        setPulls(keyOrder.map(id => buildKillZone(id, indexes[id])));

        // Act
        group.createNewPull();

        // Assert
        expect(shownIds()).toEqual([1, 2, 3, -1]);
        expect(group.massSave).not.toHaveBeenCalled();
        expect(c.map.killzone.polygonOptions.color).toHaveBeenCalledWith('#000003');
    });

    describe('with the gradient always applied', () => {
        beforeEach(() => {
            globalThis.getState = () => ({
                getMapContext: () => ({getPullGradientApplyAlways: () => true}),
                getPullGradientHandlers: () => [[0, '#ff0000'], [100, '#0000ff']],
            });
        });

        it.each([
            // Each saved color is the one of that place among four pulls on this gradient
            {name: 'last', after: null, colors: ['#ff0000', '#aa0055', '#5500aa'], fields: ['color'], saved: {2: [2, '#bf0040'], 3: [3, '#800080']}},
            {name: 'last, one pull already right', after: null, colors: ['#ff0000', '#BF0040', '#5500aa'], fields: ['color'], saved: {3: [3, '#800080']}},
            {name: 'between others', after: 2, colors: ['#ff0000', '#aa0055', '#5500aa'], fields: ['color', 'index'], saved: {2: [2, '#bf0040'], 3: [4, '#4000bf']}},
            {name: 'between others, the moved pull already right', after: 2, colors: ['#ff0000', '#aa0055', '#4000bf'], fields: ['color', 'index'], saved: {2: [2, '#bf0040'], 3: [4, '#4000bf']}},
        ])('createNewPull_givenOtherPullsChange_savesThoseInOneRequest ($name)', ({after, colors, fields, saved}) => {
            // Arrange
            setPulls(colors.map((color, position) => ({...buildKillZone(position + 1, position + 1), color})));

            // Act
            const newPull = group.createNewPull([], group.objects[`killzone-${after}`]);

            // Assert
            expect(group.massSave).toHaveBeenCalledTimes(1);
            const [savedFields, , savedPulls] = group.massSave.mock.calls[0];
            expect(savedFields).toEqual(fields);
            expect(Object.fromEntries(savedPulls.map(({id, index, color}) => [id, [index, color]]))).toEqual(saved);
            expect(newPull.save).toHaveBeenCalledTimes(1);
        });

        it.each([
            {name: 'no other pulls', colors: []},
            {name: 'every pull already right', colors: ['#ff0000', '#bf0040', '#800080']},
        ])('createNewPull_givenNoOtherPullChanges_savesOnlyTheNewPull ($name)', ({colors}) => {
            // Arrange
            setPulls(colors.map((color, position) => ({...buildKillZone(position + 1, position + 1), color})));

            // Act
            const newPull = group.createNewPull();

            // Assert
            expect(newPull.color).toBe(colors.length === 0 ? '#800080' : '#4000bf');
            expect(group.massSave).not.toHaveBeenCalled();
            expect(newPull.save).toHaveBeenCalledTimes(1);
        });
    });

    it('createNewPull_givenNoPulls_startsAtOne', () => {
        // Arrange
        setPulls([]);

        // Act
        const newPull = group.createNewPull();

        // Assert
        expect(newPull.index).toBe(1);
        expect(c.map.killzone.polygonOptions.color).toHaveBeenCalledWith(null);
    });
});
