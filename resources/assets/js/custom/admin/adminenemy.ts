import {TEEMING_HIDDEN, TEEMING_VISIBLE, c} from '../constants.ts';
import {DungeonMap} from '../dungeonmap.ts';
import {DeleteMapState} from '../mapstate/deletemapstate.ts';
import {EnemyForcesCheckpointEnemySelection} from '../mapstate/enemyselection/enemyforcescheckpointenemyselection.ts';
import {EnemyPatrolEnemySelection} from '../mapstate/enemyselection/enemypatrolenemyselection.ts';
import {EnemySelection} from '../mapstate/enemyselection/enemyselection.ts';
import {MDTEnemySelection} from '../mapstate/enemyselection/mdtenemyselection.ts';
import {MapObjectMapState} from '../mapstate/mapobjectmapstate.ts';
import {Enemy} from '../models/enemy.ts';
import {MapObject} from '../models/mapobject.ts';
import {StateManager} from '../statemanager.ts';
import {getHandlebarsDefaultVariables} from '../util.ts';
import type {MapState} from '../mapstate/mapstate.ts';
import type {AdminEnemyForcesCheckpoint} from './adminenemyforcescheckpoint.ts';
import type {AdminEnemyPatrol} from './adminenemypatrol.ts';
import type {NpcHealthPayload} from '../../types/map-payload.d.ts';

export class AdminEnemy extends Enemy {
    declare enemyPatrol: AdminEnemyPatrol | null;
    declare currentPatrolPolyline: L.Layer & {disable: () => void} | null;
    declare _previousConnectedEnemyId: number;
    declare _connectedEnemy: AdminEnemy | null;
    declare enemyConnectionLayerGroup: L.LayerGroup | null;

    constructor(map: DungeonMap, layer: L.Marker | null) {
        super(map, layer);

        let self = this;

        this.npc_id = null;
        // Init to an empty value
        this.enemy_pack_id = null;
        this.enemy_patrol_id = null;
        /** May be set when loaded from server */
        this.enemyPatrol = null;
        // Filled when we're currently drawing a patrol line
        this.currentPatrolPolyline = null;

        // Used by MDT enemy to keep track of the previously connected enemy.
        // When the connected enemy changed, we need to update both the old (remove connection) and new enemy (create new connection)
        // This ID helps keep track of the old enemy.
        this._previousConnectedEnemyId = -1;
        // Cached connected enemy
        this._connectedEnemy = null;

        this.setSynced(false);

        this.enemyConnectionLayerGroup = null;

        // When we're synced, connect to our connected enemy
        this.register([MapObject.SIGNALS.SHOWN, MapObject.SIGNALS.HIDDEN], this, function (hiddenEvent) {
            if (hiddenEvent.data.visible) {
                self.redrawConnectionsToEnemies();
            } else {
                self.removeExistingConnectionToEnemy();
            }
        });

        // When successful, re-set our NPC
        this.register(MapObject.SIGNALS.SAVE_SUCCESS, this, function (saveSuccessEvent) {
            let json = saveSuccessEvent.data.json;
            // May be null if not set at all (yet)
            if (json.hasOwnProperty('npc') && json.npc !== null) {
                self.setNpc(json.npc);
            }

            // In case floor ID changed
            let enemyMapObjectGroup = self.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;
            enemyMapObjectGroup.setMapObjectVisibility(self, self.shouldBeVisible());

            // Ensure that skippable property is synced to all of our pack buddies - if you pull this pack,
            // you also pull all our buddies. If you can skip one of us, you can skip all of us.
            let packBuddies = self.getPackBuddies();
            for (let index in packBuddies) {
                if (!packBuddies.hasOwnProperty(index)) {
                    continue;
                }

                let packBuddy = packBuddies[index];
                if (packBuddy.skippable !== self.skippable) {
                    packBuddy.skippable = self.skippable;
                    packBuddy.save();
                }
            }
        });

        getState().register(StateManager.SIGNALS.MDTMAPPINGMODEENABLED_CHANGED, this, function () {
            if (self.is_mdt) {
                self.bindTooltip();
            }
        });
    }

