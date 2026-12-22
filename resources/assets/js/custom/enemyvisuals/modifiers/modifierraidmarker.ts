import {EnemyVisualModifier, type EnemyVisualModifierTemplateData} from './modifier.ts';
import type {EnemyVisual} from '../enemyvisual.ts';

export class EnemyVisualModifierRaidMarker extends EnemyVisualModifier {
    constructor(enemyvisual: EnemyVisual, index: number) {
        super(enemyvisual, index);
        // If it's loaded already, set it now
        this.iconName = this.enemyvisual.enemy.raid_marker_key;
    }

    /**
     * @inheritDoc
     */
    _getName() {
        return 'raidmarker';
    }

    /**
     * @inheritDoc
     */
    _getValidIconNames() {
        return [''].concat(getState().getMapContext().getStaticRaidMarkers().map(function (raidMarker){
            return raidMarker.key;
        }));
    }

    /**
     * @inheritDoc
     */
    _getLocation(width: number, height: number, margin: number) {
        // Center
        return {
            left: (width / 2) - 13,
            top: (height / 2) - 13
        }
    }

    /**
     * @inheritDoc
     */
    _getTemplateData(width: number, height: number, margin: number): EnemyVisualModifierTemplateData {
        console.assert(this instanceof EnemyVisualModifierRaidMarker, 'this is not an EnemyVisualModifierRaidMarker!', this);

        return $.extend({}, super._getTemplateData(width, height, margin), this._getLocation(width, height, margin), {
            classes: this.iconName === '' || this.iconName === null ? '' : `raid_marker_enemy_icon ${this.iconName}_enemy_icon`,
        });
    }
}
