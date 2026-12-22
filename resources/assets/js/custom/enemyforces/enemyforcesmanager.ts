import {Signalable} from '../signalable.ts';
import type {SignalEvent} from '../signalable.ts';
import {MapObjectGroup} from '../mapobjectgroups/mapobjectgroup.js';
import {KillZoneMapObjectGroup} from '../mapobjectgroups/killzonemapobjectgroup.js';

export class EnemyForcesManager extends Signalable {
    static SIGNALS = Object.freeze({
        ...Signalable.SIGNALS,
        ENEMYFORCES_CHANGED: 'enemyforces:changed',
    });

    declare map: DungeonMap;
    declare enemyForces: number;
    declare enemyForcesOverride: number | null;

    constructor(map: DungeonMap) {
        super();
        let self = this;

        this.map = map;

        this.enemyForces = 0;
        this.enemyForcesOverride = null;

        // On route load, this will also fill the enemy forces to the value they should be as the route is loaded
        let killZoneMapObjectGroup = this.map.mapObjectGroupManager.getKillZoneMapObjectGroup();
        // May be null in admin setting where there's no kill zones
        if (killZoneMapObjectGroup !== null) {
            killZoneMapObjectGroup.register(KillZoneMapObjectGroup.SIGNALS.KILLZONE_ENEMYADDED, this, function (addEvent) {
                self._setEnemyForces(self.enemyForces + addEvent.data.enemy.getEnemyForces());
            });
            killZoneMapObjectGroup.register(KillZoneMapObjectGroup.SIGNALS.KILLZONE_ENEMYREMOVED, this, function (removedEvent) {
                self._setEnemyForces(self.enemyForces - removedEvent.data.enemy.getEnemyForces());
            });
            killZoneMapObjectGroup.register(KillZoneMapObjectGroup.SIGNALS.KILLZONE_ENEMIESCHANGED, this, function (changedEvent) {
                self._setEnemyForces(self.enemyForces - changedEvent.data.previousForces + changedEvent.data.newForces);
            });
            killZoneMapObjectGroup.register(MapObjectGroup.SIGNALS.OBJECT_ADD, this, function (addEvent) {
                addEvent.data.object.register(KillZone.SIGNALS.KILLZONE_CHANGED, self, self._onKillZoneChanged.bind(self));
            });
        }
    }

    /**
     *
     * @private
     */
    _onKillZoneChanged(objectChangedEvent: SignalEvent) {
        console.assert(this instanceof EnemyForcesManager, 'this is not EnemyForcesManager', this);

        if (typeof objectChangedEvent.data.enemy_forces !== 'undefined') {
            this._setEnemyForces(objectChangedEvent.data.enemy_forces);
        }
    }

    /**
     * Sets the enemy forces to a specific value.
     * @private
     */
    _setEnemyForces(value: number) {
        console.assert(this instanceof EnemyForcesManager, 'this is not EnemyForcesManager', this);

        let previousEnemyForces = this.enemyForces;

        if (previousEnemyForces !== value) {
            this.enemyForces = value;

            // If there's an override, we don't fire this. We don't want to fire an event for incorrect values.
            // It's still valid to set the above in case the override is removed again later.
            if (this.enemyForcesOverride === null) {
                this.signal(EnemyForcesManager.SIGNALS.ENEMYFORCES_CHANGED, {
                    previousEnemyForces: previousEnemyForces,
                    currentEnemyForces: this.enemyForces
                });
            }
        }
    }

    setEnemyForcesOverride(value: number | null) {
        console.assert(this instanceof EnemyForcesManager, 'this is not EnemyForcesManager', this);

        let previousEnemyForces = this.getEnemyForces();

        this.enemyForcesOverride = value;

        this.signal(EnemyForcesManager.SIGNALS.ENEMYFORCES_CHANGED, {
            previousEnemyForces: previousEnemyForces,
            currentEnemyForces: this.getEnemyForces()
        });
    }

    /**
     * Get the amount of enemy forces that the route currently kills.
     */
    getEnemyForces(): number {
        console.assert(this instanceof EnemyForcesManager, 'this is not EnemyForcesManager', this);

        return this.enemyForcesOverride ?? this.enemyForces;
    }

    /**
     * Get the enemy forces that may have been forcefully set.
     */
    getEnemyForcesOverride(): number | null {
        console.assert(this instanceof EnemyForcesManager, 'this is not EnemyForcesManager', this);

        return this.enemyForcesOverride;
    }

    /**
     * Get the total amount of enemy forces that the given enemies are worth.
     *
     * Unlike getEnemyForces(), which only counts what the route pulls, this describes how much enemy
     * forces those enemies represent regardless of pull state. That difference is deliberate:
     * KillZone.getEnemyForces() skips obsolete enemies because an obsolete enemy is not pulled, but an
     * obsolete enemy is still standing there and still yields its enemy forces to whoever walks past
     * it. Only enemies that aren't actually present at all (wrong seasonal type/affix) are skipped, so
     * the total always matches what is drawn on the map.
     */
    getEnemyForcesForEnemies(enemies: Enemy[]): number {
        console.assert(this instanceof EnemyForcesManager, 'this is not EnemyForcesManager', this);

        let result = 0;

        for (let index in enemies) {
            let enemy: Enemy = enemies[index];

            if (enemy !== null && !enemy.shouldBeIgnored()) {
                result += enemy.getEnemyForces();
            }
        }

        return result;
    }

    /**
     * Get the amount of enemy forces that are required to complete this dungeon.
     */
    getEnemyForcesRequired(): number {
        console.assert(this instanceof EnemyForcesManager, 'this is not EnemyForcesManager', this);

        let mapContext = getState().getMapContext();
        let result = mapContext.getEnemyForcesRequired();

        if (mapContext.getTeeming() && mapContext.getEnemyForcesRequiredTeeming() > 0) {
            result = mapContext.getEnemyForcesRequiredTeeming();
        }

        return result;
    }

    cleanup() {
        super.cleanup();

        // Unreg from map
        this.map.unregister(DungeonMap.SIGNALS.MAP_MAPOBJECTGROUPSLOADED, this);
        // Unreg killzones
        let killzoneMapObjectGroup = this.map.mapObjectGroupManager.getKillZoneMapObjectGroup()!;
        killzoneMapObjectGroup.unregister(MapObjectGroup.SIGNALS.OBJECT_ADD, this);
        killzoneMapObjectGroup.unregister(KillZoneMapObjectGroup.SIGNALS.KILLZONE_ENEMYREMOVED, this);
        killzoneMapObjectGroup.unregister(KillZoneMapObjectGroup.SIGNALS.KILLZONE_ENEMYADDED, this);
        killzoneMapObjectGroup.unregister(KillZoneMapObjectGroup.SIGNALS.KILLZONE_ENEMIESCHANGED, this);
    }
}