    /**
     * Called when enemy selection for this enemy has changed (started/finished)
     * @inheritDoc
     */
    _onMapStateChanged(mapStateChangedEvent: {data: {previousMapState: MapState | null, newMapState: MapState | null}}): void {
        console.assert(this instanceof AdminEnemy, 'this is not an AdminEnemy', this);
        super._onMapStateChanged(mapStateChangedEvent);

        // Redraw any changes as necessary
        // this.redrawConnectionToMDTEnemy();

        // Get whatever object is handling the enemy selection
        let enemySelection = mapStateChangedEvent.data.newMapState === null ?
            mapStateChangedEvent.data.previousMapState :
            mapStateChangedEvent.data.newMapState;

        // Only if we WERE ever selecting enemies. Tooltips are NOT unbound/rebound here to keep them
        // out of the way during selection - DungeonMap#setMapState() hides them with a CSS class for
        // every MapState.disablesTooltips() state instead. Doing it by unbinding left the enemies
        // nearest the selected object with a null Leaflet tooltip while their icon kept the focus
        // listener leaflet leaks on unbind, so clicking one of them threw (#128).
        if (enemySelection instanceof EnemySelection && this.layer !== null) {
            if (!(mapStateChangedEvent.data.newMapState instanceof EnemySelection) &&
                enemySelection.getMapObject() === this) {
                // May save when nothing has changed, but that's okay
                let connectedEnemy = this.getConnectedMDTEnemy();
                if (connectedEnemy !== null) {
                    // Save them, not us
                    connectedEnemy.save();
                }

                if (this._previousConnectedEnemyId > 0) {
                    let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;
                    let previousEnemy = enemyMapObjectGroup.findMapObjectById(this._previousConnectedEnemyId);
                    // Must be found..
                    if (previousEnemy !== null) {
                        previousEnemy.save();
                        previousEnemy.bindTooltip();
                    } else {
                        console.error('Unable to find previous enemy', this._previousConnectedEnemyId);
                    }
                }

                // Reset it for the next time
                this._previousConnectedEnemyId = -1;
            }
        }
    }

    /**
     * Get the MDT enemy that is attached to this enemy. NOT the other way around.
     */
    getConnectedMDTEnemy(): AdminEnemy | null {
        console.assert(this instanceof AdminEnemy, 'this was not an AdminEnemy', this);

        let result: AdminEnemy | null = null;

        if (this._connectedEnemy === null) {
            let self = this;

            let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;
            // We're an enemy, we need to find an MDT enemy instead
            if (!this.is_mdt && this.mdt_id !== null) {
                let foundMDTEnemy = false;
                $.each(enemyMapObjectGroup.objects as Record<string, AdminEnemy>, function (i, mdtEnemy) {
                    // Keep track of if we even have MDT enemies on this dungeon (a lot of dungeons moved to legacy MDT)
                    foundMDTEnemy = foundMDTEnemy || mdtEnemy.is_mdt;

                    // Only MDT enemies, mdtEnemy.mdt_id is actually the clone index for MDT, combined with npc_id this gives us
                    // a unique ID
                    if (mdtEnemy.floor_id === self.floor_id &&
                        mdtEnemy.is_mdt && self.getMdtNpcId() === mdtEnemy.npc_id &&
                        self.mdt_id === mdtEnemy.mdt_id) {
                        result = mdtEnemy;
                        return false;
                    }
                });

                if (foundMDTEnemy && result === null) {
                    console.error(`Unable to find MDT enemy when this enemy is coupled to one! (is_mdt: ${this.is_mdt}, mdt_id: ${this.mdt_id})`, self);
                }
            }
            // We're an MDT enemy and we're looking for our enemy
            else if (this.is_mdt && this.enemy_id > 0) {
                $.each(enemyMapObjectGroup.objects as Record<string, AdminEnemy>, function (i, enemy) {
                    // Only normal enemies, the MDT enemy has a direct ID link to the enemy
                    if (!enemy.is_mdt && self.enemy_id === enemy.id) {
                        result = enemy;
                        return false;
                    }
                });

                if (result === null) {
                    console.error(`Unable to find enemy when this MDT enemy is coupled to one! (is_mdt: ${this.is_mdt}, mdt_id: ${this.mdt_id})`, self);
                }
            }
        } else {
            result = this._connectedEnemy;
        }

        return result;
    }

