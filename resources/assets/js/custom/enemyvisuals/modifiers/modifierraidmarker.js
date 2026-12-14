// @ts-nocheck
class EnemyVisualModifierRaidMarker extends EnemyVisualModifier {
    constructor(enemyvisual, index) {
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
    _getLocation(width, height, margin) {
        // Center
        return {
            left: (width / 2) - 13,
            top: (height / 2) - 13
        }
    }

    /**
     * @inheritDoc
     */
    _getTemplateData(width, height, margin) {
        console.assert(this instanceof EnemyVisualModifierRaidMarker, 'this is not an EnemyVisualModifierRaidMarker!', this);

        return $.extend({}, super._getTemplateData(width, height, margin), this._getLocation(width, height, margin), {
            classes: this.iconName === '' || this.iconName === null ? '' : `raid_marker_enemy_icon ${this.iconName}_enemy_icon`,
        });
    }
}

if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, {
        EnemyVisualModifierRaidMarker,
    });
}
