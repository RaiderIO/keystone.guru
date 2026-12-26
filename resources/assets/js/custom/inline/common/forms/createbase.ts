import type {Season} from '../../../../types/mapping.d.ts';
import {InlineCode} from '../../inlinecode.ts';
import type {LevelSliderInitializerOptions} from './shared/levelSliderInitializer.ts';

export interface CommonFormsCreateBaseOptions extends LevelSliderInitializerOptions {
    dungeonSelector: string;
    currentSeason: Season | null;
    nextSeason: Season | null;
    /** Ids of the dungeons that are or were part of a season; only those have key levels and affixes. */
    seasonDungeonIds: number[];
    /** Holds the fields that only apply to those dungeons. */
    seasonFieldsSelector: string;
}

export type KeyLevelSeason = Pick<Season, 'key_level_min' | 'key_level_max'>;

export class CommonFormsCreateBase extends InlineCode {

    declare options: CommonFormsCreateBaseOptions;
    declare levelSliderInitializer: LevelSliderInitializer | null;

    activate() {
        super.activate();

        this.levelSliderInitializer = $(this.options.levelSelector).length > 0 ?
            (new LevelSliderInitializer(this.options)) : null;

        $(`${this.options.dungeonSelector}`).bind('change', this._dungeonChanged.bind(this));

        // Init the slider properly
        this._dungeonChanged();
    }

    _dungeonChanged() {
        let dungeonId = parseInt($(this.options.dungeonSelector).val() as string);

        $(this.options.seasonFieldsSelector).toggle(this.options.seasonDungeonIds.includes(dungeonId));

        let season = this._getSeasonForDungeon(dungeonId);

        // Can be null if no key levels exist for the currently selected game version
        if (this.levelSliderInitializer !== null) {
            if (season === null) {
                this.levelSliderInitializer.update(this.options.keyLevelMinDefault, this.options.keyLevelMaxDefault);
            } else {
                this.levelSliderInitializer.update(season.key_level_min, season.key_level_max);
            }
        }
    }

    _getSeasonForDungeon(dungeonId: number): KeyLevelSeason | null {
        let result = null;
        if (this._seasonHasDungeon(this.options.nextSeason, dungeonId)) {
            result = this.options.nextSeason;
        } else if (this._seasonHasDungeon(this.options.currentSeason, dungeonId)) {
            result = this.options.currentSeason;
        }
        return result;
    }

    _seasonHasDungeon(season: Season | null, dungeonId: number): boolean {
        if (season === null) {
            return false;
        }

        let result = false;
        for (let index in season.season_dungeons) {
            let seasonDungeon = season.season_dungeons[index];
            if (seasonDungeon.dungeon_id === dungeonId) {
                result = true;
                break;
            }
        }

        return result;
    }
}