    /**
     * Detaches the connected MDT enemy from this enemy.
     */
    detachConnectedEnemy(): void {
        console.assert(this instanceof AdminEnemy, 'this is not an AdminEnemy', this);
        this.mdt_id = null;
        this._connectedEnemy = null;
    }

    /**
     * Set this enemy to be selectable whenever the user wants to select enemies.
     */
    setSelectable(value: boolean): void {
        super.setSelectable(value);

        if (this.visual !== null) {
            // Refresh the icon
            this.visual.refresh();
        }
    }

    /**
     * May only edit when we're not an MDT enemy
     */
    isEditable(): boolean {
        console.assert(this instanceof AdminEnemy, 'this is not an AdminEnemy', this);
        return !this.is_mdt;
    }

    /**
     * Unlike normal enemies, admin enemies may be deleted.
     */
    isDeletable(): boolean {
        return !this.is_mdt
    }

    /**
     * Checks if the enemy this enemy is connected to disagrees with it on faction or teeming.
     */
    isMismatched(connectedEnemy: AdminEnemy): boolean {
        return connectedEnemy.faction !== this.faction ||
            ((connectedEnemy.teeming === 'visible' && this.teeming !== 'visible') ||
                (connectedEnemy.teeming === 'hidden' && this.teeming !== 'hidden'));
    }

    /**
     * Triggered when an enemy was selected by the user when edit mode was enabled.
     * @param enemy The enemy that was selected (or de-selected). Will add/remove the enemy to the list to be redrawn.
     */
    enemySelected(enemy: AdminEnemy): void {
        console.assert(this instanceof AdminEnemy, 'this is not an AdminEnemy', this);
        console.assert(enemy instanceof AdminEnemy, 'enemy is not an AdminEnemy', enemy);

        this.connectToEnemy(enemy);

        // Finish the selection, we generally don't want to make changes multiple times. We can always restart the procedure
        this.map.setMapState(null);
    }

    connectToEnemy(mdtEnemy: AdminEnemy): void {
        // Keep track of what we had
        this._previousConnectedEnemyId = this.enemy_id;

        // Unset any previously connected enemy; detach them from this MDT enemy, it no longer wants you (sorry :c)
        if (this._previousConnectedEnemyId > 0) {
            let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;
            let previousEnemy = enemyMapObjectGroup.findMapObjectById(this._previousConnectedEnemyId) as AdminEnemy;
            previousEnemy.detachConnectedEnemy();
            // Remove its visual connection, probably better served using events but that'd add too much complexity for now
            previousEnemy.redrawConnectionsToEnemies();
        }

        // We couple the enemy to ourselves (MDT enemy), not the other way around
        // This helps with drawing the lines
        mdtEnemy.mdt_id = this.mdt_id;
        this.enemy_id = mdtEnemy.id;
        // Couple this as well (one way) so that the visual knows the npc ids don't match
        this.mdt_npc_id = mdtEnemy.mdt_npc_id;

        // Fire an event to notify everyone an enemy has been selected for this
        this.signal(Enemy.SIGNALS.MDT_CONNECTED, {target: mdtEnemy});
        mdtEnemy.signal(Enemy.SIGNALS.MDT_CONNECTED, {target: this});

        // Redraw ourselves
        this.redrawConnectionsToEnemies();
        this.visual!.refresh();
    }

