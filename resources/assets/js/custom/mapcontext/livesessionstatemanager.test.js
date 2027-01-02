import {DungeonMap} from '../dungeonmap.ts';
import {Signalable} from '../signalable.ts';
import {PlayerPositionMapObjectGroup} from '../mapobjectgroups/playerpositionmapobjectgroup.ts';
import {LiveSessionEnemy} from '../models/livesessionenemy.ts';
import {rawMapContext} from '../../test/fixtures/rawMapContext.js';
import {LiveSessionStateManager} from './livesessionstatemanager.ts';
import {MapContextLiveSession} from './mapcontextlivesession.ts';

const {fakeEmitterOf} = require('../../test/signals');
// ---------------------------------------------------------------------------
// LiveSessionStateManager applies the live session state to the map, on page load, for every broadcast and for the
// state fetched on every presence channel subscription. These tests use the real LiveSessionState,
// MapContextLiveSession, PlayerPositionMapObjectGroup and LiveSessionEnemy and fake the map, the kill zones, the echo
// handler and $.ajax.
// ---------------------------------------------------------------------------

// The manager and Enemy reach these classes as bare globals.
const originalSelectKillZoneEnemySelectionOverpull = global.SelectKillZoneEnemySelectionOverpull;
const originalLiveSessionKillZone = global.LiveSessionKillZone;

afterAll(() => {
    global.SelectKillZoneEnemySelectionOverpull = originalSelectKillZoneEnemySelectionOverpull;
    global.LiveSessionKillZone = originalLiveSessionKillZone;
});

global.SelectKillZoneEnemySelectionOverpull = class SelectKillZoneEnemySelectionOverpull {
    constructor(hasChanges) {
        this._hasChanges = hasChanges;
    }

    hasChanges() {
        return this._hasChanges;
    }
};

/**
 * Records the calls the manager makes on a pull, in order, and holds the enemies it was told about.
 */
global.LiveSessionKillZone = class LiveSessionKillZone {
    constructor(id, calls) {
        this.id = id;
        this.calls = calls;
        this.overpulledEnemies = [];
    }

    addOverpulledEnemy(enemy) {
        this.calls.push(`kz${this.id}.addOverpulledEnemy(${enemy.id})`);
        if (!this.overpulledEnemies.includes(enemy.id)) {
            this.overpulledEnemies.push(enemy.id);
        }
    }
};

/**
 * The real group, with only the marker it would draw recorded.
 */
function makePlayerPositionMapObjectGroup() {
    const group = Object.create(PlayerPositionMapObjectGroup.prototype);
    group.createOrUpdatePlayerPosition = vi.fn();

    return group;
}

function makeEnemy(id, calls, map) {
    const enemy = new LiveSessionEnemy(map, null);
    enemy.id = id;
    const setOverpulledKillZoneId = enemy.setOverpulledKillZoneId.bind(enemy);
    enemy.setOverpulledKillZoneId = (killZoneId) => {
        calls.push(`enemy${id}.setOverpulledKillZoneId(${killZoneId})`);
        setOverpulledKillZoneId(killZoneId);
    };
    return enemy;
}

