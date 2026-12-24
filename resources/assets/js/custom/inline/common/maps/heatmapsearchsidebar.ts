import {COMBAT_LOG_EVENT_EVENT_TYPE_NPC_DEATH, COMBAT_LOG_EVENT_EVENT_TYPE_PLAYER_DEATH, COMBAT_LOG_EVENT_EVENT_TYPE_PLAYER_SPELL} from '../../../constants.ts';
import {SearchInlineHeatmapBase} from '../../base/searchinlineheatmapbase.ts';
import type {HeatmapSearchBaseOptions} from '../../base/searchinlineheatmapbase.ts';

/** The filters whose values only mean something within one season. */
const SEASON_BOUND_PARAMS = ['minPeriod', 'maxPeriod', 'includeAffixIds', 'includeAffixIds[]', 'excludeAffixIds', 'minItemLevel', 'maxItemLevel'];

export interface HeatmapSearchOptions extends HeatmapSearchBaseOptions {
    keyLevelMin: number;
    keyLevelMax: number;
    itemLevelMin: number;
    itemLevelMax: number;
    playerDeathsMin: number;
    playerDeathsMax: number;
    durationMin: number;
    durationMax: number;
    filterEventTypeContainerSelector: string;
    filterEventTypeSelector: string;
    filterDataTypeContainerSelector: string;
    filterDataTypeSelector: string;
    filterPlayerSpellsContainerSelector: string;
    filterPlayerSpellsSelector: string;
    filterRegionContainerSelector: string;
    filterRegionSelector: string;
    filterKeyLevelSelector: string;
    filterItemLevelSelector: string;
    filterPlayerDeathsSelector: string;
    filterAffixesSelector: string;
    isPastSeason: boolean;
    filterSeasonSelector: string;
    filterWeeklyAffixGroupsSelector: string;
    filterClassesSelector: string;
    filterSpecializationsSelector: string;
    filterClassesPlayerDeathsContainerSelector: string;
    filterClassesPlayerDeathsSelector: string;
    filterSpecializationsPlayerDeathsContainerSelector: string;
    filterSpecializationsPlayerDeathsSelector: string;
    filterDurationSelector: string;
}

/**
 * The heatmap sidebar of a dungeon, with the Mythic+ filter set.
 */
export class CommonMapsHeatmapSearchSidebar extends SearchInlineHeatmapBase<HeatmapSearchOptions> {

    /**
     * @protected
     */
    _createFilters(): Record<string, SearchFilter> {
        let self = this;

        return {
            'type': new SearchFilterRadioEventType(this.options.filterEventTypeContainerSelector, this.options.filterEventTypeSelector, function () {
                self._applyEventTypeVisibility();

                self._search();
            }),
            'dataType': new SearchFilterRadioDataType(this.options.filterDataTypeContainerSelector, this.options.filterDataTypeSelector, this._search.bind(this)),
            'includePlayerSpellIds':new SearchFilterPlayerSpells(this.options.filterPlayerSpellsSelector, this._search.bind(this)),
            'region': new SearchFilterRadioRegion(this.options.filterRegionContainerSelector, this.options.filterRegionSelector, this._search.bind(this)),
            'keyLevel': new SearchFilterMythicLevel(this.options.filterKeyLevelSelector, this._search.bind(this), this.options.keyLevelMin, this.options.keyLevelMax),
            'itemLevel': new SearchFilterItemLevel(this.options.filterItemLevelSelector, this._search.bind(this), this.options.itemLevelMin, this.options.itemLevelMax),
            'playerDeaths': new SearchFilterPlayerDeaths(this.options.filterPlayerDeathsSelector, this._search.bind(this), this.options.playerDeathsMin, this.options.playerDeathsMax),
            'includeAffixIds': new SearchFilterAffixes(this.options.filterAffixesSelector, this._search.bind(this)),
            'weeklyAffixGroups': new SearchFilterWeeklyAffixGroups(this.options.filterWeeklyAffixGroupsSelector, function () {
                self._selectWeeksInBetween(self.options.filterWeeklyAffixGroupsSelector);

                self._search();
            }),
            'includeClassIds': new SearchFilterClasses(this.options.filterClassesSelector, this._search.bind(this)),
            'includeSpecIds': new SearchFilterSpecializations(this.options.filterSpecializationsSelector, this._search.bind(this)),
            'includePlayerDeathClassIds': new SearchFilterClassesPlayerDeaths(this.options.filterClassesPlayerDeathsSelector, this._search.bind(this)),
            'includePlayerDeathSpecIds': new SearchFilterSpecializationsPlayerDeaths(this.options.filterSpecializationsPlayerDeathsSelector, this._search.bind(this)),
            'duration': new SearchFilterDuration(this.options.filterDurationSelector, this._search.bind(this), this.options.durationMin, this.options.durationMax),

            'excludeSpecIds': new SearchFilterPassThrough(),
            'excludeClassIds': new SearchFilterPassThrough(),
            'excludeAffixIds': new SearchFilterPassThrough(),
            'excludePlayerDeathSpecIds': new SearchFilterPassThrough(),
            'excludePlayerDeathClassIds': new SearchFilterPassThrough(),
            // 'includePlayerSpellIds': new SearchFilterPassThrough(),
            'showSidebar': new SearchFilterPassThrough(),
            'token': new SearchFilterPassThrough(),
            'season': new SearchFilterPassThrough(),
        };
    }

