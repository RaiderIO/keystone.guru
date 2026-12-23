import {Enemy} from '../../../../models/enemy.ts';
import {SearchFilter} from './filter.ts';

export class SearchFilterIncludedEnemies extends SearchFilter {
    declare onChange: () => void;
    /** Set by the sidebar before it activates its filters. */
    declare enemyMapObjectGroup: EnemyMapObjectGroup | null;
    declare onChangeTimeoutId: ReturnType<typeof setTimeout> | null;

    constructor(onChange: () => void) {
        super(null, onChange, {
            array: true
        });

        this.enemyMapObjectGroup = null;

        this.onChangeTimeoutId = null;
    }

    activate() {
        super.activate();

        for (let index in this.enemyMapObjectGroup!.objects) {
            let enemy = this.enemyMapObjectGroup!.objects[index];

            enemy.register(Enemy.SIGNALS.INCLUDED_CHANGED, this, this._includedChanged.bind(this));
        }
    }

    _includedChanged() {
        console.assert(this instanceof SearchFilterIncludedEnemies, 'this is not a SearchFilterIncludedEnemies', this);

        // Ensure that if this function is called multiple times in quick succession, only the last call triggers the onChange event
        if (this.onChangeTimeoutId !== null) {
            clearTimeout(this.onChangeTimeoutId);
        }

        let self = this;
        this.onChangeTimeoutId = setTimeout(() => {
            self.onChange();
        }, 100);
    }

    getValue(): string[] | null {
        let includedEnemies: string[] = [];

        for (let index in this.enemyMapObjectGroup!.objects) {
            let enemy = this.enemyMapObjectGroup!.objects[index] as SearchEnemy;

            if (enemy.isIncluded()) {
                includedEnemies.push(`${enemy.npc_id};${enemy.mdt_id}`);
            }
        }

        return includedEnemies.length === 0 ? null : includedEnemies;
    }

    setValue(value: string) {
        let enemies = value.split(',').map(item => item.split(';'));
        for (let index in enemies) {
            let enemy = this.enemyMapObjectGroup!.getEnemyByNpcIdAndMdtId(parseInt(enemies[index][0]), parseInt(enemies[index][1])) as SearchEnemy | null;
            if (enemy !== null) {
                enemy.setIncluded(true);
            }
        }
    }

    getFilterHeaderText() {
        return lang.get('js.filter_input_included_enemies_header').replace(':value', `${this.getValue()?.length ?? 0}`);
    }
}