    /**
     * Removes any existing UI connections to enemies.
     */
    removeExistingConnectionToEnemy(): void {
        console.assert(this instanceof AdminEnemy, 'this was not an AdminEnemy', this);

        // Remove previous layers if it's needed
        if (this.enemyConnectionLayerGroup !== null) {
            let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;
            enemyMapObjectGroup.layerGroup.removeLayer(this.enemyConnectionLayerGroup);
            this.enemyConnectionLayerGroup = null;
        }
    }

    /**
     * Redraw connections to the enemy
     */
    redrawConnectionsToEnemies(): void {
        console.assert(this instanceof AdminEnemy, 'this was not an AdminEnemy', this);

        this.removeExistingConnectionToEnemy();

        // If this enemy is connected to an MDT enemy
        let connectedEnemies: {enemy: Enemy | null, options: L.PolylineOptions}[] = [{
            enemy: this.getExclusiveEnemy(),
            options: c.map.adminenemy.exclusiveEnemyOptions
        }];

        let connectedMDTEnemy = getState().getMdtMappingModeEnabled() ? this.getConnectedMDTEnemy() : null;
        if (connectedMDTEnemy !== null) {
            connectedEnemies.push({
                enemy: connectedMDTEnemy,
                options: this.isMismatched(connectedMDTEnemy) ?
                    c.map.adminenemy.mdtPolylineMismatchOptions :
                    c.map.adminenemy.mdtPolylineOptions
            });
        }

        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;

        // Only when we should..
        for (let index in connectedEnemies) {
            let connectedEnemy = connectedEnemies[index];

            if (connectedEnemy.enemy !== null) {
                if (enemyMapObjectGroup.isMapObjectVisible(this) &&
                    enemyMapObjectGroup.isMapObjectVisible(connectedEnemy.enemy)) {
                    // One layer group holds every connection, so that removing it removes them all
                    if (this.enemyConnectionLayerGroup === null) {
                        this.enemyConnectionLayerGroup = new L.LayerGroup();
                        enemyMapObjectGroup.layerGroup.addLayer(this.enemyConnectionLayerGroup);
                    }

                    // Draw a line to the MDT enemy
                    let layer = L.polyline([
                        connectedEnemy.enemy.layer!.getLatLng(),
                        this.layer!.getLatLng()
                    ], connectedEnemy.options);

                    // do not prevent clicking on anything else
                    this.enemyConnectionLayerGroup.setZIndex(-1000);
                    this.enemyConnectionLayerGroup.addLayer(layer);
                }
            }
        }
    }

