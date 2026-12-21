import {c} from '../constants.ts';
import {EnemyPatrol} from '../models/enemypatrol.ts';
import {MapObject} from '../models/mapobject.ts';
import {StateManager} from '../statemanager.ts';
import {AdminEnemyConnections} from './adminenemyconnections.js';

export class AdminEnemyPatrol extends EnemyPatrol {

    constructor(map, layer) {
        super(map, layer);

        this.setSynced(false);

        // Draws the lines from this patrol to each of its connected enemies.
        this.enemyConnections = new AdminEnemyConnections(c.map.adminenemypatrol.polylineOptions);

        getState().register(StateManager.SIGNALS.FLOORID_CHANGED, this, this.redrawConnectionsToEnemies.bind(this));
    }

    /**
     * @inheritDoc
     */
    onSaveSuccess(json, massSave = false) {
        super.onSaveSuccess(json, massSave);

        this.redrawConnectionsToEnemies();
    }

    /**
     *
     * @returns {*[]}
     * @private
     */
    _getVisibleEnemiesLatLngs() {
        console.assert(this instanceof EnemyPatrol, 'this was not an EnemyPatrol', this);

        let result = [];
        for (let index in this.enemies) {
            let enemyCandidate = this.enemies[index];

            if (enemyCandidate.shouldBeVisible()) {
                result.push(/** @type {L.Marker} */ (enemyCandidate.layer).getLatLng());
            }
        }

        return result;
    }

    /**
     * Must be explicitly overriden since EnemyPatrols cannot be deleted; admin ones can.
     * @returns {boolean}
     */
    isEditable() {
        return true;
    }

    /**
     * @param {Enemy} enemy
     */
    addEnemy(enemy) {
        super.addEnemy(enemy);

        enemy.register(MapObject.SIGNALS.OBJECT_CHANGED, this, this.redrawConnectionsToEnemies.bind(this));
    }

    /**
     * @param {Enemy} enemy
     */
    removeEnemy(enemy) {
        super.removeEnemy(enemy);

        enemy.unregister(MapObject.SIGNALS.OBJECT_CHANGED, this);
    }

    /**
     * Removes any existing UI connections to enemies.
     */
    removeExistingConnectionsToEnemies() {
        console.assert(this instanceof EnemyPatrol, 'this is not an EnemyPatrol', this);

        this.enemyConnections.remove();
    }

    /**
     *
     */
    redrawConnectionsToEnemies() {
        console.assert(this instanceof EnemyPatrol, 'this is not an EnemyPatrol', this);

        this.removeExistingConnectionsToEnemies();

        // If the patrol is not visible, don't draw any new stuff
        if (!this.shouldBeVisible()) {
            return;
        }

        // Attached to the patrol group's own layer group, so the Map Elements toggle covers the lines too
        let enemyPatrolMapObjectGroup = this.map.mapObjectGroupManager.getEnemyPatrolMapObjectGroup();

        this.enemyConnections.draw(
            enemyPatrolMapObjectGroup.layerGroup,
            this.getLayerLatLng(),
            this._getVisibleEnemiesLatLngs()
        );
    }

    localDelete(massDelete = false) {
        super.localDelete(massDelete);

        // Add all the enemies in said pack to the toggle display
        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup();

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

    cleanup() {
        super.cleanup();

        getState().unregister(StateManager.SIGNALS.FLOORID_CHANGED, this);
    }
}
