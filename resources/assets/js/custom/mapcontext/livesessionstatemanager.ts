import {ajaxRequest} from '../ajaxrequest.ts';
import {MAP_FACADE_STYLE_FACADE, MAP_OBJECT_GROUP_ENEMY, MAP_OBJECT_GROUP_KILLZONE, MAP_OBJECT_GROUP_PLAYER_POSITION} from '../constants.ts';
import {PlayerPositionMapObjectGroup} from '../mapobjectgroups/playerpositionmapobjectgroup.ts';
import {Signalable} from '../signalable.ts';
import {LiveSessionState} from './livesessionstate.ts';
import type {LiveSessionStateData} from './livesessionstate.ts';

/**
 * Applies the live state of a live session to the map: once the map object groups have loaded (from the state the
 * map context carried on page load), again for every state broadcast received after that, and for the state fetched
 * each time the presence channel is (re)subscribed, since broadcasts sent while disconnected never arrive. Applying
 * is idempotent and also undoes whatever the state leaves out, so the latest state is all that ever matters.
 */
export class LiveSessionStateManager extends Signalable {
    declare map: DungeonMap;
    declare _isMapLoaded: boolean;
    declare _receivedStateCount: number;
    declare _latestRefreshId: number;
    declare _echoHandler: EchoHandler | null;

    constructor(map: DungeonMap) {
        super();

        this.map = map;
        this._isMapLoaded = false;
        /** Increases with every state broadcast received */
        this._receivedStateCount = 0;
        /** Identifies the most recent state fetch; the response of any earlier one is stale */
        this._latestRefreshId = 0;

        let self = this;

        this._echoHandler = getState().getEchoHandler() ?? null;
        if (this._echoHandler !== null) {
            this._echoHandler.register(EchoHandler.SIGNALS.PRESENCE_SUBSCRIBED, this, function () {
                self.refreshState();
            });
        }

        this.map.register(DungeonMap.SIGNALS.MAP_MAPOBJECTGROUPSLOADED, this, function () {
            self._isMapLoaded = true;
            self.applyCurrentState();
        });

        // While the user is picking overpulled enemies, applying a state would undo the picks they have not saved
        // yet. Once they are being saved, the broadcast the save causes is the state that matters.
        this.map.register(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, this, function (mapStateChangedEvent) {
            let previousMapState = mapStateChangedEvent.data.previousMapState;
            if (previousMapState instanceof SelectKillZoneEnemySelectionOverpull && !previousMapState.hasChanges()) {
                self.applyCurrentState();
            }
        });
    }

    /**
     * Takes the state a broadcast carried.
     */
    setState(data: LiveSessionStateData) {
        console.assert(this instanceof LiveSessionStateManager, 'this is not a LiveSessionStateManager', this);

        this._receivedStateCount++;

        this._storeAndApplyState(data);
    }

    /**
     * Fetches the current state from the server and takes it, unless a broadcast or a later fetch has delivered a
     * state in the meantime: either one is at least as recent as this response.
     */
    refreshState() {
        console.assert(this instanceof LiveSessionStateManager, 'this is not a LiveSessionStateManager', this);

        let self = this;
        let mapContext = getState().getMapContext() as MapContextLiveSession;
        let refreshId = ++this._latestRefreshId;
        let receivedStateCount = this._receivedStateCount;

        ajaxRequest<LiveSessionStateData>({
            type: 'GET',
            url: `/ajax/${mapContext.getPublicKey()}/live/${mapContext.getLiveSessionPublicKey()}/state`,
            dataType: 'json',
            success: function (json) {
                if (refreshId !== self._latestRefreshId || receivedStateCount !== self._receivedStateCount) {
                    return;
                }

                self._storeAndApplyState(json);
            },
            // Runs by itself each time the presence channel is joined
            notifyError: false,
            error: function (xhr, textStatus, errorThrown) {
                console.error('LiveSessionStateManager: unable to refresh the live session state', textStatus, errorThrown);
            }
        });
    }

