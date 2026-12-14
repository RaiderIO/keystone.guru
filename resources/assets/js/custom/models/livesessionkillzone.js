// @ts-nocheck
/**
 * Splits off all live-session specific concerns (overpulled enemies) from a regular {@see KillZone}, keeping those
 * concerns separated from the base pull behaviour.
 *
 * @property {Number[]} overpulledEnemies List of IDs of enemies that were overpulled in/after this pull
 */
class LiveSessionKillZone extends KillZone {
    constructor(map, layer) {
        super(map, layer);

        // List of IDs of enemies that were overpulled in/after this pull
        this.overpulledEnemies = [];
    }

    /**
     * @inheritDoc
     */
    _createVisual(map) {
        return new LiveSessionKillZoneVisual(map, this);
    }

    /**
     * Get the enemy forces that will be added if this enemy pack is killed.
     */
    getEnemyForces() {
        let result = 0;

        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getByName(MAP_OBJECT_GROUP_ENEMY);

        // We must consider overpulled enemies part of our enemy forces as well - even though they may technically not be part of the current pull
        let allEnemies = this.enemies.concat(this.getOverpulledEnemies());
        for (let i = 0; i < allEnemies.length; i++) {
            /** @type {Enemy} */
            let enemy = enemyMapObjectGroup.findMapObjectById(allEnemies[i]);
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
    getOverpulledEnemies() {
        return this.overpulledEnemies;
    }

    /**
     * Marks an enemy as being overpulled in/after this pull.
     * @param {LiveSessionEnemy} enemy
     */
    addOverpulledEnemy(enemy) {
        console.assert(this instanceof LiveSessionKillZone, 'this was not a LiveSessionKillZone', this);

        if (!this.overpulledEnemies.includes(enemy.id)) {
            this.overpulledEnemies.push(enemy.id);

            enemy.register(Enemy.SIGNALS.OVERPULLED_CHANGED, this, this._enemyOverpulledChanged.bind(this));
            this.signal(KillZone.SIGNALS.KILLZONE_OVERPULLEDENEMYADDED, {enemy: enemy});
        }
    }

    /**
     * Removes an enemy from the list of overpulled enemies.
     * @param {Enemy} enemy
     */
    removeOverpulledEnemy(enemy) {
        console.assert(this instanceof LiveSessionKillZone, 'this was not a LiveSessionKillZone', this);

        let index = $.inArray(enemy.id, this.overpulledEnemies);
        if (index !== -1) {
            // Remove it
            let deleted = this.overpulledEnemies.splice(index, 1);
            if (deleted.length === 1) {
                let enemyMapObjectGroup = this.map.mapObjectGroupManager.getByName(MAP_OBJECT_GROUP_ENEMY);
                let enemy = enemyMapObjectGroup.findMapObjectById(deleted[0]);
                enemy.unregister(Enemy.SIGNALS.OVERPULLED_CHANGED, this);

                this.signal(KillZone.SIGNALS.KILLZONE_OVERPULLEDENEMYREMOVED, {enemy: enemy});
            }
        }
    }

    /**
     * @inheritDoc
     */
    _onEnemyAdded(enemy) {
        enemy.register(Enemy.SIGNALS.OBSOLETE_CHANGED, this, this._enemyObsoleteChanged.bind(this));
    }

    /**
     * @inheritDoc
     */
    _onEnemyRemoved(enemy) {
        enemy.unregister(Enemy.SIGNALS.OBSOLETE_CHANGED, this);
    }

    /**
     * Called whenever the obsolete state of one of our enemies has changed.
     * @param {Object} enemyObsoleteChangedEvent
     * @private
     */
    _enemyObsoleteChanged(enemyObsoleteChangedEvent) {
        this.redrawConnectionsToEnemies();

        this.signal(KillZone.SIGNALS.KILLZONE_OBSOLETEENEMYCHANGED, {enemy: enemyObsoleteChangedEvent.context});
    }

    /**
     * Called whenever the overpulled state of one of our overpulled enemies has changed.
     * @param {Object} enemyOverpulledChangedEvent
     * @private
     */
    _enemyOverpulledChanged(enemyOverpulledChangedEvent) {
        /** @type {Enemy} */
        let enemy = enemyOverpulledChangedEvent.context;

        if (enemy.getOverpulledKillZoneId() !== this.id) {
            this.removeOverpulledEnemy(enemy);
        }

        this.redrawConnectionsToEnemies();
    }

    /**
     * @inheritDoc
     */
    removeExistingConnectionsToEnemies() {
        this.visual.removeOverpulledConnections();

        super.removeExistingConnectionsToEnemies();
    }

    /**
     * @inheritDoc
     */
    redrawConnectionsToEnemies() {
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
    cleanup() {
        let self = this;

        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getByName(MAP_OBJECT_GROUP_ENEMY);
        $.each(enemyMapObjectGroup.objects, function (i, enemy) {
            enemy.unregister(Enemy.SIGNALS.OVERPULLED_CHANGED, self);
            enemy.unregister(Enemy.SIGNALS.OBSOLETE_CHANGED, self);
        });

        super.cleanup();
    }
}

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, {
        LiveSessionKillZone,
    });
}