    /**
     * Called when the layer is initialized.
     */
    onLayerInit(): void {
        console.assert(this instanceof AdminEnemy, 'this was not an AdminEnemy', this);
        super.onLayerInit();

        let self = this;
        self.map.leafletMap.on('contextmenu', function () {
            if (self.currentPatrolPolyline !== null) {
                self.map.leafletMap.addLayer(self.currentPatrolPolyline);
                self.currentPatrolPolyline.disable();
            }
        });

        // Show a permanent tooltip for the pack's name
        self.layer!.on('click', function (this: L.Marker) {
            // When deleting, we shouldn't have these interactions
            // Only when we're an MDT enemy!
            let currentMapState = self.map.getMapState();
            if (self.is_mdt && !(currentMapState instanceof DeleteMapState)) {
                // Can only interact with select mode if we're the one that is currently being selected
                if (currentMapState === null) {
                    let mdtEnemySelection = new MDTEnemySelection(self.map, self);
                    mdtEnemySelection.register(EnemySelection.SIGNALS.ENEMYSELECTION_ENEMYSELECTED, this, function (selectedEvent) {
                        self.enemySelected(selectedEvent.data.enemy);
                    });

                    // Start selecting enemies
                    self.map.setMapState(mdtEnemySelection);
                }
                // User clicks the object again to cancel the procedure
                else if (currentMapState instanceof MapObjectMapState && currentMapState.getMapObject() === self) {
                    // Do not unregister enemyselectionmodechanged here; it may be changed externally as well
                    self.map.setMapState(null);
                }
            }

            if (currentMapState instanceof EnemyForcesCheckpointEnemySelection) {
                let enemyForcesCheckpoint = currentMapState.getMapObject() as AdminEnemyForcesCheckpoint;
                // Clicking an enemy that is already in the checkpoint removes it again
                let newCheckpoint = enemyForcesCheckpoint.id === self.enemy_forces_checkpoint_id ? null : enemyForcesCheckpoint;

                self.setEnemyForcesCheckpoint(newCheckpoint);
                self.save();

                // A pack is pulled as a whole, so it belongs to a checkpoint as a whole
                let checkpointPackBuddies = self.getPackBuddies();
                for (let index in checkpointPackBuddies) {
                    let packBuddyEnemy = checkpointPackBuddies[index];
                    packBuddyEnemy.setEnemyForcesCheckpoint(newCheckpoint);
                    packBuddyEnemy.save();
                }

                enemyForcesCheckpoint.refreshPill();
                // Keeps the (floor-independent) snackbar's count/percentage in step
                self.map.signal(DungeonMap.SIGNALS.ENEMYFORCESCHECKPOINT_MEMBERSCHANGED, {enemyForcesCheckpoint: enemyForcesCheckpoint});

                // Deliberately NOT stopping the map state here - unlike a patrol, a checkpoint is built out
                // of many enemies, and can span floors. The admin closes it themselves (Escape, or the
                // button on the checkpoint) once they're done.
            }

            if (currentMapState instanceof EnemyPatrolEnemySelection) {
                // We just got assigned an enemy patrol!
                let enemyPatrol = currentMapState.getMapObject() as AdminEnemyPatrol;
                // If we've assigned the patrol, clicking it again will unassign the enemy patrol
                self.setEnemyPatrol(enemyPatrol.id === self.enemy_patrol_id ? null : enemyPatrol)
                self.save();

                // We just got assigned an enemy patrol, also assign it to any of our pack buddies
                let packBuddies = self.getPackBuddies();
                for (let index in packBuddies) {
                    let packBuddyEnemy = packBuddies[index];
                    packBuddyEnemy.setEnemyPatrol(self.enemyPatrol);
                    packBuddyEnemy.save();
                }

                // Regardless if we were setting or unsetting, redraw the connections
                enemyPatrol.redrawConnectionsToEnemies();

                // Stop the map state
                self.map.setMapState(null);
            }
        });

        // When we're moved, keep drawing the connections anew
        self.layer!.on('move', function () {
            self.redrawConnectionsToEnemies();

            let connectedMDTEnemy = self.getConnectedMDTEnemy();
            if (connectedMDTEnemy !== null) {
                connectedMDTEnemy.redrawConnectionsToEnemies();
            }

            let connectedExclusiveEnemy = self.getExclusiveEnemy() as AdminEnemy | null;
            if (connectedExclusiveEnemy !== null) {
                connectedExclusiveEnemy.redrawConnectionsToEnemies();
            }
        });
    }

