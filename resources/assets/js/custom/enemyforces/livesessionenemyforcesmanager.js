class LiveSessionEnemyForcesManager extends EnemyForcesManager {
    constructor(map) {
        super(map);

        let self = this;

        // The enemies' initial overpulled/obsolete state is applied during map object group load. We must wait
        // until everything is loaded so that the kill zones have finished accumulating the base enemy forces
        // before we compute an override based on overpulled/obsolete enemies.
        this.map.register(DungeonMap.SIGNALS.MAP_MAPOBJECTGROUPSLOADED, this, function () {
            let enemyMapObjectGroup = self.map.mapObjectGroupManager.getByName(MAP_OBJECT_GROUP_ENEMY);

            // Attach to enemies that may be added later
            enemyMapObjectGroup.register(MapObjectGroup.SIGNALS.OBJECT_ADD, self, function (addEvent) {
                addEvent.data.object.register([Enemy.SIGNALS.OVERPULLED_CHANGED, Enemy.SIGNALS.OBSOLETE_CHANGED], self,
                    self._recalculateEnemyForcesOverride.bind(self));
            });

            // Attach to all enemies that are already loaded
            for (let key in enemyMapObjectGroup.objects) {
                if (enemyMapObjectGroup.objects.hasOwnProperty(key)) {
                    enemyMapObjectGroup.objects[key].register([Enemy.SIGNALS.OVERPULLED_CHANGED, Enemy.SIGNALS.OBSOLETE_CHANGED], self,
                        self._recalculateEnemyForcesOverride.bind(self));
                }
            }

            self._recalculateEnemyForcesOverride();
        });
    }

    /**
     * Recalculates the enemy forces override based on the live overpulled/obsolete enemy state. Overpulled
     * enemies are killed off-route (extra forces, not part of the base count) and are added; obsolete enemies
     * are planned enemies we may now skip and are subtracted. Killed-on-route enemies need no correction as
     * they remain part of their kill zone and are already counted.
     * @private
     */
    _recalculateEnemyForcesOverride() {
        console.assert(this instanceof LiveSessionEnemyForcesManager, 'this is not LiveSessionEnemyForcesManager', this);

        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getByName(MAP_OBJECT_GROUP_ENEMY);

        let overpulledEnemyForces = 0;
        let obsoleteEnemyForces = 0;

        for (let key in enemyMapObjectGroup.objects) {
            if (enemyMapObjectGroup.objects.hasOwnProperty(key)) {
                /** @type {Enemy} */
                let enemy = enemyMapObjectGroup.objects[key];

                if (enemy.getOverpulledKillZoneId() !== null) {
                    overpulledEnemyForces += enemy.getEnemyForces();
                }

                if (enemy.isObsolete()) {
                    obsoleteEnemyForces += enemy.getEnemyForces();
                }
            }
        }

        let override = this.enemyForces + overpulledEnemyForces - obsoleteEnemyForces;

        // When the state returns to baseline, clear the override so the route shows its planned value again
        this.setEnemyForcesOverride(override === this.enemyForces ? null : override);
    }

    cleanup() {
        super.cleanup();

        this.map.unregister(DungeonMap.SIGNALS.MAP_MAPOBJECTGROUPSLOADED, this);

        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getByName(MAP_OBJECT_GROUP_ENEMY);
        enemyMapObjectGroup.unregister(MapObjectGroup.SIGNALS.OBJECT_ADD, this);

        for (let key in enemyMapObjectGroup.objects) {
            if (enemyMapObjectGroup.objects.hasOwnProperty(key)) {
                enemyMapObjectGroup.objects[key].unregister([Enemy.SIGNALS.OVERPULLED_CHANGED, Enemy.SIGNALS.OBSOLETE_CHANGED], this);
            }
        }
    }
}

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module, {exports: LiveSessionEnemyForcesManager});
}
