import {c} from '../../constants.ts';
import {EnemyVisualModifier, type EnemyVisualModifierTemplateData} from './modifier.ts';
import type {EnemyVisual} from '../enemyvisual.ts';

export class EnemyVisualModifierTeeming extends EnemyVisualModifier {
    constructor(enemyvisual: EnemyVisual, index: number) {
        super(enemyvisual, index);
        // If it's loaded already, set it now
        this.iconName = this.enemyvisual.enemy.teeming === 'visible' ? 'teeming' : '';
    }

    /**
     * @inheritDoc
     */
    _getName() {
        return 'teeming';
    }

    /**
     * @inheritDoc
     */
    _getValidIconNames() {
        return [
            '', // we are allowed to have nothing
            'teeming',
        ];
    }

    /**
     * @inheritDoc
     */
    _getVisibleAtZoomLevel() {
        return c.map.enemy.teeming_display_zoom;
    }

    /**
     * @inheritDoc
     */
    _getLocation(width: number, height: number, margin: number) {
        // Bottom left corner
        return {
            left: -8, // 16px wide; divided by 2
            top: height - 8 // 16px wide; divided by 2
        }
    }

    /**
     * @inheritDoc
     */
    _getTemplateData(width: number, height: number, margin: number): EnemyVisualModifierTemplateData {
        console.assert(this instanceof EnemyVisualModifierTeeming, 'this is not an EnemyVisualModifierTeeming!', this);

        return $.extend({}, super._getTemplateData(width, height, margin), this._getLocation(width, height, margin), {
            classes: 'modifier_external ' + this.iconName,
        });
    }
}