    bindTooltip(): void {
        console.assert(this instanceof AdminEnemy, 'this is not an AdminEnemy', this);
        let template = Handlebars.templates['map_enemy_tooltip_template'];

        // Determine what to show for enemy forces based on override or not
        let enemyForces: number | string = this.enemy_forces;

        // Admin maps have 0 enemy forces
        if (this.enemy_forces_override !== null || enemyForces >= 1) {
            // @TODO This HTML probably needs to go somewhere else
            if (this.enemy_forces_override !== null) {
                enemyForces = '<s>' + enemyForces + '</s> ' +
                    '<span style="color: orange;">' + this.enemy_forces_override + '</span> ' + this._getPercentageString(this.enemy_forces_override);
            } else if (enemyForces >= 1) {
                enemyForces = enemyForces + ' ' + this._getPercentageString(enemyForces);
            }
        } else if (enemyForces === -1) {
            enemyForces = 'unknown';
        }

        let mapContext = getState().getMapContext();

        let healths: {game_version: string, health: string, percentage: number | null}[] = [];
        if (this.npc !== null) {
            healths = this.npc.npc_healths!.map(function (this: AdminEnemy, health: NpcHealthPayload) {
                return {
                    'game_version': lang.get(mapContext.getGameVersionById(health.game_version_id)!.name!),
                    'health': mapContext.getNpcHealth(this.npc!, false, health.game_version_id).toLocaleString(),
                    'percentage': health.percentage,
                }
            }.bind(this));
        }

        let worthScore = this.npc === null ? null : mapContext.getNpcWorthScore(this.npc.id);
        let worthScoreInfo = worthScore === null ? null : this._getWorthScoreInfo(worthScore);

        let data = $.extend({}, getHandlebarsDefaultVariables(), {
            npc_name: this.npc === null ? lang.get('js.no_npc_found_label') : lang.get(this.npc.name),
            worth_score_label: worthScoreInfo === null ? null : worthScoreInfo.key,
            worth_score: worthScoreInfo === null ? null : worthScoreInfo.value,
            enemy_forces: enemyForces,
            healths: healths,
            teeming: (this.teeming === TEEMING_VISIBLE ? 'yes' : (this.teeming === TEEMING_HIDDEN ? TEEMING_HIDDEN : 'no')),
            is_teeming: this.teeming === TEEMING_VISIBLE,
            id: this.id,
            size: c.map.enemy.calculateSize(
                this.npc === null ?
                    mapContext.getNpcsMinHealth() :
                    mapContext.getNpcHealth(this.npc),
                mapContext.getNpcsMinHealth(),
                mapContext.getNpcsMaxHealth()
            ),
            faction: this.faction,
            seasonal_type: this.seasonal_type,
            seasonal_index: this.seasonal_index,
            npc_id: this.npc_id,
            npc_id_type: typeof this.npc_id,
            exclusive_enemy_id: this.exclusive_enemy_id,
            attached_to_pack: this.enemy_pack_id !== null ? `true (${this.enemy_pack_id})` : 'false',
            attached_to_patrol: this.enemy_patrol_id !== null ? `true (${this.enemy_patrol_id})` : 'false',
            skippable: this.skippable,

            visual: this.visual !== null ? this.visual.getName() : 'undefined',

            is_mdt: this.is_mdt ? 'true' : 'false',
            mdt_id: this.mdt_id,
            mdt_npc_id: this.mdt_npc_id,
            enemy_id: this.enemy_id
        });

        // Remove any previous tooltip
        if (this.layer !== null) {
            this.unbindTooltip();
            this.layer.bindTooltip(template(data), {
                direction: 'top',
                // Same class Enemy#bindTooltip() uses, so DungeonMap#setMapState() can suppress the
                // admin map's enemy tooltips through CSS too (see .map_enemy_tooltips_suppressed).
                className: 'map_enemy_tooltip',
            });
        }
    }

    localDelete(massDelete: boolean = false): void {
        super.localDelete(massDelete);

        if (this.enemyPatrol !== null) {
            this.enemyPatrol.removeEnemy(this);
            this.enemyPatrol.redrawConnectionsToEnemies();
        }
    }

    cleanup(): void {
        super.cleanup();

        // We're done with this event now (after finishing! otherwise we won't process the result)
        this.map.unregister(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, this);
        this.unregister(MapObject.SIGNALS.SAVE_SUCCESS, this);
    }
}