    activate() {
        super.activate();

        $(this.options.filterSeasonSelector).on('change', (event) => {
            this._navigateTo(this._getSeasonUrl($(event.currentTarget).val() as string));
        });
    }

    /**
     * The server renders the map, the weeks and the affixes of a season, so another season is another page.
     *
     * @returns The current page for another season, with every filter that still applies.
     */
    protected _getSeasonUrl(season: string): string {
        let url = new URL(window.location.href);

        SEASON_BOUND_PARAMS.forEach((name) => url.searchParams.delete(name));
        url.searchParams.set('season', season);

        return url.toString();
    }

    protected _navigateTo(url: string) {
        window.location.assign(url);
    }

    /**
     * @protected
     */
    _applyFilterVisibility() {
        this._applyEventTypeVisibility();
    }

    /**
     * Enables/disables the filters that only apply to a specific event type, and shows/hides their containers
     * (which the blade renders hidden by default).
     *
     * @protected
     */
    _applyEventTypeVisibility() {
        console.assert(this instanceof CommonMapsHeatmapSearchSidebar, 'this is not a CommonMapsHeatmapSearchSidebar', this);

        // Pass through mode means the sidebar is hidden entirely (see 'passThroughEverything' in
        // heatmapsearch.blade.php) and the filters are fully controlled by whoever embedded us - there's no UI
        // to keep in sync, so don't disable any of the filters they passed based on the event type.
        if (this.options.passThroughEverything) {
            return;
        }

        let eventType = this.filters['type'].getValue();

        let isNpcDeath = eventType === COMBAT_LOG_EVENT_EVENT_TYPE_NPC_DEATH;
        $(this.options.filterDataTypeContainerSelector).toggle(isNpcDeath);
        this.filters['dataType'].toggle(isNpcDeath);


        let isPlayerDeath = eventType === COMBAT_LOG_EVENT_EVENT_TYPE_PLAYER_DEATH;
        $(this.options.filterClassesPlayerDeathsContainerSelector).toggle(isPlayerDeath);
        $(this.options.filterSpecializationsPlayerDeathsContainerSelector).toggle(isPlayerDeath);
        this.filters['includePlayerDeathClassIds'].toggle(isPlayerDeath);
        this.filters['includePlayerDeathSpecIds'].toggle(isPlayerDeath);


        let isPlayerSpell = eventType === COMBAT_LOG_EVENT_EVENT_TYPE_PLAYER_SPELL;
        $(this.options.filterPlayerSpellsContainerSelector).toggle(isPlayerSpell);
        this.filters['includePlayerSpellIds'].toggle(isPlayerSpell);
    }
}
