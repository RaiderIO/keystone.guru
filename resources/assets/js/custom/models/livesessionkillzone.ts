import {MAP_OBJECT_GROUP_ENEMY} from '../constants.js';
import {LiveSessionKillZoneVisual} from '../killzonevisuals/livesessionkillzonevisual.js';
import {Enemy} from './enemy.ts';
import {KillZone} from './killzone.ts';
import type {DungeonMap} from '../dungeonmap.js';
import type {LiveSessionEnemy} from './livesessionenemy.ts';

/**
 * Splits off all live-session specific concerns (overpulled enemies) from a regular {@see KillZone}, keeping those
 * concerns separated from the base pull behaviour.
 */
export class LiveSessionKillZone extends KillZone {
    // List of IDs of enemies that were overpulled in/after this pull
    declare overpulledEnemies: number[];
    declare visual: LiveSessionKillZoneVisual;
    declare centeroid: L.LatLng;

    constructor(map: DungeonMap, layer: L.Marker | null) {
        super(map, layer);

        // List of IDs of enemies that were overpulled in/after this pull
        this.overpulledEnemies = [];
    }

    /**
     * @inheritDoc
     */
    _createVisual(map: DungeonMap): LiveSessionKillZoneVisual {
        return new LiveSessionKillZoneVisual(map, this);
    }

    /**
     * Get the enemy forces that will be added if this enemy pack is killed.
     */
    getEnemyForces(): number {
        let result = 0;

        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getByName(MAP_OBJECT_GROUP_ENEMY)!;

        // We must consider overpulled enemies part of our enemy forces as well - even though they may technically not be part of the current pull
        let allEnemies = this.enemies.concat(this.getOverpulledEnemies());
        for (let i = 0; i < allEnemies.length; i++) {
            let enemy = enemyMapObjectGroup.findMapObjectById(allEnemies[i]) as Enemy | null;
            // Unless this enemy is obsolete - then it does not count towards this pull
            if (enemy !== null && !enemy.isObsolete()) {
                result += enemy.getEnemyForces();
            }
        }

        return result;
    }

    /**
     * @inheritDoc
     */
    getOverpulledEnemies(): number[] {
        return this.overpulledEnemies;
    }

    /**
     * Marks an enemy as being overpulled in/after this pull.
     */
    addOverpulledEnemy(enemy: LiveSessionEnemy): void {
        console.assert(this instanceof LiveSessionKillZone, 'this was not a LiveSessionKillZone', this);

        if (!this.overpulledEnemies.includes(enemy.id)) {
            this.overpulledEnemies.push(enemy.id);

            enemy.register(Enemy.SIGNALS.OVERPULLED_CHANGED, this, this._enemyOverpulledChanged.bind(this));
            this.signal(KillZone.SIGNALS.KILLZONE_OVERPULLEDENEMYADDED, {enemy: enemy});
        }
    }

    /**
     * Removes an enemy from the list of overpulled enemies.
     */
    removeOverpulledEnemy(enemy: Enemy): void {
        console.assert(this instanceof LiveSessionKillZone, 'this was not a LiveSessionKillZone', this);

        let index = $.inArray(enemy.id, this.overpulledEnemies);
        if (index !== -1) {
            // Remove it
            let deleted = this.overpulledEnemies.splice(index, 1);
            if (deleted.length === 1) {
                let enemyMapObjectGroup = this.map.mapObjectGroupManager.getByName(MAP_OBJECT_GROUP_ENEMY)!;
                let enemy = enemyMapObjectGroup.findMapObjectById(deleted[0]) as Enemy;
                enemy.unregister(Enemy.SIGNALS.OVERPULLED_CHANGED, this);

                this.signal(KillZone.SIGNALS.KILLZONE_OVERPULLEDENEMYREMOVED, {enemy: enemy});
            }
        }
    }

    /**
     * @inheritDoc
     */
    _onEnemyAdded(enemy: Enemy): void {
        enemy.register(Enemy.SIGNALS.OBSOLETE_CHANGED, this, this._enemyObsoleteChanged.bind(this));
    }

    /**
     * @inheritDoc
     */
    _onEnemyRemoved(enemy: Enemy): void {
        enemy.unregister(Enemy.SIGNALS.OBSOLETE_CHANGED, this);
    }

    /**
     * Called whenever the obsolete state of one of our enemies has changed.
     * @private
     */
    _enemyObsoleteChanged(enemyObsoleteChangedEvent: {context: Enemy}): void {
        this.redrawConnectionsToEnemies();

        this.signal(KillZone.SIGNALS.KILLZONE_OBSOLETEENEMYCHANGED, {enemy: enemyObsoleteChangedEvent.context});
    }

    /**
     * Called whenever the overpulled state of one of our overpulled enemies has changed.
     * @private
     */
    _enemyOverpulledChanged(enemyOverpulledChangedEvent: {context: Enemy}): void {
        let enemy = enemyOverpulledChangedEvent.context;

        if (enemy.getOverpulledKillZoneId() !== this.id) {
            this.removeOverpulledEnemy(enemy);
        }

        this.redrawConnectionsToEnemies();
    }

    /**
     * @inheritDoc
     */
    removeExistingConnectionsToEnemies(): void {
        this.visual.removeOverpulledConnections();

        super.removeExistingConnectionsToEnemies();
    }

    /**
     * @inheritDoc
     */
    redrawConnectionsToEnemies(): void {
        console.assert(this instanceof LiveSessionKillZone, 'this is not a LiveSessionKillZone', this);

        super.redrawConnectionsToEnemies();

        // Add connections from each overpulled enemy to our location
        let overpulledEnemyLatLngs = this._getVisibleEntitiesLatLngs(this.overpulledEnemies);

        if (overpulledEnemyLatLngs.length > 0) {
            this.centeroid = this.getLayerCenteroid();
            this.visual.drawOverpulledConnections(this.centeroid, overpulledEnemyLatLngs, this.color);
        }
    }

    /**
     * @inheritDoc
     */
    cleanup(): void {
        let self = this;

        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getByName(MAP_OBJECT_GROUP_ENEMY)!;
        $.each(enemyMapObjectGroup.objects, function (i, enemy: Enemy) {
            enemy.unregister(Enemy.SIGNALS.OVERPULLED_CHANGED, self);
            enemy.unregister(Enemy.SIGNALS.OBSOLETE_CHANGED, self);
        });

        super.cleanup();
    }
}
