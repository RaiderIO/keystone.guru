const {signalsOf} = require('../../test/signals');
// LiveSessionEnemyForcesManager is a global-script class in the concatenated bundle; its base class is stubbed so the
// source can be required. The recalculation runs on a bare prototype instance so the constructor's map wiring never
// has to.

global.EnemyForcesManager = class EnemyForcesManager {
    static SIGNALS = signalsOf('EnemyForcesManager');
};
global.MAP_OBJECT_GROUP_ENEMY = 'enemy';

const LiveSessionEnemyForcesManager = require('./livesessionenemyforcesmanager');

/**
 * @param {{forces: Number, overpulledKillZoneId?: Number|null, obsolete?: Boolean}} options
 */
function createEnemy({forces, overpulledKillZoneId = null, obsolete = false}) {
    return {
        getEnemyForces: () => forces,
        getOverpulledKillZoneId: () => overpulledKillZoneId,
        isObsolete: () => obsolete,
    };
}

/**
 * @param {Object[]} enemies
 * @param {Number} enemyForces
 */
function createManager(enemies, enemyForces) {
    const manager = Object.create(LiveSessionEnemyForcesManager.prototype);
    manager.enemyForces = enemyForces;
    manager.setEnemyForcesOverride = vi.fn();
    manager.map = {
        mapObjectGroupManager: {
            getByName: () => ({objects: Object.fromEntries(enemies.map((enemy, index) => [index, enemy]))}),
        },
    };

    return manager;
}

describe('LiveSessionEnemyForcesManager._recalculateEnemyForcesOverride', () => {
    it('_recalculateEnemyForcesOverride_givenOverpulledAndObsoleteEnemies_overridesWithTheCorrectedForcesSilently', () => {
        // Arrange
        const log = vi.spyOn(console, 'log').mockImplementation(() => {
        });
        const manager = createManager([
            createEnemy({forces: 5, overpulledKillZoneId: 7}),
            createEnemy({forces: 3, obsolete: true}),
            createEnemy({forces: 11}),
        ], 100);

        // Act
        manager._recalculateEnemyForcesOverride();

        // Assert
        expect(manager.setEnemyForcesOverride).toHaveBeenCalledWith(102);
        expect(log).not.toHaveBeenCalled();
    });

    it('_recalculateEnemyForcesOverride_givenNoCorrection_clearsTheOverride', () => {
        // Arrange
        const manager = createManager([createEnemy({forces: 11})], 100);

        // Act
        manager._recalculateEnemyForcesOverride();

        // Assert
        expect(manager.setEnemyForcesOverride).toHaveBeenCalledWith(null);
    });
});
