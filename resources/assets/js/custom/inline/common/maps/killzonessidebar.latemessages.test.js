// The sidebar, the pulls, their group and the handler of the messages are the real ones. Stand-ins: the drawing on the
// map, the content of the rows, and the server, which answers only when a test says so.
import {fakeMapObjectGroupManager} from '#test/fixtures/mapObjectGroupManager';
import {MAP_OBJECT_GROUP_ENEMY, MAP_OBJECT_GROUP_KILLZONE} from '../../../constants.ts';
import {DungeonMap} from '../../../dungeonmap.ts';
import {KillZoneChangedHandler} from '../../../echo/messagehandler/listen/models/killzone/changed.ts';
import {MapContext} from '../../../mapcontext/mapcontext.ts';
import {KillZoneMapObjectGroup} from '../../../mapobjectgroups/killzonemapobjectgroup.ts';
import {KillZone} from '../../../models/killzone.ts';
import {MapObject} from '../../../models/mapobject.ts';
import {Signalable} from '../../../signalable.ts';
import {StateManager} from '../../../statemanager.ts';
import {CommonMapsKillZonesSidebar} from './killzonessidebar.js';

const jQuery = require('jquery');
const lodash = require('lodash');

globalThis.Sidebar = class {};

const PULL_IDS = [1, 2, 3, 4, 5, 6, 7, 8, 9, 10];
// Anna moves the last pull to the top, and the server sends one message per pull
const ANNAS_ORDER = [10, 1, 2, 3, 4, 5, 6, 7, 8, 9];

/**
 * @param {Object} signals The signals of the class it stands in for
 * @returns {Signalable}
 */
function signalableWith(signals) {
    return new (class extends Signalable {
        static SIGNALS = signals;
    })();
}

