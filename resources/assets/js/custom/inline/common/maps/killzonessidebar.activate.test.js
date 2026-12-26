// Runs the real activate(): the subscriptions are what is tested. The rows are bare elements, Draggable is a fake.
import {CommonMapsKillZonesSidebar} from './killzonessidebar.js';
import {KillZone} from '../../../models/killzone.ts';
const jQuery = require('jquery');
const _      = require('lodash');
const {fakeEmitterOf} = require('../../../../test/signals');

describe('CommonMapsKillZonesSidebar.activate', () => {
    let sidebar;
    let killZoneMapObjectGroup;
    let dragListeners;

    /** @returns {number[]} */
    function shownIds() {
        return [...document.querySelectorAll('.map_killzonessidebar_killzone')].map((row) => Number(row.dataset.id));
    }

    /**
     * @param {number} id
     * @param {number} index
     * @returns {KillZone}
     */
    function makePull(id, index) {
        return Object.assign(Object.create(KillZone.prototype), {
            id:         id,
            index:      index,
            register:   vi.fn(),
            unregister: vi.fn(),
            setIndex(newIndex) {
                this.index = newIndex;
            },
        });
    }

    /** @param {KillZone[]} pulls In the order they reached this client in */
    function activateWith(pulls) {
        pulls.forEach((pull) => (killZoneMapObjectGroup.objects[`killzone-${pull.id}`] = pull));
        sidebar.activate();
        vi.advanceTimersByTime(100);
        sidebar._rebuildFloorSwitches.mockClear();
    }

    beforeEach(() => {
        vi.useFakeTimers();
        document.body.innerHTML = '<div id="killzones_container"></div>';
        dragListeners           = {};
        vi.stubGlobal('$', jQuery);
        vi.stubGlobal('_', _);
        vi.stubGlobal('Sidebar', class {
            activate() {}
        });
        vi.stubGlobal('Draggable', {
            Sortable: class {
                on(name, listener) {
                    dragListeners[name] = listener;
                }
            },
        });

        killZoneMapObjectGroup = Object.assign(fakeEmitterOf('KillZoneMapObjectGroup'), {
            objects:           {},
            isInitialized:     () => true,
            findMapObjectById: (id) => killZoneMapObjectGroup.objects[`killzone-${id}`] ?? null,
            massSave:          vi.fn(),
        });
        const map = Object.assign(fakeEmitterOf('DungeonMap'), {
            options:               {edit: true},
            isRefreshingMap:       () => false,
            mapObjectGroupManager: {getKillZoneMapObjectGroup: () => killZoneMapObjectGroup},
        });
        const state = Object.assign(fakeEmitterOf('StateManager'), {
            getDungeonMap: () => map,
            getMapContext: () => ({getPullGradientApplyAlways: () => false}),
        });
        vi.stubGlobal('getState', () => state);

        sidebar = new CommonMapsKillZonesSidebar('killzonessidebar', 'common/maps/killzonessidebar', {killZonesContainerSelector: '#killzones_container'});
        sidebar.pullWorkBench          = {activate: vi.fn(), isActive: () => false};
        sidebar._updatePullTexts       = vi.fn();
        sidebar._rebuildFloorSwitches  = vi.fn();
        sidebar._getRowElementKillZone = (killZone) => document.querySelector(`[data-id="${killZone.id}"]`);
        sidebar._addKillZone           = (killZone) => jQuery('#killzones_container').append(`<div class="map_killzonessidebar_killzone" data-id="${killZone.id}"></div>`);
        sidebar._removeKillZone        = (killZone) => sidebar._getRowElementKillZone(killZone).remove();
    });

    afterEach(() => {
        sidebar.cleanup();
        vi.useRealTimers();
        vi.unstubAllGlobals();
    });

    test('activate_givenPullsWithTheSameIndex_showsThemInTheOrderOfTheirIds', () => {
        // Arrange
        const pulls = [makePull(13, 2), makePull(12, 2), makePull(11, 1)];
        pulls.forEach((pull) => (killZoneMapObjectGroup.objects[`killzone-${pull.id}`] = pull));

        // Act
        sidebar.activate();

        // Assert
        expect(shownIds()).toEqual([11, 12, 13]);
        expect(sidebar._rebuildFloorSwitches).toHaveBeenCalledTimes(1);
    });

    test('activate_givenPullsInOrder_leavesTheFloorSwitchesAlone', () => {
        // Arrange
        killZoneMapObjectGroup.objects = {'killzone-11': makePull(11, 1), 'killzone-12': makePull(12, 2)};

        // Act
        sidebar.activate();
        vi.advanceTimersByTime(100);

        // Assert
        expect(shownIds()).toEqual([11, 12]);
        expect(sidebar._rebuildFloorSwitches).not.toHaveBeenCalled();
    });

    test('activate_givenAnotherUserInsertsAPull_putsItsRowInPlace', () => {
        // Arrange
        activateWith([makePull(11, 1), makePull(12, 3)]);
        const pull = makePull(13, 2);
        killZoneMapObjectGroup.objects['killzone-13'] = pull;

        // Act
        killZoneMapObjectGroup.signal('object:add', {object: pull});
        vi.advanceTimersByTime(100);

        // Assert
        expect(shownIds()).toEqual([11, 13, 12]);
    });

    test('activate_givenAPullIsDeleted_appliesTheOrderOfTheOthers', () => {
        // Arrange
        activateWith([makePull(11, 1), makePull(12, 2), makePull(13, 3)]);
        const {'killzone-11': deleted, ...others} = killZoneMapObjectGroup.objects;
        killZoneMapObjectGroup.objects = others;
        others['killzone-12'].index = 2;
        others['killzone-13'].index = 1;

        // Act
        killZoneMapObjectGroup.signal('object:deleted', {object: deleted, mass_delete: true});
        vi.advanceTimersByTime(100);

        // Assert
        expect(shownIds()).toEqual([13, 12]);
    });

    test('activate_givenARowIsDragged_holdsBackOtherOrdersAndSavesTheDrop', () => {
        // Arrange
        activateWith([makePull(11, 1), makePull(12, 2), makePull(13, 3)]);
        const [first, second, third] = document.querySelectorAll('.map_killzonessidebar_killzone');

        // Act - somebody else swaps the last two pulls while the first is dragged to the bottom
        dragListeners['drag:start']?.();
        killZoneMapObjectGroup.objects['killzone-12'].index = 3;
        killZoneMapObjectGroup.objects['killzone-13'].index = 2;
        sidebar._applyPullOrder();
        const idsDuringDrag = shownIds();
        third.after(first);
        dragListeners['drag:stop']?.({originalSource: first, cancel: vi.fn()});
        dragListeners['drag:stopped']?.({originalSource: first});

        // Assert
        expect(idsDuringDrag).toEqual([11, 12, 13]);
        expect(second.isConnected).toBe(true);
        expect(shownIds().indexOf(11)).toBeGreaterThan(0);
        expect(killZoneMapObjectGroup.massSave).toHaveBeenCalledExactlyOnceWith(['index', 'color'], expect.any(Function));
    });

    test('_rebuildFloorSwitches_givenPullsWithTheSameIndex_comparesThemInTheOrderOfTheirIds', () => {
        // Arrange - in the order of their ids, the pulls change floors once
        const floorIds = {11: [1], 12: [1], 13: [2]};
        activateWith([11, 13, 12].map((id) => Object.assign(makePull(id, 1), {enemies: [id], getFloorIds: () => floorIds[id]})));
        Object.assign(getState(), {
            getPullsSidebarFloorSwitchVisibility: () => true,
            getMapContext:                        () => ({getDefaultFloor: () => ({id: 1}), getFloorById: (id) => ({id: id})}),
        });
        sidebar._addFloorSwitch = vi.fn();

        // Act
        CommonMapsKillZonesSidebar.prototype._rebuildFloorSwitches.call(sidebar);

        // Assert
        expect(sidebar._addFloorSwitch.mock.calls.map(([killZone, floor]) => [killZone.id, floor.id])).toEqual([[11, 1], [13, 2]]);
    });

    test('cleanup_givenAnOrderIsStillPending_doesNotApplyIt', () => {
        // Arrange
        activateWith([makePull(11, 1), makePull(12, 2)]);
        killZoneMapObjectGroup.objects['killzone-11'].index = 3;
        sidebar._schedulePullOrder();

        // Act
        sidebar.cleanup();
        vi.advanceTimersByTime(100);

        // Assert
        expect(shownIds()).toEqual([11, 12]);
    });
});
