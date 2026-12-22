import {EnemySelection} from './enemyselection.ts';

/**
 * Active while the mapper edits a box-selected group of enemies at once (see AdminEnemyMultiEdit). Draws the
 * selection border around exactly the selected enemies, and keeps their own edit popups from opening.
 */
export class EnemyMultiEditEnemySelection extends EnemySelection<null> {
    declare enemies: Enemy[];

    constructor(map: DungeonMap, enemies: Enemy[]) {
        super(map, null);

        this.enemies = enemies;
    }

    getName() {
        return 'EnemyMultiEditEnemySelection';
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
     * Every enemy save is sent the moment the popup is submitted.
     */
    shouldWarnUnsavedChanges(): boolean {
        return false;
    }

    /**
     * @protected
     */
    _filter(source: null, enemyCandidate: Enemy): boolean {
        return this.enemies.includes(enemyCandidate);
    }
}