function arrangeMap({facadeEnabled = false, facadeStyle = 'split_floors', mapContextState = {}, mayMarkOverpulls = true} = {}) {
    const calls = [];
    const mapContext = new MapContextLiveSession(rawMapContext({
        publicKey: 'route',
        liveSessionPublicKey: 'session',
        liveSessionState: mapContextState,
        mayMarkOverpulls: mayMarkOverpulls,
        mappingVersion: {id: 1},
    }));
    const echoHandler = fakeEmitterOf('EchoHandler');
    global.getState = () => ({
        getMapContext: () => mapContext,
        getEchoHandler: () => echoHandler,
        isCurrentDungeonFacadeEnabled: () => facadeEnabled,
        getMapFacadeStyle: () => facadeStyle,
        getCurrentFloor: () => ({id: 1}),
    });

    const map = Object.assign(Object.create(DungeonMap.prototype), new Signalable(), {
        options: {factions: [], teemingOptions: []},
        mapState: null,
    });
    map.getMapState = () => map.mapState;
    const enemies = {1: makeEnemy(1, calls, map), 2: makeEnemy(2, calls, map), 3: makeEnemy(3, calls, map)};
    const killZones = {7: new LiveSessionKillZone(7, calls), 8: new LiveSessionKillZone(8, calls)};
    const playerPositionMapObjectGroup = makePlayerPositionMapObjectGroup();
    const groups = {
        enemy: {objects: enemies},
        killzone: {findMapObjectById: (id) => killZones[id] ?? null},
        playerposition: playerPositionMapObjectGroup,
    };
    map.mapObjectGroupManager = {getByName: (name) => groups[name]};

    const ajaxRequests = [];
    global.$.ajax = (request) => ajaxRequests.push(request);

    const manager = new LiveSessionStateManager(map);

    return {map, manager, mapContext, echoHandler, ajaxRequests, enemies, killZones, playerPositionMapObjectGroup, calls};
}

const emptyState = {killed: [], in_combat: [], obsolete: [], kept: [], overpulled: [], players: []};

const player = {
    guid: 'Player-1084-0A6BB627',
    name: 'Herochar',
    class_id: 7,
    specialization_id: 262,
    specialization_icon_url: 'https://example.test/262.png',
    split_floors: [-10.5, 20.25, 3],
    facade: [-50, 60, 9],
};

