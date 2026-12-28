// The map and the texts of the rows are stubs; the rows are real elements.
import {CommonMapsKillZonesSidebar} from './killzonessidebar.js';
import {RowElementKillZone} from './killzonessidebar/rowelementkillzone.js';
import {KillZone} from '../../../models/killzone.ts';
import {MapObject} from '../../../models/mapobject.ts';
const jQuery = require('jquery');
const _      = require('lodash');

globalThis.Sidebar = class {};

describe('CommonMapsKillZonesSidebar pull order', () => {
    let previousJquery;
    let previousLodash;
    let previousGetState;
    let sidebar;
    let killZones;
    let killZoneMapObjectGroup;

    /** @returns {number[]} */
    function shownIds() {
        return [...document.querySelectorAll('.map_killzonessidebar_killzone')].map((row) => Number(row.dataset.id));
    }

    /**
     * @param {number} id
     * @returns {HTMLElement}
     */
    function row(id) {
        return document.querySelector(`[data-id="${id}"]`);
    }

    /**
     * What a message about another user's change does.
     * @param {number} id
     * @param {number} index
     */
    function receiveIndex(id, index) {
        const killZone = killZones.find((candidate) => candidate.id === id);
        killZone.index = index;
        sidebar._onKillZoneStateChanged(killZone, MapObject.SIGNALS.OBJECT_CHANGED);
    }

    /**
     * Gives the sidebar rows that write down which pull they show, at which place and after how many enemy forces.
     * @returns {{refreshed: number[], updated: number[], shown: Object<number, string>}}
     */
    function useRealTexts() {
        const texts = {refreshed: [], updated: [], shown: {}};
        const show = (killZone) => {
            const before = killZones.filter((candidate) => candidate.index <= killZone.index);
            texts.shown[killZone.id] = `${killZone.index}: ${_.sumBy(before, 'forces')}`;
        };

        killZones.forEach((killZone, position) => killZone.forces = [1, 10, 100, 1000][position]);
        delete sidebar._refreshKillZone;
        delete sidebar._updatePullTexts;
        sidebar.pullWorkBench = {isActive: () => false, isOpenFor: () => false};
        sidebar.rowElements   = killZones.map((killZone) => Object.assign(Object.create(RowElementKillZone.prototype), {
            killZone:   killZone,
            refresh:    () => {
                texts.refreshed.push(killZone.id);
                show(killZone);
            },
            updateText: () => {
                texts.updated.push(killZone.id);
                show(killZone);
            },
        }));
        killZones.forEach(show);

        return texts;
    }

    /** @param {number} id */
    function deletePull(id) {
        killZones.splice(killZones.findIndex((killZone) => killZone.id === id), 1);
    }

    /**
     * @param {number} id
     * @returns {{originalSource: HTMLElement, cancel: Function}}
     */
    function dragEvent(id) {
        return {originalSource: row(id), cancel: vi.fn()};
    }

    beforeEach(() => {
        vi.useFakeTimers();
        previousJquery   = globalThis.$;
        previousLodash   = globalThis._;
        previousGetState = globalThis.getState;
        globalThis.$     = jQuery;
        globalThis._     = _;
        globalThis.getState = () => ({getMapContext: () => ({getPullGradientApplyAlways: () => false})});

        killZones = [10, 11, 12, 13].map((id, position) => Object.assign(Object.create(KillZone.prototype), {
            id:       id,
            index:    position + 1,
            setIndex(index) {
                this.index = index;
            },
        }));
        document.body.innerHTML = `<div id="killzones_container">${killZones
            .map((killZone) => `<div class="map_killzonessidebar_killzone" data-id="${killZone.id}"></div>`).join('')}</div>`;

        killZoneMapObjectGroup = {
            objects:           killZones,
            findMapObjectById: (id) => killZones.find((killZone) => killZone.id === id) ?? null,
            massSave:          vi.fn(),
        };

        sidebar     = new CommonMapsKillZonesSidebar('killzonessidebar', 'common/maps/killzonessidebar', {killZonesContainerSelector: '#killzones_container'});
        sidebar.map = {isRefreshingMap: () => false, mapObjectGroupManager: {getKillZoneMapObjectGroup: () => killZoneMapObjectGroup}};
        sidebar._refreshKillZone     = vi.fn();
        sidebar._updatePullTexts     = vi.fn();
        sidebar._rebuildFloorSwitches = vi.fn();
        sidebar._applyPullOrder();
        sidebar._updatePullTexts.mockClear();
        sidebar._rebuildFloorSwitches.mockClear();
    });

    afterEach(() => {
        vi.useRealTimers();
        globalThis.$        = previousJquery;
        globalThis._        = previousLodash;
        globalThis.getState = previousGetState;
    });

    test('_onKillZoneStateChanged_givenReorderByAnotherUser_movesTheRowsOnceAfterTheLastMessage', () => {
        // Act
        receiveIndex(10, 3);
        vi.advanceTimersByTime(50);
        receiveIndex(11, 1);
        vi.advanceTimersByTime(50);
        receiveIndex(12, 2);

        // Assert
        expect(shownIds()).toEqual([10, 11, 12, 13]);
        vi.advanceTimersByTime(100);
        expect(shownIds()).toEqual([11, 12, 10, 13]);
        expect(sidebar._updatePullTexts).toHaveBeenCalledTimes(1);
        expect(sidebar._rebuildFloorSwitches).toHaveBeenCalledTimes(1);
    });

    test('_onKillZoneStateChanged_givenSameIndexes_leavesTheListAlone', () => {
        // Act
        receiveIndex(11, 2);
        vi.advanceTimersByTime(100);

        // Assert
        expect(sidebar._updatePullTexts).toHaveBeenCalledTimes(1);
        expect(sidebar._rebuildFloorSwitches).not.toHaveBeenCalled();
    });

    test('_onKillZoneStateChanged_givenReorderByAnotherUser_updatesTheTextsOfAllRowsOnce', () => {
        // Arrange
        const texts = useRealTexts();

        // Act
        receiveIndex(13, 1);
        receiveIndex(10, 2);
        receiveIndex(11, 3);
        receiveIndex(12, 4);

        // Assert
        expect(texts.refreshed).toEqual([13, 10, 11, 12]);
        expect(texts.updated).toEqual([]);
        vi.advanceTimersByTime(100);
        expect(texts.updated).toEqual([10, 11, 12, 13]);
        expect(texts.shown).toEqual({13: '1: 1000', 10: '2: 1001', 11: '3: 1011', 12: '4: 1111'});

        // Act - nothing changed since
        sidebar._applyPullOrder();

        // Assert
        expect(texts.updated).toHaveLength(4);
    });

    test('_onKillZoneStateChanged_givenReorderThatIsUndoneAtOnce_showsTheTextsOfTheOldOrder', () => {
        // Arrange
        const texts = useRealTexts();
        const before = {...texts.shown};

        // Act - the last two pulls trade places and go back, and each adds up a half finished order
        receiveIndex(13, 3);
        receiveIndex(12, 4);
        receiveIndex(12, 3);
        receiveIndex(13, 4);

        // Assert
        expect(texts.shown).not.toEqual(before);
        vi.advanceTimersByTime(100);
        expect(texts.shown).toEqual(before);
        expect(sidebar._rebuildFloorSwitches).not.toHaveBeenCalled();
    });

    test('_onKillZoneStateChanged_givenReorderByAnotherUserDuringADrag_updatesTheTexts', () => {
        // Arrange
        const texts = useRealTexts();
        sidebar._dragStart();

        // Act
        receiveIndex(11, 1);
        receiveIndex(10, 2);
        vi.advanceTimersByTime(100);

        // Assert
        expect(texts.shown).toEqual({11: '1: 10', 10: '2: 11', 12: '3: 111', 13: '4: 1111'});
        expect(shownIds()).toEqual([10, 11, 12, 13]);
    });

    test('_onKillZoneSaved_givenChangeOfThePullAfterwards_updatesOnlyItsOwnRowAtOnce', () => {
        // Arrange - a pull without a row yet, which the sidebar starts to listen to
        const texts = useRealTexts();
        const [rowElement] = sidebar.rowElements.splice(0, 1);
        const listeners = {};
        killZones[0].register = (signals, listener, callback) => signals.forEach((signal) => listeners[signal] = callback);
        sidebar._addKillZone  = () => sidebar.rowElements.push(rowElement);
        sidebar._onKillZoneSaved(killZones[0]);

        // Act
        const signalName = MapObject.SIGNALS.OBJECT_CHANGED;
        listeners[signalName]({name: signalName, context: killZones[0], data: {mass_save: false}});

        // Assert
        expect(texts.refreshed).toEqual([10]);
        expect(texts.updated).toEqual([]);
    });

    test.each([
        KillZone.SIGNALS.KILLZONE_ENEMYADDED,
        KillZone.SIGNALS.KILLZONE_ENEMYREMOVED,
        KillZone.SIGNALS.KILLZONE_ENEMIESCHANGED,
    ])('_onKillZoneStateChanged_given%sDuringAReorder_updatesTheRowsAfterItAtOnce', (signalName) => {
        // Arrange
        const texts = useRealTexts();
        receiveIndex(10, 1);
        killZones[1].forces = 20;

        // Act
        sidebar._onKillZoneStateChanged(killZones[1], signalName);

        // Assert
        expect(texts.shown).toEqual({10: '1: 1', 11: '2: 21', 12: '3: 121', 13: '4: 1121'});
    });

    test('_applyPullOrder_givenDragInProgress_waitsForTheEndOfTheDrag', () => {
        // Arrange
        sidebar._dragStart();

        // Act
        receiveIndex(10, 2);
        receiveIndex(11, 1);
        vi.advanceTimersByTime(100);

        // Assert
        expect(shownIds()).toEqual([10, 11, 12, 13]);

        // Act - dropped where it was picked up
        sidebar._dragStopped(dragEvent(13));

        // Assert
        expect(shownIds()).toEqual([11, 10, 12, 13]);
        expect(killZoneMapObjectGroup.massSave).not.toHaveBeenCalled();
    });

    test('_dragStopped_givenMovedRow_savesTheOrderOfTheRows', () => {
        // Arrange
        sidebar._dragStart();
        row(12).after(row(10));

        // Act
        sidebar._dragStopped(dragEvent(10));

        // Assert
        expect(shownIds()).toEqual([11, 12, 10, 13]);
        expect(_.sortBy(killZones, 'index').map((killZone) => killZone.id)).toEqual([11, 12, 10, 13]);
        expect(killZones.map((killZone) => killZone.index).sort()).toEqual([1, 2, 3, 4]);
        expect(killZoneMapObjectGroup.massSave).toHaveBeenCalledExactlyOnceWith(['index', 'color'], expect.any(Function));
    });

    test('_dragStopped_givenReorderByAnotherUserDuringTheDrag_keepsBothMoves', () => {
        // Arrange - the user drags the first pull behind the third, while somebody moves the last pull to the top
        sidebar._dragStart();
        row(12).after(row(10));
        receiveIndex(10, 2);
        receiveIndex(11, 3);
        receiveIndex(12, 4);
        receiveIndex(13, 1);

        // Act
        sidebar._dragStopped(dragEvent(10));

        // Assert
        expect(shownIds()).toEqual([13, 11, 12, 10]);
        expect(_.sortBy(killZones, 'index').map((killZone) => killZone.id)).toEqual([13, 11, 12, 10]);
    });

    test('_dragStop_givenPullDeletedDuringTheDrag_dropsItsRow', () => {
        // Arrange
        sidebar._dragStart();
        const event = dragEvent(11);
        deletePull(11);

        // Act
        sidebar._dragStop(event);
        sidebar._dragStopped(event);

        // Assert
        expect(event.cancel).toHaveBeenCalledTimes(1);
        expect(shownIds()).toEqual([10, 12, 13]);
        expect(killZoneMapObjectGroup.massSave).not.toHaveBeenCalled();
    });

    test('_dragStop_givenExistingPull_leavesTheDropToDraggable', () => {
        // Arrange
        sidebar._dragStart();
        const event = dragEvent(11);

        // Act
        sidebar._dragStop(event);

        // Assert
        expect(event.cancel).not.toHaveBeenCalled();
        expect(shownIds()).toEqual([10, 11, 12, 13]);
    });

    test('_getPullRows_givenDraggedRow_leavesOutItsOriginalAndItsMirror', () => {
        // Arrange
        row(10).insertAdjacentHTML('beforebegin', '<div class="map_killzonessidebar_killzone draggable--original" data-id="13"></div>');
        row(10).insertAdjacentHTML('beforebegin', '<div class="map_killzonessidebar_killzone draggable-mirror" data-id="13"></div>');

        // Act
        const result = sidebar._getPullRows();

        // Assert
        expect([...result.keys()]).toEqual([10, 11, 12, 13]);
    });
});
