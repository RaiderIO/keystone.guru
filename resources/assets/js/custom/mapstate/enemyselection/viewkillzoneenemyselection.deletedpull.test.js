// The map, the pulls, their group, the selection and the handler of the messages are the real ones. Stand-ins: how a pull
// is drawn, the enemies' own drawing, and the server.
import {fakeMapObjectGroupManager} from '#test/fixtures/mapObjectGroupManager';
import {MAP_OBJECT_GROUP_ENEMY, MAP_OBJECT_GROUP_KILLZONE} from '../../constants.ts';
import {DungeonMap} from '../../dungeonmap.ts';
import {KillZoneDeletedHandler} from '../../echo/messagehandler/listen/models/killzone/deleted.ts';
import {MapContext} from '../../mapcontext/mapcontext.ts';
import {KillZoneMapObjectGroup} from '../../mapobjectgroups/killzonemapobjectgroup.ts';
import {Enemy} from '../../models/enemy.ts';
import {KillZone} from '../../models/killzone.ts';
import {Signalable} from '../../signalable.ts';
import {StateManager} from '../../statemanager.ts';
import {ViewKillZoneEnemySelection} from './viewkillzoneenemyselection.ts';

const jQuery = require('jquery');
const lodash = require('lodash');

/**
 * @param {Object} signals The signals of the class it stands in for
 * @returns {Signalable}
 */
function signalableWith(signals) {
    return new (class extends Signalable {
        static SIGNALS = signals;
    })();
}

describe('ViewKillZoneEnemySelection with a deleted pull', () => {
    const previous = {};
    let map;
    let group;
    let enemies;
    let handler;

    beforeEach(() => {
        ['$', 'jQuery', '_', 'getState'].forEach((name) => previous[name] = globalThis[name]);
        globalThis.$ = globalThis.jQuery = jQuery;
        globalThis._ = lodash;
        jQuery.fn.refreshTooltips = function () {
            return this;
        };
        vi.spyOn(jQuery, 'ajax').mockImplementation(() => {});
        vi.spyOn(console, 'log').mockImplementation(() => {});

        const mapContext = Object.assign(signalableWith(MapContext.SIGNALS), {getPublicKey: () => 'abcdefg'});
        const state = Object.assign(signalableWith(StateManager.SIGNALS), {
            getMapContext: () => mapContext,
            getUser: () => ({public_key: 'anna'}),
            getCurrentFloor: () => ({id: 1}),
            isEchoEnabled: () => false,
            isMapAdmin: () => false,
            getMapZoomLevel: () => 1,
            getDungeonMap: () => map,
        });
        globalThis.getState = () => state;

        map = Object.assign(Object.create(DungeonMap.prototype), new Signalable(), {
            options: {edit: false, noUI: true, factions: [], teemingOptions: []},
            mapState: null,
            editableLayers: {getLayers: () => []},
        });

        enemies = {};
        [1, 2, 3].forEach((id) => enemies[id] = Object.assign(Object.create(Enemy.prototype), new Signalable(), {
            id,
            kill_zone: null,
            selectable: false,
            isAwakenedNpc: () => false,
            setSelectable: () => {},
        }));
        map.mapObjectGroupManager = fakeMapObjectGroupManager((name) => ({
            [MAP_OBJECT_GROUP_ENEMY]: {objects: enemies, findMapObjectById: (id) => enemies[id] ?? null},
            [MAP_OBJECT_GROUP_KILLZONE]: group,
        }[name] ?? {scheduleFetchAndRefresh: () => {}}));
        map.mapObjectGroupManager.map = map;

        vi.spyOn(KillZone.prototype, '_createVisual').mockReturnValue({redraw: () => {}, remove: () => {}, setChained: () => {}});
        vi.spyOn(KillZone.prototype, 'bindTooltip').mockImplementation(() => {});
        vi.spyOn(KillZoneMapObjectGroup.prototype, 'setMapObjectVisibility').mockImplementation(() => {});

        group = new KillZoneMapObjectGroup(map.mapObjectGroupManager, false);
        map.leafletMap = {getContainer: () => document.createElement('div'), hasLayer: () => true};
        [1, 2, 3].forEach((id) => {
            group.loadMapObject({
                id, index: id, color: '#111111', description: '', floor_id: null, lat: null, lng: null,
                chained: false, enemies: [], spells: [],
            });
            enemies[id].kill_zone = group.findMapObjectById(id);
        });
        handler = new KillZoneDeletedHandler({map});
    });

    afterEach(() => {
        vi.restoreAllMocks();
        delete jQuery.fn.refreshTooltips;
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

    /** @param {number} id */
    function select(id) {
        map.setMapState(new ViewKillZoneEnemySelection(map, group.findMapObjectById(id)));
    }

    /** @param {number} id */
    function clickEnemy(id) {
        map._enemyClicked({context: enemies[id], data: {clickEvent: {originalEvent: {shiftKey: false, ctrlKey: false}}}});
    }

    /** @returns {number|null} */
    function selectedPullId() {
        return map.getMapState()?.getMapObject().id ?? null;
    }

    test('onReceive_givenTheSelectedPullDeletedByAnotherUser_letsAnEnemyClickSelectItsPull', () => {
        // Arrange
        select(1);
        const selectedBefore = selectedPullId();

        // Act
        deletedByBen(1);
        const selectedAfter = selectedPullId();
        clickEnemy(2);

        // Assert
        expect(selectedBefore).toBe(1);
        expect(selectedAfter).toBeNull();
        expect(selectedPullId()).toBe(2);
    });

    test('onReceive_givenAnotherPullDeletedByAnotherUser_keepsTheSelection', () => {
        // Arrange
        select(1);

        // Act
        deletedByBen(2);

        // Assert
        expect(group.findMapObjectById(2)).toBeNull();
        expect(selectedPullId()).toBe(1);
    });

    test('onReceive_givenThePreviouslySelectedPullDeletedByAnotherUser_keepsTheNewSelection', () => {
        // Arrange
        select(1);
        select(2);

        // Act
        deletedByBen(1);

        // Assert
        expect(group.findMapObjectById(1)).toBeNull();
        expect(selectedPullId()).toBe(2);
    });
});
