import {Enemy} from '../../models/enemy.ts';
import {EnemySelection} from './enemyselection.ts';

export class DungeonRouteSearchEnemySelection extends EnemySelection<null> {
    constructor(map: DungeonMap, sourceMapObject: null) {
        super(map, sourceMapObject);
    }

    getName() {
        return 'DungeonRouteSearchEnemySelection';
    }

    /**
     * Filters an enemy if it should be selected or not.
     * @protected
     */
    _filter(source: null, enemyCandidate: Enemy): boolean {
        console.assert(enemyCandidate instanceof Enemy, 'enemyCandidate is not an Enemy', enemyCandidate);

        return true;
    }

    /**
     * The way the icon looks when an enemy may be selected.
     * @protected
     */
    _getLayerIcon() {
        return null;
    }
}
