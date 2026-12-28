// The workbench, the pulls, their group, the handler of the messages, the draw tool and the Bootstrap windows are the
// real ones. Stand-ins: how a pull is drawn, the colour picker, and the server, which answers only when a test says so.
import {fakeMapObjectGroupManager} from '#test/fixtures/mapObjectGroupManager';
import {MAP_OBJECT_GROUP_ENEMY, MAP_OBJECT_GROUP_KILLZONE} from '../../../../constants.ts';
import {DungeonMap} from '../../../../dungeonmap.ts';
import {KillZoneDeletedHandler} from '../../../../echo/messagehandler/listen/models/killzone/deleted.ts';
import {MapContext} from '../../../../mapcontext/mapcontext.ts';
import {DrawControls} from '../../../../mapcontrols/drawcontrols.ts';
import {KillZoneMapObjectGroup} from '../../../../mapobjectgroups/killzonemapobjectgroup.ts';
import {AddKillZoneMapState} from '../../../../mapstate/addkillzonemapstate.ts';
import {KillZone} from '../../../../models/killzone.ts';
import {Signalable} from '../../../../signalable.ts';
import {StateManager} from '../../../../statemanager.ts';
import {PullWorkBench} from './pullworkbench.js';

const jQuery = require('jquery');
const lodash = require('lodash');

const DESCRIPTION_MODAL = 'map_killzonessidebar_killzone_description_modal';
const SPELLS_MODAL = 'map_killzonessidebar_killzone_spells_modal';

const HTML = `
    <div id="map"></div>
    <div id="pull_sidebar_workbench" style="display: none;">
        <h5 id="pull_sidebar_workbench_header"></h5>
        <button id="map_killzonessidebar_killzone_has_killzone"></button>
        <button id="map_killzonessidebar_killzone_delete"><i class="fa fa-trash"></i></button>
    </div>
    <div id="${DESCRIPTION_MODAL}" class="modal fade">
        <div class="modal-dialog"><textarea id="${DESCRIPTION_MODAL}_textarea"></textarea></div>
    </div>
    <div id="${SPELLS_MODAL}" class="modal fade"><div class="modal-dialog"></div></div>`;

/**
 * @param {Object} signals The signals of the class it stands in for
 * @returns {Signalable}
 */
function signalableWith(signals) {
    return new (class extends Signalable {
        static SIGNALS = signals;
    })();
}

