// @ts-nocheck
import {Enemy} from '../../models/enemy.js';
import {EnemyPatrol} from '../../models/enemypatrol.js';
import {LeafletKillZoneIconEditMode} from '../../models/killzone.js';
import {EnemySelection} from './enemyselection.js';

export class EnemyPatrolEnemySelection extends EnemySelection {
    constructor(map, sourceMapObject) {
        super(map, sourceMapObject);
    }

    getName() {
        return 'EnemyPatrolEnemySelection';
    }

    disablesTooltips() {
        return true;
    }

    drawsEnemyEditBorder() {
        return true;
    }

    shouldRebuildEnemyVisuals() {
        return true;
    }

    /**
     * Filters an enemy if it should be selected or not.
     * @param {MapObject} source
     * @param {Enemy} enemyCandidate
     * @returns {boolean}
     * @protected
     */
    _filter(source, enemyCandidate) {
        console.assert(this instanceof EnemyPatrolEnemySelection, 'this is not a EnemyPatrolEnemySelection', this);
        console.assert(source instanceof EnemyPatrol, 'source is not an EnemyPatrol', source);
        console.assert(enemyCandidate instanceof Enemy, 'enemyCandidate is not an Enemy', enemyCandidate);

        return true;
    }

    /**
     * The way the icon looks when an enemy may be selected.
     * @protected
     */
    _getLayerIcon() {
        console.assert(this instanceof EnemyPatrolEnemySelection, 'this is not a EnemyPatrolEnemySelection', this);
        return LeafletKillZoneIconEditMode;
    }
}

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
