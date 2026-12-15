import {NPC_CLASSIFICATION_ID_BOSS, NPC_CLASSIFICATION_ID_FINAL_BOSS} from '../constants.js';
import {Enemy} from '../models/enemy.js';
import {EnemyVisualMain} from './enemyvisualmain.js';

export class EnemyVisualMainEnemyClass extends EnemyVisualMain {

    constructor(enemyvisual) {
        super(enemyvisual);

        this.iconName = 'melee';
        // Set the icon initially to draw the current npc
        this._updateIconName();

        // Register to see if this enemy has any changes to its MDT connected states
        this.enemyvisual.enemy.register(Enemy.SIGNALS.MDT_CONNECTED, this, this._refresh.bind(this));
    }

    _getValidIconNames() {
        return [
            'boss',
            'melee',
            'caster',
            'healer',
            'ranged',
            'enchanted',
            'tide',
            'void',
            'caster_melee',
            'healer_caster',
            'healer_melee',
            'ranged_caster',
            'ranged_healer',
            'ranged_melee',
        ];
    }

    _getTemplateData() {
        console.assert(this instanceof EnemyVisualMainEnemyClass, 'this is not an EnemyVisualMainEnemyClass!', this);

        let data = super._getTemplateData();
        // Just append a single class
        data.main_visual_outer_classes += ' enemy_icon_npc_class';

        return data;
    }

    /**
     * Updates the iconName property based on the enemy's current NPC.
     * @private
     */
    _updateIconName() {
        let npc = this.enemyvisual.enemy.npc;
        if (npc !== null) {
            if ([NPC_CLASSIFICATION_ID_BOSS, NPC_CLASSIFICATION_ID_FINAL_BOSS].includes(npc.classification_id)) {
                this.iconName = 'boss';
            } else {
                // Enchanted Emissary
                if (npc.id === 155432) {
                    this.iconName = 'enchanted';
                } else if (npc.id === 155433) {
                    this.iconName = 'void';
                } else if (npc.id === 155434) {
                    this.iconName = 'tide';
                } else {
                    this.iconName = npc.class.key;
                }
            }
        }
    }

    /**
     * The NPC on the enemy has been refreshed; rebuild the visual to match.
     */
    _refreshNpc() {
        console.assert(this instanceof EnemyVisualMainEnemyClass, 'this is not an EnemyVisualMainEnemyClass!', this);

        this._refresh();
    }

    /**
     * Refreshes the visual.
     * @private
     */
    _refresh() {
        console.assert(this instanceof EnemyVisualMainEnemyClass, 'this is not an EnemyVisualMainEnemyClass!', this);
        // Update the icon to a new icon as necessary
        this._updateIconName();
        // Re-draw the visual
        this.setIcon(this.iconName);
    }

    // getSize() {
    //     console.assert(this instanceof EnemyVisualMainEnemyClass, 'this is not an EnemyVisualMainEnemyClass!', this);
    //
    //     return this.iconName === 'boss' ? _bigIcon : _smallIcon;
    // }

    /**
     * @returns {string}
     */
    getName() {
        return 'EnemyVisualMainEnemyClass';
    }

    cleanup() {
        super.cleanup();

        // No longer interested in this
        this.enemyvisual.enemy.unregister(Enemy.SIGNALS.MDT_CONNECTED, this);
    }
}

// Exported for unit tests only. Guarded so it is inert in the browser, where `module` is undefined
// and this file is concatenated into the bundle.
