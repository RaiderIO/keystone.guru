import {DUNGEON_DIFFICULTY_10_MAN} from '../constants.ts';
import {MapContext} from './mapcontext.js';
import {MapContextMappingVersion} from './mapcontextmappingversion.js';

export class MapContextDungeonExplore extends MapContextMappingVersion {
    constructor(options) {
        super(options);

        /** @type {number} */
        this._dungeonDifficulty = DUNGEON_DIFFICULTY_10_MAN;
    }

    /**
     * When mapping a dungeon assume we have all affixes so things show up properly
     * @param {String} affix
     * @returns {boolean}
     */
    hasAffix(affix) {
        let featuredAffixes = this.getFeaturedAffixes();

        // Loop over featuredAffixes object
        for (let index in featuredAffixes) {
            if (featuredAffixes.hasOwnProperty(index)) {
                let featuredAffix = featuredAffixes[index];
                if (featuredAffix.key === affix) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     *
     * @returns {Number|null}
     */
    getDungeonDifficulty() {
        return this._dungeonDifficulty;
    }

    /**
     * Shows the enemies of another raid size, e.g. the ones that only exist on 25-man.
     * @param {Number} dungeonDifficulty
     */
    setDungeonDifficulty(dungeonDifficulty) {
        if (this._dungeonDifficulty === dungeonDifficulty) {
            return;
        }

        this._dungeonDifficulty = dungeonDifficulty;

        this.signal(MapContext.SIGNALS.DUNGEONDIFFICULTY_CHANGED, {dungeonDifficulty: dungeonDifficulty});
    }

    getFeaturedAffixes() {
        return this._options.featuredAffixes;
    }

    /**
     * The most recent season's weeks, each paired with the keystone leaderboard period it falls in.
     * @returns {{week: Number, period: Number}[]}
     */
    getSeasonWeeks() {
        return this._options.seasonWeeks ?? [];
    }
}
