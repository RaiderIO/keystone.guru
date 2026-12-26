import {CommonFormsCreateBase} from './createbase.ts';
import type {CommonFormsCreateBaseOptions, KeyLevelSeason} from './createbase.ts';

export interface CommonFormsCreateRouteOptions extends CommonFormsCreateBaseOptions {
    /** The key levels of the season an existing route is in. Null when the dungeon decides. */
    routeSeason: KeyLevelSeason | null;
}

export class CommonFormsCreateRoute extends CommonFormsCreateBase {

    declare options: CommonFormsCreateRouteOptions;

    _getSeasonForDungeon(dungeonId: number): KeyLevelSeason | null {
        return this.options.routeSeason ?? super._getSeasonForDungeon(dungeonId);
    }
}
