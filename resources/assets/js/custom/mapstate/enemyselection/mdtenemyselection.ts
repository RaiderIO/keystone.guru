import {Enemy, MDTEnemyIconSelected} from '../../models/enemy.ts';
import {EnemySelection} from './enemyselection.ts';

export class MDTEnemySelection extends EnemySelection<Enemy> {
    constructor(map: DungeonMap, sourceMapObject: Enemy) {
        super(map, sourceMapObject);
    }

    getName() {
        return 'MDTEnemySelection';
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
     * @protected
     */
    _filter(source: Enemy, enemyCandidate: Enemy): boolean {
        console.assert(source instanceof Enemy, 'source is not an Enemy', source);
        console.assert(source.is_mdt, 'source not an MDT Enemy', source);
        console.assert(enemyCandidate instanceof Enemy, 'enemyCandidate is not an Enemy', enemyCandidate);

        return !enemyCandidate.is_mdt && enemyCandidate.getMdtNpcId() === source.npc_id;
    }

    /**
     * The way the icon looks when an enemy may be selected.
     * @protected
     */
    _getLayerIcon() {
        return MDTEnemyIconSelected;
    }
}
