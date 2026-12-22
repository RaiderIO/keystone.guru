import {Signalable} from '../signalable.ts';
import {EnemyVisual} from './enemyvisual.ts';

export interface EnemyVisualCanvasContent {
    /** Classes of the element inside the inner circle. */
    classes: string;
    imageUrl: string | null;
    /**
     * Text centred on the enemy;
     * a null value draws the ::before glyph of an element with the given classes instead.
     */
    text: {value: string | null, classes: string, fontSize: number} | null;
}

export class EnemyVisualIcon extends Signalable {
    declare enemyvisual: EnemyVisual;
    declare iconName: string;

    constructor(enemyvisual: EnemyVisual) {
        super();
        console.assert(enemyvisual instanceof EnemyVisual, 'enemyvisual was not an EnemyVisual', enemyvisual);
        this.enemyvisual = enemyvisual;
        this.iconName = '';
    }

    _getValidIconNames(): string[] {
        return [];
    }

    /**
     * Gets the data that's used to fill the enemy visual template.
     * @protected
     */
    _getTemplateData(width?: number, height?: number, margin?: number): {id: number} {
        console.assert(this instanceof EnemyVisualIcon, 'this was not an EnemyVisualIcon', this);
        return {id: this.enemyvisual.enemy.id};
    }

    /**
     * Return true if the visual should be forced rebuilt always.
     */
    shouldAlwaysRebuild(): boolean {
        // State overlay icons display text that needs to scale with zoom level — always rebuild when active
        return this.enemyvisual.enemy.getStateOverlay() !== null;
    }

    /**
     * Checks if this visual should be refreshed if the number style changed.
     */
    shouldRefreshOnNumberStyleChanged(): boolean {
        return false;
    }

    /**
     * Called whenever the size of this visual should be refreshed
     */
    refreshSize() {

    }

    /**
     * What the canvas renderer draws inside the inner circle, for visuals whose image is not a
     * stylesheet background of the inner element, or that show text.
     */
    getCanvasContent(): EnemyVisualCanvasContent | null {
        return null;
    }

    setIcon(name: string) {
        let validIconNames = this._getValidIconNames();
        // May enter * to match everything
        if (validIconNames.length > 0 && validIconNames[0] !== '*') {
            console.assert(this._getValidIconNames().indexOf(name) >= 0, 'Invalid icon name passed -> ' + name, this);
        }
        this.iconName = name;
        this.enemyvisual.buildVisual();
    }

    getName(): string {
        return 'EnemyVisualIcon';
    }

    cleanup() {
        super.cleanup();
    }
}
