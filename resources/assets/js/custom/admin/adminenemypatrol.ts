import {c} from '../constants.ts';
import {EnemyPatrol} from '../models/enemypatrol.ts';
import {MapObject} from '../models/mapobject.ts';
import {StateManager} from '../statemanager.ts';
import {AdminEnemyConnections} from './adminenemyconnections.ts';
import type {DungeonMap} from '../dungeonmap.ts';
import type {Enemy} from '../models/enemy.ts';

export class AdminEnemyPatrol extends EnemyPatrol {

    declare enemyConnections: AdminEnemyConnections;

    constructor(map: DungeonMap, layer: L.Polyline | null) {
        super(map, layer);

        this.setSynced(false);

        // Draws the lines from this patrol to each of its connected enemies.
        this.enemyConnections = new AdminEnemyConnections(c.map.adminenemypatrol.polylineOptions);

        getState().register(StateManager.SIGNALS.FLOORID_CHANGED, this, this.redrawConnectionsToEnemies.bind(this));
    }

    /**
     * @inheritDoc
     */
    onSaveSuccess(json: any, massSave: boolean = false): void {
        super.onSaveSuccess(json, massSave);

        this.redrawConnectionsToEnemies();
    }

    /**
     *
     * @private
     */
    _getVisibleEnemiesLatLngs(): L.LatLng[] {
        console.assert(this instanceof EnemyPatrol, 'this was not an EnemyPatrol', this);

        let result: L.LatLng[] = [];
        for (let index in this.enemies) {
            let enemyCandidate = this.enemies[index];

            if (enemyCandidate.shouldBeVisible()) {
                result.push(enemyCandidate.layer!.getLatLng());
            }
        }

        return result;
    }

    /**
     * Must be explicitly overriden since EnemyPatrols cannot be deleted; admin ones can.
     */
    isEditable(): boolean {
        return true;
    }

    addEnemy(enemy: Enemy): void {
        super.addEnemy(enemy);

        enemy.register(MapObject.SIGNALS.OBJECT_CHANGED, this, this.redrawConnectionsToEnemies.bind(this));
    }

    removeEnemy(enemy: Enemy): void {
        super.removeEnemy(enemy);

        enemy.unregister(MapObject.SIGNALS.OBJECT_CHANGED, this);
    }

    /**
     * Removes any existing UI connections to enemies.
     */
    removeExistingConnectionsToEnemies(): void {
        console.assert(this instanceof EnemyPatrol, 'this is not an EnemyPatrol', this);

        this.enemyConnections.remove();
    }

    redrawConnectionsToEnemies(): void {
        console.assert(this instanceof EnemyPatrol, 'this is not an EnemyPatrol', this);

        this.removeExistingConnectionsToEnemies();

        // If the patrol is not visible, don't draw any new stuff
        if (!this.shouldBeVisible()) {
            return;
        }

        // Attached to the patrol group's own layer group, so the Map Elements toggle covers the lines too
        let enemyPatrolMapObjectGroup = this.map.mapObjectGroupManager.getEnemyPatrolMapObjectGroup()!;

        this.enemyConnections.draw(
            enemyPatrolMapObjectGroup.layerGroup,
            this.getLayerLatLng(),
            this._getVisibleEnemiesLatLngs()
        );
    }

    localDelete(massDelete: boolean = false): void {
        super.localDelete(massDelete);

        // Add all the enemies in said pack to the toggle display
        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;

        for (let key in enemyMapObjectGroup.objects) {
            let enemy = enemyMapObjectGroup.objects[key];

            // Detach all enemies from this patrol if it's deleted
            if (enemy.enemy_patrol_id === this.id) {
                enemy.setEnemyPatrol(null);
                enemy.save();
            }
        }

        this.removeExistingConnectionsToEnemies();
    }

    cleanup(): void {
        super.cleanup();

        getState().unregister(StateManager.SIGNALS.FLOORID_CHANGED, this);
    }
}
