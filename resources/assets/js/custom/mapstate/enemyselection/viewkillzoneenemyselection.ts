import {Enemy} from '../../models/enemy.ts';
import {KillZone, LeafletKillZoneIconEditMode} from '../../models/killzone.ts';
import {EnemySelection} from './enemyselection.ts';

export class ViewKillZoneEnemySelection extends EnemySelection<KillZone> {
    constructor(map: DungeonMap, sourceMapObject: KillZone) {
        super(map, sourceMapObject);
    }

    getName() {
        return 'ViewKillZoneEnemySelection';
    }

    /**
     * Filters an enemy if it should be selected or not.
     * @param source MapObject
     * @param enemyCandidate Enemy
     * @protected
     */
    _filter(source: KillZone, enemyCandidate: Enemy): boolean {
        console.assert(this instanceof ViewKillZoneEnemySelection, 'this is not a ViewKillZoneEnemySelection', this);
        console.assert(source instanceof KillZone, 'source is not a KillZone', source);
        console.assert(enemyCandidate instanceof Enemy, 'enemyCandidate is not an Enemy', enemyCandidate);
        return false;
    }

    /**
     * The way the icon looks when an enemy may be selected.
     * @protected
     */
    _getLayerIcon() {
        console.assert(this instanceof ViewKillZoneEnemySelection, 'this is not a ViewKillZoneEnemySelection', this);
        return LeafletKillZoneIconEditMode;
    }
}
