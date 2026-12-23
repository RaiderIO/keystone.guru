import {DungeonMap} from '../dungeonmap.ts';
import {Enemy} from './enemy.ts';
import type {EnemyStateOverlay} from './enemy.ts';

export class SearchEnemy extends Enemy {
    declare included: boolean;
    declare excluded: boolean;

    constructor(map: DungeonMap, layer: L.Marker | null) {
        super(map, layer);

        this.included = false;
        this.excluded = false;
    }

    isIncluded(): boolean {
        return this.included;
    }

    setIncluded(value: boolean): void {
        console.assert(this instanceof SearchEnemy, 'this is not a SearchEnemy', this);
        if (this.included !== value) {
            this.included = value;
            this.signal(Enemy.SIGNALS.INCLUDED_CHANGED);
        }
    }

    isExcluded(): boolean {
        return this.excluded;
    }

    setExcluded(value: boolean): void {
        console.assert(this instanceof SearchEnemy, 'this is not a SearchEnemy', this);
        if (this.excluded !== value) {
            this.excluded = value;
            this.signal(Enemy.SIGNALS.EXCLUDED_CHANGED);
        }
    }

    /**
     * Precedence: excluded (red cross) → included (green plus).
     */
    getStateOverlay(): EnemyStateOverlay | null {
        if (this.excluded) {
            return {iconClass: 'fa-times-circle', colorClass: 'text-danger'};
        } else if (this.included) {
            return {iconClass: 'fa-plus-circle', colorClass: 'text-success'};
        }
        return null;
    }

    toString(): string {
        return 'SearchEnemy-' + this.id;
    }
}