describe('CommonMapsKillZonesSidebar late messages', () => {
    const previous = {};
    let requests;
    let group;
    let sidebar;
    let handler;

    beforeEach(() => {
        vi.useFakeTimers();
        ['$', '_', 'getState'].forEach((name) => previous[name] = globalThis[name]);
        globalThis.$ = jQuery;
        globalThis._ = lodash;
        requests = [];
        vi.spyOn(jQuery, 'ajax').mockImplementation((options) => requests.push({
            ...options,
            sent: JSON.parse(JSON.stringify(options.data)),
        }));
        vi.spyOn(console, 'log').mockImplementation(() => {});

        const mapContext = Object.assign(signalableWith(MapContext.SIGNALS), {
            getPublicKey: () => 'abcdefg',
            getPullGradientApplyAlways: () => false,
        });
        const state = Object.assign(signalableWith(StateManager.SIGNALS), {
            getMapContext: () => mapContext,
            getUser: () => ({public_key: 'ben'}),
            getCurrentFloor: () => ({id: 1}),
            isEchoEnabled: () => false,
            isMapAdmin: () => false,
            getMapZoomLevel: () => 1,
            getPullGradientHandlers: () => [[0, '#222222'], [100, '#222222']],
        });
        globalThis.getState = () => state;

        const map = Object.assign(Object.create(DungeonMap.prototype), new Signalable(), {
            options: {edit: true, noUI: true, factions: [], teemingOptions: []},
            leafletMap: {closePopup: () => {}, hasLayer: () => false, addLayer: () => {}, removeLayer: () => {}},
            isRefreshingMap: () => false,
        });
        const pathGroup = {scheduleFetchAndRefresh: () => {}, refresh: () => {}};
        map.mapObjectGroupManager = fakeMapObjectGroupManager((name) => ({
            [MAP_OBJECT_GROUP_ENEMY]: {objects: {}, findMapObjectById: () => null},
            [MAP_OBJECT_GROUP_KILLZONE]: group,
        }[name] ?? pathGroup));
        map.mapObjectGroupManager.map = map;

        vi.spyOn(KillZone.prototype, '_createVisual').mockReturnValue({redraw: () => {}, remove: () => {}, setChained: () => {}});
        vi.spyOn(KillZone.prototype, 'bindTooltip').mockImplementation(() => {});
        vi.spyOn(KillZoneMapObjectGroup.prototype, 'setMapObjectVisibility').mockImplementation(() => {});

        group = new KillZoneMapObjectGroup(map.mapObjectGroupManager, true);
        PULL_IDS.forEach((id) => group.loadMapObject(pullAsSent(id, id)));
        handler = new KillZoneChangedHandler({map});

        document.body.innerHTML = `<div id="killzones_container">${PULL_IDS
            .map((id) => `<div class="map_killzonessidebar_killzone" data-id="${id}"></div>`).join('')}</div>`;
        sidebar = new CommonMapsKillZonesSidebar('killzonessidebar', 'common/maps/killzonessidebar', {killZonesContainerSelector: '#killzones_container'});
        sidebar.map = map;
        sidebar._updatePullTexts = () => {};
        sidebar._rebuildFloorSwitches = () => {};
        sidebar.pullWorkBench = {isActive: () => false, isOpenFor: () => false};
        pulls().forEach((pull) => pull.register(MapObject.SIGNALS.OBJECT_CHANGED, sidebar, (event) => {
            if (!event.data.mass_save) {
                sidebar._onKillZoneStateChanged(pull, event.name);
            }
        }));
        sidebar._applyPullOrder();
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.restoreAllMocks();
        Object.assign(globalThis, previous);
    });

    /** @returns {KillZone[]} */
    function pulls() {
        return Object.values(group.objects);
    }

    /**
     * @param {number} id
     * @returns {KillZone}
     */
    function pull(id) {
        return group.findMapObjectById(id);
    }

    /** What the server sends of a pull */
    function pullAsSent(id, index, attributes = {}) {
        return {
            id, index, color: '#111111', description: '', floor_id: null, lat: null, lng: null,
            chained: false, enemies: [], spells: [], ...attributes,
        };
    }

    /**
     * @param {number[]} order The order Anna saved
     * @param {number[]} ids The pulls whose message arrives now
     * @param {number|undefined} revision
     * @param {Object} attributes
     */
    function receive(order, ids, revision, attributes = {}) {
        ids.forEach((id) => handler.onReceive({
            context_route_key: 'abcdefg',
            user: {public_key: 'anna', name: 'Anna', color: '#ffffff'},
            model: pullAsSent(id, order.indexOf(id) + 1, attributes),
            model_class: 'KillZone',
            order_revision: revision,
        }));
    }

    /**
     * Drags the row of a pull behind another one and drops it there.
     * @param {number} id
     * @param {number} behindId
     */
    function drop(id, behindId) {
        vi.advanceTimersByTime(100);
        const row = (rowId) => document.querySelector(`[data-id="${rowId}"]`);
        sidebar._dragStart();
        row(behindId).after(row(id));
        sidebar._dragStopped({originalSource: row(id)});
    }

    /**
     * @param {Object} request A mass save
     * @param {number|undefined} revision
     */
    function answer(request, revision) {
        const ids = request.sent.killzones.map((killZone) => killZone.id);
        request.success({
            killzone_ids: ids,
            killzone_order_revisions: revision === undefined ? undefined : ids.map(() => revision),
            killzone_paths: [],
        });
        request.complete();
    }

    /** @param {Object} request */
    function fail(request) {
        request.complete();
    }

    /** @returns {number[]} The order a mass save sent */
    function sentOrder(request) {
        return lodash.sortBy(request.sent.killzones, 'index').map((killZone) => killZone.id);
    }

    /** @returns {{rows: number[], indexes: number[]}} The order of the rows, and of the pulls behind them */
    function shownOrder() {
        vi.advanceTimersByTime(100);

        return {
            rows: [...document.querySelectorAll('.map_killzonessidebar_killzone')].map((row) => Number(row.dataset.id)),
            indexes: lodash.sortBy(pulls(), 'index').map((killZone) => killZone.id),
        };
    }

    /** @param {number[]} order */
    function both(order) {
        return {rows: order, indexes: order};
    }

    test('onReceive_givenMessagesOfAReorderFromBeforeTheLastDrop_keepsTheOrderOfTheDrop', () => {
        // Arrange
        receive(ANNAS_ORDER, [10, 1, 2, 3], 1000);
        drop(2, 5);
        answer(requests[0], 2000);

        // Act
        receive(ANNAS_ORDER, [4, 5, 6, 7, 8, 9], 1000);

        // Assert
        expect(sentOrder(requests[0])).toEqual([10, 1, 3, 4, 5, 2, 6, 7, 8, 9]);
        expect(shownOrder()).toEqual(both(sentOrder(requests[0])));
    });

    test('onReceive_givenOlderMessagesWhileTheDropIsBeingSaved_keepsTheOrderOfTheDrop', () => {
        // Arrange
        receive(ANNAS_ORDER, [10, 1, 2, 3], 1000);
        drop(2, 5);

        // Act
        receive(ANNAS_ORDER, [4, 5, 6, 7, 8, 9], 1000);
        const whileSaving = shownOrder();
        answer(requests[0], 2000);

        // Assert
        expect(whileSaving).toEqual(both(sentOrder(requests[0])));
        expect(shownOrder()).toEqual(both(sentOrder(requests[0])));
    });

    test('onReceive_givenNewerMessagesWhileTheDropIsBeingSaved_takesTheirOrderAfterTheAnswer', () => {
        // Arrange
        drop(2, 5);

        // Act - saved after the drop, and their messages overtake the answer to it
        receive(ANNAS_ORDER, PULL_IDS, 3000);
        const whileSaving = shownOrder();
        answer(requests[0], 2000);

        // Assert
        expect(whileSaving).toEqual(both(sentOrder(requests[0])));
        expect(shownOrder()).toEqual(both(ANNAS_ORDER));
    });

    test('onReceive_givenMessagesWhileADropIsBeingSavedThatFails_takesTheirOrder', () => {
        // Arrange
        drop(2, 5);
        receive(ANNAS_ORDER, PULL_IDS, 1000);

        // Act
        fail(requests[0]);

        // Assert
        expect(shownOrder()).toEqual(both(ANNAS_ORDER));
    });

    test('onReceive_givenMessagesBetweenTheAnswersToTwoDrops_keepsTheOrderOfTheLastDrop', () => {
        // Arrange
        drop(2, 5);
        drop(3, 8);
        answer(requests[0], 2000);

        // Act
        receive(ANNAS_ORDER, PULL_IDS, 2500);
        const whileSaving = shownOrder();
        answer(requests[1], 3000);

        // Assert
        expect(sentOrder(requests[1])).toEqual([1, 4, 5, 2, 6, 7, 8, 3, 9, 10]);
        expect(whileSaving).toEqual(both(sentOrder(requests[1])));
        expect(shownOrder()).toEqual(both(sentOrder(requests[1])));
    });

    test('onReceive_givenTwoReordersWhoseMessagesArriveInTheWrongOrder_keepsTheNewest', () => {
        // Arrange
        const newest = [2, 1, 3, 4, 5, 6, 7, 8, 9, 10];

        // Act
        receive(newest, PULL_IDS, 2000);
        receive(ANNAS_ORDER, PULL_IDS, 1000);

        // Assert
        expect(shownOrder()).toEqual(both(newest));
    });

    test('onReceive_givenMessageFromBeforeTheLastDrop_appliesTheRestOfIt', () => {
        // Arrange
        drop(2, 5);
        answer(requests[0], 2000);

        // Act
        receive(ANNAS_ORDER, [4], 1000, {color: '#222222', description: 'Use Bloodlust', chained: true});

        // Assert
        expect(pull(4)).toMatchObject({index: 3, color: '#111111', description: 'Use Bloodlust', chained: true});
    });

    /** @returns {string[]} The different colors of the pulls */
    function colors() {
        return lodash.uniq(pulls().map((killZone) => killZone.color));
    }

    test.each([
        ['the drop first', [0, 1]],
        ['the gradient first', [1, 0]],
    ])('applyPullGradient_givenADropThatIsBeingSavedAndAnswersWith%s_keepsTheGradient', (name, answered) => {
        // Arrange
        drop(2, 5);
        group.applyPullGradient(true);

        // Act
        answered.forEach((position) => answer(requests[position], [2000, 3000][position]));
        pull(2).save();

        // Assert
        expect(colors()).toEqual(['#222222']);
        expect(requests[2].sent).toMatchObject({id: 2, color: '#222222'});
        expect(shownOrder()).toEqual(both(sentOrder(requests[0])));
    });

    test('save_givenColorPickedWhileADropIsBeingSaved_keepsThatColorBetweenTheAnswers', () => {
        // Arrange
        drop(2, 5);
        pull(4).color = '#333333';
        pull(4).save();

        // Act
        answer(requests[0], 2000);
        const betweenTheAnswers = pull(4).color;
        requests[1].success(pullAsSent(4, 3, {color: '#333333', order_revision: 3000}));
        requests[1].complete();

        // Assert
        expect([betweenTheAnswers, pull(4).color]).toEqual(['#333333', '#333333']);
        expect(shownOrder()).toEqual(both(sentOrder(requests[0])));
    });

    test('save_givenColorAndEnemiesChangedWhileASaveIsInFlight_keepsAndSendsThatColor', () => {
        // Arrange
        pull(4).color = '#333333';
        pull(4).save();
        pull(4).color = '#555555';
        pull(4)._enemiesRevision++;

        // Act
        requests[0].success(pullAsSent(4, 4, {color: '#333333', order_revision: 1000}));
        requests[0].complete();

        // Assert
        expect(pull(4).color).toBe('#555555');
        expect(requests[1].sent).toMatchObject({id: 4, color: '#555555'});
    });

    test('save_givenOtherColorReceivedWhileTheSaveFails_takesThatColorAndDrawsThePull', () => {
        // Arrange
        vi.stubGlobal('defaultAjaxErrorFn', () => {});
        pull(4).color = '#333333';
        pull(4).save();
        receive(PULL_IDS, [4], 1000, {color: '#444444'});
        const whileSaving = pull(4).color;
        const redraw = vi.spyOn(pull(4), 'redrawConnectionsToEnemies');

        // Act
        requests[0].error({});
        requests[0].complete();

        // Assert
        expect([whileSaving, pull(4).color]).toEqual(['#333333', '#444444']);
        expect(redraw).toHaveBeenCalled();
        vi.unstubAllGlobals();
    });

    test('onReceive_givenOlderReorderAfterASavedGradient_takesItsOrderButNotItsColors', () => {
        // Arrange
        group.applyPullGradient(true);
        answer(requests[0], 2000);

        // Act
        receive(ANNAS_ORDER, PULL_IDS, 1000);

        // Assert
        expect(colors()).toEqual(['#222222']);
        expect(shownOrder()).toEqual(both(ANNAS_ORDER));
    });

    test('onReceive_givenServerThatDoesNotNumberItsSaves_appliesEveryMessage', () => {
        // Arrange
        drop(2, 5);
        answer(requests[0], undefined);

        // Act
        receive(ANNAS_ORDER, PULL_IDS, undefined);

        // Assert
        expect(shownOrder()).toEqual(both(ANNAS_ORDER));
    });

    test('save_givenPullInAHalfArrivedReorder_doesNotSendItsPlace', () => {
        // Arrange
        receive(ANNAS_ORDER, [10, 1], 1000);

        // Act
        pull(5).save();

        // Assert
        expect(requests[0].sent).not.toHaveProperty('index');
        expect(requests[0].sent).toMatchObject({id: 5, color: '#111111'});
    });

    test('save_givenNewPull_sendsItsPlace', () => {
        // Act
        group.createNewPull();

        // Assert
        expect(requests[0].sent).toMatchObject({index: 11});
    });

    test('save_givenAnswerFromBeforeAReorder_keepsTheOrderOfTheReorder', () => {
        // Arrange
        pull(10).save();
        receive(ANNAS_ORDER, PULL_IDS, 2000);

        // Act
        requests[0].success(pullAsSent(10, 10, {order_revision: 1000}));

        // Assert
        expect(shownOrder()).toEqual(both(ANNAS_ORDER));
    });
});