    /**
     * Keeps an enemy that is suggested to be skipped, together with its pack, or stops keeping it. Does nothing for
     * any other enemy, for a user who may not do this, or while another tool has the clicks on the map.
     *
     * The response is the live session's state, which goes stale the same way a fetched one does: see refreshState().
     */
    toggleKeptEnemy(enemy: Enemy) {
        console.assert(this instanceof LiveSessionStateManager, 'this is not a LiveSessionStateManager', this);

        let mapContext = getState().getMapContext() as MapContextLiveSession;
        if (!(enemy instanceof LiveSessionEnemy) || (!enemy.isObsolete() && !enemy.isKept()) ||
            !mapContext.mayMarkOverpulls() || this.map.getMapState() !== null) {
            return;
        }

        let self = this;
        let refreshId = ++this._latestRefreshId;
        let receivedStateCount = this._receivedStateCount;

        $.ajax({
            type: enemy.isObsolete() ? 'POST' : 'DELETE',
            url: `/ajax/${mapContext.getPublicKey()}/live/${mapContext.getLiveSessionPublicKey()}/keptenemy`,
            dataType: 'json',
            data: {enemy_ids: [enemy, ...enemy.getPackBuddies()].map(packEnemy => packEnemy.id)},
            success: function (json) {
                if (refreshId === self._latestRefreshId && receivedStateCount === self._receivedStateCount) {
                    self._storeAndApplyState(json);
                }
            },
            error: function (xhr, textStatus, errorThrown) {
                defaultAjaxErrorFn(xhr, textStatus, errorThrown);
                // This request made the response to any earlier fetch stale
                self.refreshState();
            }
        });
    }

    /**
     * @private
     */
    _storeAndApplyState(data: LiveSessionStateData) {
        (getState().getMapContext() as MapContextLiveSession).setLiveSessionState(data);

        this.applyCurrentState();
    }

    /**
     * Applies the state the map context currently holds, unless the map is not ready for it yet.
     */
    applyCurrentState() {
        console.assert(this instanceof LiveSessionStateManager, 'this is not a LiveSessionStateManager', this);

        if (!this._isMapLoaded || this.map.getMapState() instanceof SelectKillZoneEnemySelectionOverpull) {
            return;
        }

        this.apply((getState().getMapContext() as MapContextLiveSession).getLiveSessionState());
    }

    apply(liveSessionState: LiveSessionState) {
        console.assert(this instanceof LiveSessionStateManager, 'this is not a LiveSessionStateManager', this);

        this._applyToEnemies(liveSessionState);
        this._applyToPlayers(liveSessionState);
    }

    /**
     * @private
     */
    _applyToEnemies(liveSessionState: LiveSessionState) {
        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getByName(MAP_OBJECT_GROUP_ENEMY)!;
        let killZoneMapObjectGroup = this.map.mapObjectGroupManager.getByName(MAP_OBJECT_GROUP_KILLZONE)!;

        for (let key in enemyMapObjectGroup.objects) {
            if (!enemyMapObjectGroup.objects.hasOwnProperty(key)) {
                continue;
            }

            let enemy = enemyMapObjectGroup.objects[key];
            if (!(enemy instanceof LiveSessionEnemy)) {
                continue;
            }

            enemy.setKilled(liveSessionState.killedEnemyIds.has(enemy.id));
            enemy.setInCombat(liveSessionState.inCombatEnemyIds.has(enemy.id));
            enemy.setObsolete(liveSessionState.obsoleteEnemyIds.has(enemy.id));
            enemy.setKept(liveSessionState.keptEnemyIds.has(enemy.id));

            let overpulledKillZoneId = liveSessionState.getOverpulledKillZoneId(enemy.id);
            if (overpulledKillZoneId !== null) {
                // The pull must know about the enemy before the enemy changes: the pull it leaves (if any) drops it
                // on the overpulled:changed signal, the pull it joins draws its connection to it
                let killZone = killZoneMapObjectGroup.findMapObjectById(overpulledKillZoneId);
                if (killZone instanceof LiveSessionKillZone) {
                    killZone.addOverpulledEnemy(enemy);
                }
            }
            enemy.setOverpulledKillZoneId(overpulledKillZoneId);
        }
    }

    /**
     * @private
     */
    _applyToPlayers(liveSessionState: LiveSessionState) {
        let playerPositionMapObjectGroup = this.map.mapObjectGroupManager.getByName(MAP_OBJECT_GROUP_PLAYER_POSITION);
        if (!(playerPositionMapObjectGroup instanceof PlayerPositionMapObjectGroup)) {
            return;
        }

        let state = getState();
        let useFacade = state.isCurrentDungeonFacadeEnabled() && state.getMapFacadeStyle() === MAP_FACADE_STYLE_FACADE;

        for (let player of liveSessionState.players) {
            let coordinates = LiveSessionState.getPlayerCoordinates(player, useFacade);

            playerPositionMapObjectGroup.createOrUpdatePlayerPosition(
                player.guid,
                player.name,
                coordinates.lat,
                coordinates.lng,
                coordinates.floor_id,
                player.class_id ?? null,
                player.specialization_id ?? null,
                player.specialization_icon_url ?? null
            );
        }
    }

    cleanup() {
        this.map.unregister(DungeonMap.SIGNALS.MAP_MAPOBJECTGROUPSLOADED, this);
        this.map.unregister(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, this);

        if (this._echoHandler !== null) {
            this._echoHandler.unregister(EchoHandler.SIGNALS.PRESENCE_SUBSCRIBED, this);
        }

        super.cleanup();
    }
}