describe('PullWorkBench with a deleted pull', () => {
    const previous = {};
    let requests;
    let group;
    let map;
    let workBench;
    let colorPicker;
    let handler;

    beforeEach(() => {
        vi.useFakeTimers();
        ['$', 'jQuery', '_', 'getState', 'bootstrap', 'Pickr', 'refreshTooltips', 'refreshSelectPickers', 'showSuccessNotification', 'showInfoNotification', 'defaultAjaxErrorFn', 'Handlebars']
            .forEach((name) => previous[name] = globalThis[name]);
        // Bootstrap sends its events through this one
        globalThis.$ = globalThis.jQuery = jQuery;
        globalThis._ = lodash;
        globalThis.bootstrap = require('bootstrap');
        globalThis.Handlebars = require('handlebars');
        globalThis.refreshTooltips = () => {};
        globalThis.refreshSelectPickers = () => {};
        globalThis.showSuccessNotification = vi.fn();
        globalThis.showInfoNotification = vi.fn();
        globalThis.defaultAjaxErrorFn = vi.fn();
        jQuery.fn.refreshTooltips = function () {
            return this;
        };
        requests = [];
        vi.spyOn(jQuery, 'ajax').mockImplementation((options) => requests.push(options));
        vi.spyOn(console, 'log').mockImplementation(() => {});
        vi.spyOn(console, 'warn').mockImplementation(() => {});

        colorPicker = {
            on: () => colorPicker,
            hide: vi.fn(),
            setColor: () => {},
            applyColor: () => {},
            getColor: () => ({toHEXA: () => ['00', '00', '00']}),
        };
        globalThis.Pickr = {create: () => colorPicker};

        const mapContext = Object.assign(signalableWith(MapContext.SIGNALS), {getPublicKey: () => 'abcdefg'});
        const state = Object.assign(signalableWith(StateManager.SIGNALS), {
            getMapContext: () => mapContext,
            getUser: () => ({public_key: 'anna'}),
            getCurrentFloor: () => ({id: 1}),
            isEchoEnabled: () => true,
            isMapAdmin: () => false,
            getMapZoomLevel: () => 1,
            getSanitizeAllowedDomains: () => [],
            getDungeonMap: () => map,
        });
        globalThis.getState = () => state;

        document.body.innerHTML = HTML;
        const container = document.getElementById('map');
        Object.defineProperty(container, 'clientWidth', {value: 800});
        Object.defineProperty(container, 'clientHeight', {value: 600});

        map = Object.assign(Object.create(DungeonMap.prototype), new Signalable(), {
            options: {edit: true, noUI: true, factions: [], teemingOptions: []},
            mapState: null,
        });
        map.mapObjectGroupManager = fakeMapObjectGroupManager((name) => ({
            [MAP_OBJECT_GROUP_ENEMY]: {objects: {}, findMapObjectById: () => null},
            [MAP_OBJECT_GROUP_KILLZONE]: group,
        }[name] ?? {scheduleFetchAndRefresh: () => {}}));
        map.mapObjectGroupManager.map = map;

        vi.spyOn(KillZone.prototype, '_createVisual').mockReturnValue({redraw: () => {}, remove: () => {}, setChained: () => {}});
        vi.spyOn(KillZone.prototype, 'bindTooltip').mockImplementation(() => {});
        vi.spyOn(KillZoneMapObjectGroup.prototype, 'setMapObjectVisibility').mockImplementation(() => {});

        group = new KillZoneMapObjectGroup(map.mapObjectGroupManager, true);
        map.leafletMap = L.map(container, {center: [0, 0], zoom: 2});
        [1, 2, 3].forEach((id) => group.loadMapObject({
            id, index: id, color: '#111111', description: '', floor_id: null, lat: null, lng: null,
            chained: false, enemies: [], spells: [],
        }));
        handler = new KillZoneDeletedHandler({map});

        vi.spyOn(DrawControls.prototype, '_attachHotkeys').mockImplementation(() => {});
        const drawControls = new DrawControls(map, new L.FeatureGroup());
        drawControls._mapControl = new L.Control.Draw({
            draw: {tools: [{id: 'killzone', handler: L.Draw.KillZone}], killzone: {title: '', repeatMode: false}},
            edit: false,
        });
        map.leafletMap.addControl(drawControls._mapControl);

        workBench = new PullWorkBench({map});
        workBench.activate();
    });

    afterEach(() => {
        vi.runAllTimers();
        vi.useRealTimers();
        vi.restoreAllMocks();
        delete jQuery.fn.refreshTooltips;
        document.body.innerHTML = '';
        Object.assign(globalThis, previous);
    });

    /** @param {number} id */
    function deletedByBen(id) {
        handler.onReceive({
            context_route_key: 'abcdefg',
            user: {public_key: 'ben', name: 'Ben', color: '#ffffff'},
            model_id: id,
            model_class: 'KillZone',
        });
    }

    function clickDelete() {
        document.getElementById('map_killzonessidebar_killzone_delete').click();
    }

    /** @returns {string[]} The pulls a delete was sent for */
    function deletedUrls() {
        return requests.filter((request) => request.data._method === 'DELETE').map((request) => request.url.split('/').pop());
    }

    function isWorkBenchVisible() {
        return document.getElementById('pull_sidebar_workbench').style.display !== 'none';
    }

    function isDeleteButtonSpinning() {
        const classes = document.querySelector('#map_killzonessidebar_killzone_delete i').classList;
        expect(classes.contains('fa-trash')).toBe(!classes.contains('fa-spin'));

        return classes.contains('fa-spin');
    }

    /** @param {string} id */
    function isModalOpen(id) {
        return document.getElementById(id).classList.contains('show');
    }

    /** Moves the mouse over the map and clicks it, the way the draw tool listens to it */
    function clickMap() {
        const latlng = L.latLng(1, 1);
        map.leafletMap.fire('mousemove', {latlng});
        map.leafletMap.fire('click', {latlng});
    }

    /** @returns {Object[]} The kill areas that are drawn from now on */
    function recordDrawnKillAreas() {
        const drawn = [];
        map.leafletMap.on(L.Draw.Event.CREATED, (event) => drawn.push(event));

        return drawn;
    }

    test('onReceive_givenTheOpenPullDeletedByAnotherUser_closesTheWorkbenchAndSaysWhy', () => {
        // Arrange
        workBench.editPull(1);
        const wasVisible = isWorkBenchVisible();

        // Act
        deletedByBen(1);

        // Assert
        expect(wasVisible).toBe(true);
        expect(isWorkBenchVisible()).toBe(false);
        expect(workBench.isActive()).toBe(false);
        expect(colorPicker.hide).toHaveBeenCalledOnce();
        expect(showInfoNotification).toHaveBeenCalledExactlyOnceWith('js.echo_object_deleted_notification');
    });

    test('onReceive_givenAnotherPullDeletedByAnotherUser_keepsTheWorkbenchOpen', () => {
        // Arrange
        workBench.editPull(1);

        // Act
        deletedByBen(2);

        // Assert
        expect(group.findMapObjectById(2)).toBeNull();
        expect(isWorkBenchVisible()).toBe(true);
        expect(workBench.isOpenFor(group.findMapObjectById(1))).toBe(true);
    });

    test.each([DESCRIPTION_MODAL, SPELLS_MODAL])('onReceive_givenAWindowOfTheDeletedPullIsOpen_closesIt (%s)', (modalId) => {
        // Arrange
        workBench.editPull(1);
        bootstrap.Modal.getOrCreateInstance(document.getElementById(modalId)).show();
        vi.runAllTimers();
        const wasOpen = isModalOpen(modalId);

        // Act
        deletedByBen(1);
        vi.runAllTimers();

        // Assert
        expect(wasOpen).toBe(true);
        expect(isModalOpen(modalId)).toBe(false);
    });

    test('onReceive_givenAWindowOfTheDeletedPullIsStillFadingIn_closesItAfterwards', () => {
        // Arrange
        workBench.editPull(1);
        bootstrap.Modal.getOrCreateInstance(document.getElementById(DESCRIPTION_MODAL)).show();

        // Act
        deletedByBen(1);
        vi.runAllTimers();

        // Assert
        expect(isModalOpen(DESCRIPTION_MODAL)).toBe(false);
    });

    test('delete_givenItFails_restoresTheButtonAndCanBeRetried', () => {
        // Arrange
        const consoleError = vi.spyOn(console, 'error').mockImplementation(() => {});
        workBench.editPull(1);
        clickDelete();
        const wasSpinning = isDeleteButtonSpinning();

        // Act
        requests[0].error({status: 500}, 'error', '');
        const isSpinningAfterwards = isDeleteButtonSpinning();
        clickDelete();

        // Assert
        expect(wasSpinning).toBe(true);
        expect(isSpinningAfterwards).toBe(false);
        expect(isWorkBenchVisible()).toBe(true);
        expect(deletedUrls()).toEqual(['1', '1']);
        // Signalable reports a listener that is registered twice
        expect(consoleError).not.toHaveBeenCalled();
    });

    test('delete_givenAnotherUserWasFirst_canDeleteTheNextPull', () => {
        // Arrange
        workBench.editPull(1);
        clickDelete();
        deletedByBen(1);
        requests[0].error({status: 404}, 'error', '');

        // Act
        workBench.editPull(2);
        const isSpinning = isDeleteButtonSpinning();
        clickDelete();

        // Assert
        expect(isSpinning).toBe(false);
        expect(deletedUrls()).toEqual(['1', '2']);
    });

    test('delete_givenTwoClicks_sendsOneDeleteAndClosesOnTheAnswer', () => {
        // Arrange
        workBench.editPull(1);
        clickDelete();
        clickDelete();
        const urls = deletedUrls();

        // Act
        requests[0].success({enemy_forces: 0});

        // Assert
        expect(urls).toEqual(['1']);
        expect(isWorkBenchVisible()).toBe(false);
        expect(showSuccessNotification).toHaveBeenCalledExactlyOnceWith('js.object.deleted');
    });

    test('delete_givenAnotherPullIsOpenedBeforeTheAnswer_keepsThatOneOpen', () => {
        // Arrange
        workBench.editPull(1);
        clickDelete();
        workBench.editPull(2);
        const isSpinningForTheOther = isDeleteButtonSpinning();

        // Act
        requests[0].success({enemy_forces: 0});

        // Assert
        expect(isSpinningForTheOther).toBe(false);
        expect(isWorkBenchVisible()).toBe(true);
        expect(workBench.isOpenFor(group.findMapObjectById(2))).toBe(true);
        expect(showSuccessNotification).toHaveBeenCalledOnce();
    });

    test('onReceive_givenAKillAreaIsBeingPlacedForTheDeletedPull_stopsPlacingIt', () => {
        // Arrange
        const drawn = recordDrawnKillAreas();
        workBench.editPull(1);
        map.setMapState(new AddKillZoneMapState(map, group.findMapObjectById(1)));

        // Act
        deletedByBen(1);
        const mapState = map.getMapState();
        clickMap();

        // Assert
        expect(mapState).toBeNull();
        expect(drawn).toEqual([]);
        expect(isWorkBenchVisible()).toBe(false);
    });

    test('onReceive_givenAKillAreaIsBeingPlacedForAnotherPull_keepsPlacingIt', () => {
        // Arrange
        const drawn = recordDrawnKillAreas();
        const mapState = new AddKillZoneMapState(map, group.findMapObjectById(1));
        map.setMapState(mapState);

        // Act
        deletedByBen(2);
        const mapStateAfterwards = map.getMapState();
        clickMap();

        // Assert
        expect(mapStateAfterwards).toBe(mapState);
        expect(drawn).toHaveLength(1);
    });

    test('setMapState_givenTheWorkbenchWasClosedWhilePlacingAKillArea_doesNotFail', () => {
        // Arrange
        workBench.editPull(1);
        map.setMapState(new AddKillZoneMapState(map, group.findMapObjectById(1)));
        workBench.editPull(1);

        // Act
        const leaveState = () => map.setMapState(null);

        // Assert
        expect(leaveState).not.toThrow();
        expect(isWorkBenchVisible()).toBe(false);
    });
});
