import {getHandlebarsDefaultVariables} from '../util.js';
import {MapContextDungeonRoute} from '../mapcontext/mapcontextdungeonroute.js';
import {EnemyVisualMain} from './enemyvisualmain.js';

export class EnemyVisualMainEnemyWorth extends EnemyVisualMain {
    static RATING_GREAT = 'great';
    static RATING_GOOD = 'good';
    static RATING_AVERAGE = 'average';
    static RATING_POOR = 'poor';
    static RATING_BAD = 'bad';
    static RATING_NONE = 'none';

    constructor(enemyvisual) {
        super(enemyvisual);

        this.iconName = this._getIconName();

        let mapContext = getState().getMapContext();
        if (mapContext instanceof MapContextDungeonRoute) {
            mapContext.register(MapContextDungeonRoute.SIGNALS.LEVELMIN_CHANGED, this, () => this._refreshNpc());
        }
    }

    /**
     * The rating band of a worth score, on the same boundaries as NpcWorthScore::getRating().
     *
     * @param {Number|null} score
     * @returns {String} One of the RATING_* constants; RATING_NONE when there is no score.
     */
    static getRating(score) {
        let roundedScore = EnemyVisualMainEnemyWorth.roundScore(score);

        if (roundedScore === null) {
            return EnemyVisualMainEnemyWorth.RATING_NONE;
        } else if (roundedScore >= 1.5) {
            return EnemyVisualMainEnemyWorth.RATING_GREAT;
        } else if (roundedScore >= 0.5) {
            return EnemyVisualMainEnemyWorth.RATING_GOOD;
        } else if (roundedScore > -0.5) {
            return EnemyVisualMainEnemyWorth.RATING_AVERAGE;
        } else if (roundedScore > -1.5) {
            return EnemyVisualMainEnemyWorth.RATING_POOR;
        }

        return EnemyVisualMainEnemyWorth.RATING_BAD;
    }

    /**
     * One decimal, halves away from zero as PHP's round() does.
     *
     * @param {Number|null|undefined} score
     * @returns {Number|null}
     */
    static roundScore(score) {
        if (score === null || score === undefined) {
            return null;
        }

        return Math.sign(score) * Math.round(Math.abs(score) * 10) / 10;
    }

    /**
     * @param {Number|null} score
     * @returns {String} "+1.2", "0.0", "-0.8", or an empty string without a score.
     */
    static formatScore(score) {
        let roundedScore = EnemyVisualMainEnemyWorth.roundScore(score);
        if (roundedScore === null) {
            return '';
        }

        return `${roundedScore > 0 ? '+' : ''}${roundedScore.toFixed(1)}`;
    }

    /**
     * The score of this enemy's NPC in the bracket of the route's key level, or in the bracket with the most runs
     * when there is no route.
     *
     * @returns {Number|null}
     */
    _getScore() {
        let npc = this.enemyvisual.enemy.npc;
        if (npc === null) {
            return null;
        }

        let mapContext = getState().getMapContext();
        let worthScore = mapContext.getNpcWorthScore(
            npc.id,
            mapContext instanceof MapContextDungeonRoute ? mapContext.getLevelMin() : null
        );

        return worthScore === null ? null : worthScore.score;
    }

    _getIconName() {
        return `worth_${EnemyVisualMainEnemyWorth.getRating(this._getScore())}`;
    }

    _getValidIconNames() {
        return [
            EnemyVisualMainEnemyWorth.RATING_GREAT,
            EnemyVisualMainEnemyWorth.RATING_GOOD,
            EnemyVisualMainEnemyWorth.RATING_AVERAGE,
            EnemyVisualMainEnemyWorth.RATING_POOR,
            EnemyVisualMainEnemyWorth.RATING_BAD,
            EnemyVisualMainEnemyWorth.RATING_NONE,
        ].map(rating => `worth_${rating}`);
    }

    _getTemplateData() {
        console.assert(this instanceof EnemyVisualMainEnemyWorth, 'this is not an EnemyVisualMainEnemyWorth!', this);

        let data = super._getTemplateData();

        data.main_visual_outer_classes += ' enemy_icon_npc_enemy_worth text-center';
        let template = Handlebars.templates['map_enemy_visual_enemy_worth_template'];

        let displayText = this._getDisplayText();
        let mainVisualData = $.extend({}, getHandlebarsDefaultVariables(), {
            id: this.enemyvisual.enemy.id,
            display_text: displayText,
            width: this._getTextWidth(displayText.length),
        });

        data.main_visual_html = template(mainVisualData);

        return data;
    }

    /**
     * @inheritDoc
     */
    getCanvasContent() {
        let displayText = this._getDisplayText();

        return {
            classes: 'enemy_icon_npc_enemy_worth_inner',
            imageUrl: null,
            text: displayText === '' ? null :
                {value: displayText, classes: 'my-auto w-100', fontSize: this._getTextWidth(displayText.length)},
        };
    }

    /**
     * Called whenever the NPC of the enemy, or the key level that picks its score's bracket, has changed.
     */
    _refreshNpc() {
        this.setIcon(this._getIconName());
    }

    /**
     * @returns {String}
     * @private
     */
    _getDisplayText() {
        return EnemyVisualMainEnemyWorth.formatScore(this._getScore());
    }

    refreshSize() {
        super.refreshSize();

        let displayText = this._getDisplayText();
        $(`#map_enemy_visual_${this.enemyvisual.enemy.id}_enemy_worth`)
            .css('font-size', `${this._getTextWidth(displayText.length)}px`)
        ;
    }

    /**
     * @returns {String}
     */
    getName() {
        return 'EnemyVisualMainEnemyWorth';
    }

    cleanup() {
        let mapContext = getState().getMapContext();
        if (mapContext instanceof MapContextDungeonRoute) {
            mapContext.unregister(MapContextDungeonRoute.SIGNALS.LEVELMIN_CHANGED, this);
        }

        super.cleanup();
    }
}
