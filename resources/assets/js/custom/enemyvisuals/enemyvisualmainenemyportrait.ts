import {EnemyVisualMain} from './enemyvisualmain.ts';
import type {EnemyVisual} from './enemyvisual.ts';
import type {EnemyVisualCanvasContent} from './enemyvisualicon.ts';

export class EnemyVisualMainEnemyPortrait extends EnemyVisualMain {

    constructor(enemyvisual: EnemyVisual) {
        super(enemyvisual);

        this.iconName = 'enemy_portrait';
    }

    _getValidIconNames() {
        // Nothing is valid, we don't work with icon names. One size fits all!
        return [];
    }

    _getTemplateData() {
        console.assert(this instanceof EnemyVisualMainEnemyPortrait, 'this is not an EnemyVisualMainEnemyPortrait!', this);

        let data = super._getTemplateData();

        return this._addPortraitTemplateData(data);
    }

    /**
     * @inheritDoc
     */
    getCanvasContent(): EnemyVisualCanvasContent {
        return this._getPortraitCanvasContent();
    }

    /**
     * Called whenever the NPC of the enemy has been refreshed.
     */
    _refreshNpc() {
        // Re-draw the visual
        this.setIcon(this.iconName);
    }

    getName(): string {
        return 'EnemyVisualMainEnemyPortrait';
    }
}
