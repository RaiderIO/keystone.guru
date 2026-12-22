import {DUNGEON_DIFFICULTY_10_MAN} from '../constants.ts';
import {MapContext} from './mapcontext.ts';
import {MapContextMappingVersion} from './mapcontextmappingversion.ts';
import type {MapContextOptions} from './mapcontext.ts';

export interface MapContextDungeonExploreOptions extends MapContextOptions {
    featuredAffixes: {key: string}[];
    seasonWeeks?: {week: number, period: number}[];
}

export class MapContextDungeonExplore extends MapContextMappingVersion {
    declare _options: MapContextDungeonExploreOptions;
    declare _dungeonDifficulty: number;

    constructor(options: MapContextDungeonExploreOptions) {
        super(options);

        this._dungeonDifficulty = DUNGEON_DIFFICULTY_10_MAN;
    }

    /**
     * When mapping a dungeon assume we have all affixes so things show up properly
     */
    hasAffix(affix: string): boolean {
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

    getDungeonDifficulty(): number | null {
        return this._dungeonDifficulty;
    }

    /**
     * Shows the enemies of another raid size, e.g. the ones that only exist on 25-man.
     */
    setDungeonDifficulty(dungeonDifficulty: number) {
        if (this._dungeonDifficulty === dungeonDifficulty) {
            return;
        }

        this._dungeonDifficulty = dungeonDifficulty;

        this.signal(MapContext.SIGNALS.DUNGEONDIFFICULTY_CHANGED, {dungeonDifficulty: dungeonDifficulty});
    }

    getFeaturedAffixes(): {key: string}[] {
        return this._options.featuredAffixes;
    }

    /**
     * The most recent season's weeks, each paired with the keystone leaderboard period it falls in.
     */
    getSeasonWeeks(): {week: number, period: number}[] {
        return this._options.seasonWeeks ?? [];
    }
}
