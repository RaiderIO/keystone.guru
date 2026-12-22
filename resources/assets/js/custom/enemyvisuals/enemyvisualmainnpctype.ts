import {Enemy} from '../models/enemy.ts';
import {EnemyVisualMain} from './enemyvisualmain.ts';
import type {EnemyVisual} from './enemyvisual.ts';

export class EnemyVisualMainNpcType extends EnemyVisualMain {

    constructor(enemyvisual: EnemyVisual) {
        super(enemyvisual);

        this.iconName = 'humanoid';
        // Set the icon initially to draw the current npc
        this._updateIconName();

        // Register to see if this enemy has any changes to its MDT connected states
        this.enemyvisual.enemy.register(Enemy.SIGNALS.MDT_CONNECTED, this, this._refresh.bind(this));
    }

    _getValidIconNames() {
        return [
            'aberration',
            'beast',
            'demon',
            'dragonkin',
            'elemental',
            'giant',
            'humanoid',
            'mechanical',
            'undead'
        ];
    }

    _getTemplateData() {
        console.assert(this instanceof EnemyVisualMainNpcType, 'this is not an EnemyVisualMainNpcType!', this);

        let data = super._getTemplateData();
        // Just append a single class
        data.main_visual_outer_classes += ' enemy_icon_npc_type';

        return data;
    }

    /**
     * Updates the iconName property based on the enemy's current NPC.
     * @private
     */
    _updateIconName() {
        let npc = this.enemyvisual.enemy.npc;
        if (npc !== null) {
            this.iconName = npc.type.type.toLowerCase();
        }
    }

    /**
     * The NPC on the enemy has been refreshed; rebuild the visual to match.
     */
    _refreshNpc() {
        console.assert(this instanceof EnemyVisualMainNpcType, 'this is not an EnemyVisualMainNpcType!', this);

        this._refresh();
    }

    /**
     * Refreshes the visual.
     * @private
     */
    _refresh() {
        console.assert(this instanceof EnemyVisualMainNpcType, 'this is not an EnemyVisualMainNpcType!', this);
        // Update the icon to a new icon as necessary
        this._updateIconName();
        // Re-draw the visual
        this.setIcon(this.iconName);
    }

    getName(): string {
        return 'EnemyVisualMainNpcType';
    }

    // getSize() {
    //     console.assert(this instanceof EnemyVisualMainNpcType, 'this is not an EnemyVisualMainNpcType!', this);
    //
    //     return this.iconName === 'boss' ? _bigIcon : _smallIcon;
    // }

    cleanup() {
        super.cleanup();
    }
}
