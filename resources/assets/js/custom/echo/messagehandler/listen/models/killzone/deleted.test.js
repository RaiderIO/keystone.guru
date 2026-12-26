import {fakeMapObjectGroupManager} from '#test/fixtures/mapObjectGroupManager';
import {MAP_OBJECT_GROUP_ENEMY, MAP_OBJECT_GROUP_KILLZONE} from '../../../../../constants.ts';
import {DungeonMap} from '../../../../../dungeonmap.ts';
import {Enemy} from '../../../../../models/enemy.ts';
import {KillZone} from '../../../../../models/killzone.ts';
import {MapContext} from '../../../../../mapcontext/mapcontext.ts';
import {KillZoneMapObjectGroup} from '../../../../../mapobjectgroups/killzonemapobjectgroup.ts';
import {Signalable} from '../../../../../signalable.ts';
import {StateManager} from '../../../../../statemanager.ts';
import {KillZoneDeletedHandler} from './deleted.ts';

// ---------------------------------------------------------------------------
// The handler runs on a real KillZone with real enemies' detach signals. Only the drawing is a stand-in: a visual that
// remembers whether the outline of the pull is on the map.
// ---------------------------------------------------------------------------

/**
 * @param {Object} signals The signals of the class it stands in for
 * @returns {Signalable}
 */
function signalableWith(signals) {
    return new (class extends Signalable {
        static SIGNALS = signals;
    })();
}

describe('KillZoneDeletedHandler.onReceive', () => {
    let originalGetState;
    let originalEach;

    beforeEach(() => {
        originalGetState = global.getState;
        originalEach = global.$.each;

        const mapContext = signalableWith(MapContext.SIGNALS);
        const state = Object.assign(signalableWith(StateManager.SIGNALS), {
            getMapContext: () => mapContext,
            getUser: () => ({public_key: 'local-user'}),
            isEchoEnabled: () => false,
        });
        global.getState = () => state;
        global.$.each = (obj, callback) => Object.keys(obj).forEach((key) => callback(key, obj[key]));
        vi.spyOn(console, 'log').mockImplementation(() => {});
    });

    afterEach(() => {
        global.getState = originalGetState;
        global.$.each = originalEach;
        vi.restoreAllMocks();
    });

    /**
     * @param {number} id
     * @returns {Enemy}
     */
    function makeEnemy(id) {
        return Object.assign(Object.create(Enemy.prototype), new Signalable(), {
            id,
            kill_zone: null,
            isAwakenedNpc: () => false,
        });
    }

    /**
     * @returns {{handler: KillZoneDeletedHandler, killZone: KillZone, map: DungeonMap, visual: {isDrawn: boolean}}}
     */
    function makePullWithTwoEnemies() {
        const enemies = {1: makeEnemy(1), 2: makeEnemy(2)};
        const enemyGroup = {
            objects: enemies,
            findMapObjectById: (id) => enemies[id] ?? null,
        };
        const killZoneGroup = Object.assign(signalableWith(KillZoneMapObjectGroup.SIGNALS), {findMapObjectById: () => killZone});
        const pathGroup = {scheduleFetchAndRefresh: vi.fn()};
        const map = Object.assign(Object.create(DungeonMap.prototype), new Signalable(), {
            options: {edit: false, noUI: true, factions: [], teemingOptions: []},
            mapObjectGroupManager: fakeMapObjectGroupManager((name) => ({
                [MAP_OBJECT_GROUP_ENEMY]: enemyGroup,
                [MAP_OBJECT_GROUP_KILLZONE]: killZoneGroup,
            }[name] ?? pathGroup)),
        });

        const killZone = new KillZone(map, null);
        killZone.id = 7;
        const visual = {
            isDrawn: false,
            redraw() {
                this.isDrawn = true;
            },
            remove() {
                this.isDrawn = false;
            },
        };
        killZone.visual = visual;
        Object.values(enemies).forEach((enemy) => killZone._addEnemy(enemy));
        killZone.redrawConnectionsToEnemies();

        return {handler: new KillZoneDeletedHandler({map}), killZone, map, visual};
    }

    const deletedByAnotherUser = {model_id: 7, model_class: 'KillZone', context_route_key: 'abc', user: {public_key: 'remote-user', name: 'Wotuu'}};

    it('onReceive_givenPullDeletedByAnotherUser_removesItsOutline', () => {
        // Arrange
        const {handler, killZone, visual} = makePullWithTwoEnemies();
        const wasDrawn = visual.isDrawn;

        // Act
        handler.onReceive(deletedByAnotherUser);

        // Assert
        expect(wasDrawn).toBe(true);
        expect(killZone.enemies).toEqual([]);
        expect(visual.isDrawn).toBe(false);
    });

    it('onReceive_givenPullDeletedByAnotherUser_doesNotDrawItAgainWhenTheMapRefreshes', () => {
        // Arrange
        const {handler, map, visual} = makePullWithTwoEnemies();
        visual.remove();
        map.signal(DungeonMap.SIGNALS.MAP_REFRESH);
        const drawnByRefreshBeforeDelete = visual.isDrawn;
        handler.onReceive(deletedByAnotherUser);

        // Act
        map.signal(DungeonMap.SIGNALS.MAP_REFRESH);

        // Assert
        expect(drawnByRefreshBeforeDelete).toBe(true);
        expect(visual.isDrawn).toBe(false);
    });

    it('onReceive_givenASaveOfThePullIsStillInFlight_doesNotDrawItAgainWhenThatEnds', () => {
        // Arrange
        const {handler, killZone, visual} = makePullWithTwoEnemies();
        visual.remove();
        killZone.onSaveSuccess({enemy_forces: 0});
        const drawnBySaveBeforeDelete = visual.isDrawn;
        handler.onReceive(deletedByAnotherUser);

        // Act
        killZone.onSaveSuccess({enemy_forces: 0});

        // Assert
        expect(drawnBySaveBeforeDelete).toBe(true);
        expect(visual.isDrawn).toBe(false);
    });
});