describe('LiveSessionStateManager', () => {
    describe('page load', () => {
        test('mapobjectgroupsloaded_givenTheMapContextsState_appliesItToTheEnemies', () => {
            // Arrange
            const {map, enemies} = arrangeMap({
                mapContextState: {killed: [1], in_combat: [2], obsolete: [3], overpulled: [], players: []},
            });

            // Act
            map.signal('map:mapobjectgroupsloaded');

            // Assert
            expect(enemies[1].isKilled()).toBe(true);
            expect(enemies[2].isInCombat()).toBe(true);
            expect(enemies[3].isObsolete()).toBe(true);
            expect(enemies[1].isInCombat()).toBe(false);
        });

        test('setState_givenTheMapHasNotLoadedYet_onlyStoresTheState', () => {
            // Arrange
            const {map, manager, mapContext, enemies} = arrangeMap();

            // Act
            manager.setState({killed: [2], in_combat: [], obsolete: [], overpulled: [], players: []});

            // Assert
            expect(enemies[2].isKilled()).toBe(false);
            expect([...mapContext.getLiveSessionState().killedEnemyIds]).toEqual([2]);

            map.signal('map:mapobjectgroupsloaded');
            expect(enemies[2].isKilled()).toBe(true);
        });
    });

    describe('setState', () => {
        test('setState_givenAStateWithoutWhatTheLastOneHad_undoesIt', () => {
            // Arrange
            const {map, manager, enemies} = arrangeMap({
                mapContextState: {killed: [], in_combat: [1], obsolete: [2], overpulled: [[3, 7]], players: []},
            });
            map.signal('map:mapobjectgroupsloaded');
            expect(enemies[1].isInCombat()).toBe(true);
            expect(enemies[2].isObsolete()).toBe(true);
            expect(enemies[3].getOverpulledKillZoneId()).toBe(7);

            // Act
            manager.setState({killed: [], in_combat: [], obsolete: [], overpulled: [], players: []});

            // Assert
            expect(enemies[1].isInCombat()).toBe(false);
            expect(enemies[2].isObsolete()).toBe(false);
            expect(enemies[3].getOverpulledKillZoneId()).toBeNull();
        });

        test('setState_givenTheSameStateTwice_signalsNoChangeTheSecondTime', () => {
            // Arrange
            const state = {killed: [1], in_combat: [2], obsolete: [3], overpulled: [[1, 7]], players: []};
            const {map, manager, enemies} = arrangeMap();
            map.signal('map:mapobjectgroupsloaded');
            manager.setState(state);
            const changes = [];
            for (const enemy of Object.values(enemies)) {
                enemy.register(['killed:changed', 'incombat:changed', 'obsolete:changed', 'overpulled:changed'], changes, (event) => {
                    changes.push(`${event.context.id}:${event.name}`);
                });
            }

            // Act
            manager.setState(state);

            // Assert
            expect(changes).toEqual([]);
            expect(enemies[1].isKilled()).toBe(true);
            expect(enemies[1].getOverpulledKillZoneId()).toBe(7);
        });

        test('setState_givenAnEnemyOverpulledInAnotherPull_tellsThatPullBeforeMovingTheEnemy', () => {
            // Arrange
            const {map, manager, killZones, calls} = arrangeMap({
                mapContextState: {killed: [], in_combat: [], obsolete: [], overpulled: [[2, 7]], players: []},
            });
            map.signal('map:mapobjectgroupsloaded');
            calls.length = 0;

            // Act
            manager.setState({killed: [], in_combat: [], obsolete: [], overpulled: [[2, 8]], players: []});

            // Assert
            expect(calls.filter(call => call.includes('2'))).toEqual([
                'kz8.addOverpulledEnemy(2)',
                'enemy2.setOverpulledKillZoneId(8)',
            ]);
            expect(killZones[8].overpulledEnemies).toEqual([2]);
        });

        test('setState_givenPlayers_placesThemAtTheirSplitFloorPosition', () => {
            // Arrange
            const {map, manager, playerPositionMapObjectGroup} = arrangeMap({facadeEnabled: true, facadeStyle: 'split_floors'});
            map.signal('map:mapobjectgroupsloaded');

            // Act
            manager.setState({killed: [], in_combat: [], obsolete: [], overpulled: [], players: [player]});

            // Assert
            expect(playerPositionMapObjectGroup.createOrUpdatePlayerPosition).toHaveBeenCalledWith(
                'Player-1084-0A6BB627', 'Herochar', -10.5, 20.25, 3, 7, 262, 'https://example.test/262.png'
            );
        });

        test('setState_givenPlayersAndAViewerOnTheFacade_placesThemAtTheirFacadePosition', () => {
            // Arrange
            const {map, manager, playerPositionMapObjectGroup} = arrangeMap({facadeEnabled: true, facadeStyle: 'facade'});
            map.signal('map:mapobjectgroupsloaded');

            // Act
            manager.setState({killed: [], in_combat: [], obsolete: [], overpulled: [], players: [player]});

            // Assert
            expect(playerPositionMapObjectGroup.createOrUpdatePlayerPosition).toHaveBeenCalledWith(
                'Player-1084-0A6BB627', 'Herochar', -50, 60, 9, 7, 262, 'https://example.test/262.png'
            );
        });

        test('setState_givenAFacadeStyleOnADungeonWithoutFacade_placesPlayersAtTheirSplitFloorPosition', () => {
            // Arrange
            const {map, manager, playerPositionMapObjectGroup} = arrangeMap({facadeEnabled: false, facadeStyle: 'facade'});
            map.signal('map:mapobjectgroupsloaded');

            // Act
            manager.setState({killed: [], in_combat: [], obsolete: [], overpulled: [], players: [player]});

            // Assert
            expect(playerPositionMapObjectGroup.createOrUpdatePlayerPosition).toHaveBeenCalledWith(
                'Player-1084-0A6BB627', 'Herochar', -10.5, 20.25, 3, 7, 262, 'https://example.test/262.png'
            );
        });
    });

    describe('refreshState', () => {
        test('presenceSubscribed_givenTheFirstSubscription_fetchesTheStateAndAppliesIt', () => {
            // Arrange
            const {map, echoHandler, ajaxRequests, enemies} = arrangeMap();
            map.signal('map:mapobjectgroupsloaded');

            // Act
            echoHandler.signal('presence:subscribed');
            ajaxRequests[0]?.success({...emptyState, killed: [1], obsolete: [3]});

            // Assert
            expect(ajaxRequests).toHaveLength(1);
            expect(ajaxRequests[0].type).toBe('GET');
            expect(ajaxRequests[0].url).toBe('/ajax/route/live/session/state');
            expect(enemies[1].isKilled()).toBe(true);
            expect(enemies[3].isObsolete()).toBe(true);
        });

        test('presenceSubscribed_givenAResubscriptionAfterAReconnect_fetchesTheStateAgain', () => {
            // Arrange
            const {map, echoHandler, ajaxRequests, mapContext, enemies} = arrangeMap();
            map.signal('map:mapobjectgroupsloaded');
            echoHandler.signal('presence:subscribed');
            ajaxRequests[0]?.success({...emptyState, killed: [1]});

            // Act
            echoHandler.signal('presence:subscribed');
            ajaxRequests[1]?.success({...emptyState, killed: [1, 1]});

            // Assert
            expect(ajaxRequests).toHaveLength(2);
            expect(ajaxRequests[1].url).toBe('/ajax/route/live/session/state');
            expect(enemies[2].isKilled()).toBe(true);
            expect([...mapContext.getLiveSessionState().killedEnemyIds]).toEqual([1, 2]);
        });

        test('refreshState_givenABroadcastArrivedAfterTheFetchStarted_discardsTheFetchedState', () => {
            // Arrange
            const {map, manager, ajaxRequests, mapContext, enemies} = arrangeMap();
            map.signal('map:mapobjectgroupsloaded');
            manager.refreshState();
            manager.setState({...emptyState, killed: [2]});

            // Act
            ajaxRequests[0].success({...emptyState, killed: [1]});

            // Assert
            expect(enemies[1].isKilled()).toBe(false);
            expect(enemies[2].isKilled()).toBe(true);
            expect([...mapContext.getLiveSessionState().killedEnemyIds]).toEqual([2]);
        });

        test('refreshState_givenABroadcastBeforeTheFetchStarted_appliesTheFetchedState', () => {
            // Arrange
            const {map, manager, ajaxRequests, enemies} = arrangeMap();
            map.signal('map:mapobjectgroupsloaded');
            manager.setState({...emptyState, killed: [2]});
            manager.refreshState();

            // Act
            ajaxRequests[0].success({...emptyState, killed: [1]});

            // Assert
            expect(enemies[1].isKilled()).toBe(true);
            expect(enemies[2].isKilled()).toBe(false);
        });

        test('refreshState_givenAnOlderFetchAnsweringAfterANewerOne_discardsTheOlderAnswer', () => {
            // Arrange
            const {map, manager, ajaxRequests, mapContext, enemies} = arrangeMap();
            map.signal('map:mapobjectgroupsloaded');
            manager.refreshState();
            manager.refreshState();
            ajaxRequests[1].success({...emptyState, killed: [2]});

            // Act
            ajaxRequests[0].success({...emptyState, killed: [1]});

            // Assert
            expect(enemies[1].isKilled()).toBe(false);
            expect(enemies[2].isKilled()).toBe(true);
            expect([...mapContext.getLiveSessionState().killedEnemyIds]).toEqual([2]);
        });

        test('refreshState_givenTheFetchFails_logsItAndLeavesTheStateAlone', () => {
            // Arrange
            const {map, manager, ajaxRequests, mapContext, enemies} = arrangeMap({
                mapContextState: {...emptyState, killed: [1]},
            });
            map.signal('map:mapobjectgroupsloaded');
            const consoleError = vi.spyOn(console, 'error').mockImplementation(() => {
            });
            manager.refreshState();

            // Act
            ajaxRequests[0].error({status: 500}, 'error', 'Internal Server Error');

            // Assert
            expect(consoleError).toHaveBeenCalledTimes(1);
            expect(ajaxRequests).toHaveLength(1);
            expect(enemies[1].isKilled()).toBe(true);
            expect([...mapContext.getLiveSessionState().killedEnemyIds]).toEqual([1]);
        });

        test('refreshState_givenAnOverpullSelectionWithUnsavedPicks_holdsTheFetchedStateBack', () => {
            // Arrange
            const {map, manager, ajaxRequests, enemies} = arrangeMap();
            map.signal('map:mapobjectgroupsloaded');
            map.mapState = new SelectKillZoneEnemySelectionOverpull(true);
            enemies[2].setOverpulledKillZoneId(7);
            manager.refreshState();

            // Act
            ajaxRequests[0].success({...emptyState, killed: [1]});

            // Assert
            expect(enemies[1].isKilled()).toBe(false);
            expect(enemies[2].getOverpulledKillZoneId()).toBe(7);
        });

        test('cleanup_givenAnEchoHandler_stopsFetchingOnSubscription', () => {
            // Arrange
            const {manager, echoHandler, ajaxRequests} = arrangeMap();

            // Act
            manager.cleanup();
            echoHandler.signal('presence:subscribed');

            // Assert
            expect(ajaxRequests).toEqual([]);
        });
    });

    describe('toggleKeptEnemy', () => {
        /**
         * Enemy 1 and 2 are a pack, enemy 3 has none. All of them are in a pull.
         */
        function arrangeLoadedMap(options = {}) {
            const arranged = arrangeMap(options);
            const {map, enemies} = arranged;
            for (const enemy of Object.values(enemies)) {
                enemy.getKillZone = () => ({id: 7});
            }
            enemies[1].getPackBuddies = () => [enemies[2]];
            enemies[2].getPackBuddies = () => [enemies[1]];
            enemies[3].getPackBuddies = () => [];
            map.signal('map:mapobjectgroupsloaded');

            return arranged;
        }

        test('toggleKeptEnemy_givenAnObsoleteEnemyInAPack_keepsTheWholePackAndAppliesTheAnswer', () => {
            // Arrange
            const {manager, enemies, ajaxRequests} = arrangeLoadedMap({mapContextState: {...emptyState, obsolete: [1, 1]}});

            // Act
            manager.toggleKeptEnemy(enemies[2]);
            ajaxRequests[0]?.success({...emptyState, obsolete: [3], kept: [1, 1]});

            // Assert
            expect(ajaxRequests).toHaveLength(1);
            expect(ajaxRequests[0]).toMatchObject({
                type: 'POST',
                url: '/ajax/route/live/session/keptenemy',
                data: {enemy_ids: [2, 1]},
            });
            expect([1, 2, 3].filter(id => enemies[id].isKept())).toEqual([1, 2]);
            expect([1, 2, 3].filter(id => enemies[id].isObsolete())).toEqual([3]);
        });

        test('toggleKeptEnemy_givenAnObsoleteEnemyWithoutAPack_keepsOnlyThatEnemy', () => {
            // Arrange
            const {manager, enemies, ajaxRequests} = arrangeLoadedMap({mapContextState: {...emptyState, obsolete: [3]}});

            // Act
            manager.toggleKeptEnemy(enemies[3]);

            // Assert
            expect(ajaxRequests).toHaveLength(1);
            expect(ajaxRequests[0]).toMatchObject({type: 'POST', data: {enemy_ids: [3]}});
        });

        test('toggleKeptEnemy_givenAKeptEnemy_stopsKeepingItsPack', () => {
            // Arrange
            const {manager, enemies, ajaxRequests} = arrangeLoadedMap({mapContextState: {...emptyState, kept: [1, 1]}});

            // Act
            manager.toggleKeptEnemy(enemies[1]);
            ajaxRequests[0]?.success({...emptyState, obsolete: [1, 1]});

            // Assert
            expect(ajaxRequests).toHaveLength(1);
            expect(ajaxRequests[0]).toMatchObject({
                type: 'DELETE',
                url: '/ajax/route/live/session/keptenemy',
                data: {enemy_ids: [1, 2]},
            });
            expect([1, 2].filter(id => enemies[id].isKept())).toEqual([]);
            expect([1, 2].filter(id => enemies[id].isObsolete())).toEqual([1, 2]);
        });

        test.each([
            ['AnEnemyThatIsNotObsolete', {mapContextState: {...emptyState, obsolete: [3]}}, null],
            ['AUserWhoMayNotMarkOverpulls', {mapContextState: {...emptyState, obsolete: [1]}, mayMarkOverpulls: false}, null],
            ['AnotherToolActiveOnTheMap', {mapContextState: {...emptyState, obsolete: [1]}}, {}],
        ])('toggleKeptEnemy_given%s_sendsNothing', (label, options, mapState) => {
            // Arrange
            const {map, manager, enemies, ajaxRequests} = arrangeLoadedMap(options);
            map.mapState = mapState;

            // Act
            manager.toggleKeptEnemy(enemies[1]);

            // Assert
            expect(ajaxRequests).toEqual([]);
        });

        test('toggleKeptEnemy_givenABroadcastArrivedBeforeTheAnswer_discardsTheAnswer', () => {
            // Arrange
            const {manager, enemies, ajaxRequests} = arrangeLoadedMap({mapContextState: {...emptyState, obsolete: [3]}});
            manager.toggleKeptEnemy(enemies[3]);
            manager.setState({...emptyState, kept: [3], killed: [1]});

            // Act
            ajaxRequests[0].success({...emptyState, kept: [3]});

            // Assert
            expect(enemies[1].isKilled()).toBe(true);
        });

        test('toggleKeptEnemy_givenTheRequestFails_reportsItAndFetchesTheState', () => {
            // Arrange
            const reportError = vi.fn();
            vi.stubGlobal('defaultAjaxErrorFn', reportError);
            const {manager, enemies, ajaxRequests} = arrangeLoadedMap({mapContextState: {...emptyState, obsolete: [3]}});
            manager.toggleKeptEnemy(enemies[3]);

            // Act
            ajaxRequests[0].error({status: 500}, 'error', 'Internal Server Error');

            // Assert
            expect(reportError).toHaveBeenCalledTimes(1);
            expect(ajaxRequests).toHaveLength(2);
            expect(ajaxRequests[1]).toMatchObject({type: 'GET', url: '/ajax/route/live/session/state'});
            vi.unstubAllGlobals();
        });
    });

    describe('while picking overpulled enemies', () => {
        test('setState_givenAnOverpullSelectionInProgress_appliesTheStateOnlyOnceItEndsWithoutChanges', () => {
            // Arrange
            const {map, manager, enemies} = arrangeMap();
            map.signal('map:mapobjectgroupsloaded');
            const selection = new SelectKillZoneEnemySelectionOverpull(false);
            map.mapState = selection;

            // Act
            manager.setState({killed: [1], in_combat: [], obsolete: [], overpulled: [], players: []});
            const isKilledDuringSelection = enemies[1].isKilled();
            map.mapState = null;
            map.signal('map:mapstatechanged', {previousMapState: selection, newMapState: null});

            // Assert
            expect(isKilledDuringSelection).toBe(false);
            expect(enemies[1].isKilled()).toBe(true);
        });

        test('mapstatechanged_givenAnOverpullSelectionEndedWithPicksToSave_leavesThePicksOnScreen', () => {
            // Arrange
            const {map, manager, enemies} = arrangeMap();
            map.signal('map:mapobjectgroupsloaded');
            const selection = new SelectKillZoneEnemySelectionOverpull(true);
            map.mapState = selection;
            manager.setState({killed: [], in_combat: [], obsolete: [], overpulled: [], players: []});
            enemies[2].setOverpulledKillZoneId(7);

            // Act
            map.mapState = null;
            map.signal('map:mapstatechanged', {previousMapState: selection, newMapState: null});

            // Assert
            expect(enemies[2].getOverpulledKillZoneId()).toBe(7);
        });
    });
});
