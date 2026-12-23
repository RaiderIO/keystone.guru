import type {AffixGroup, Season} from '../../../../types/mapping.d.ts';
import {InlineCode} from '../../inlinecode.ts';

export interface CommonGroupAffixesOptions {
    /** The route being edited; null when a new one is created. */
    dungeonroute: object | null;
    selectSelector: string;
    dungeonSelector: string;
    teemingSelector: string | null;
    seasonalIndexSelector: string;
    /** Empty for a new route: this week's affix group of the selected dungeon is selected instead. */
    defaultSelected: number[];
    allAffixGroups: AffixGroup[];
    /** Expansion key per dungeon id. */
    dungeonExpansions: Record<string, string>;
    /** This week's affix group per expansion key. */
    currentAffixes: Record<string, AffixGroup | null>;
    currentSeason: Season;
    nextSeason: Season | null;
}

export class CommonGroupAffixes extends InlineCode {

    declare options: CommonGroupAffixesOptions;
    /** Ids of the selected affix groups; null until the first dungeon is known. */
    declare currentSelection: number[] | null;
    declare currentSelectionExpansionKey: string | null;
    declare hasDungeonRoute: boolean;
    declare _automaticSeasonalIndexChange: boolean;

    activate() {
        super.activate();

        console.assert(this instanceof CommonGroupAffixes, 'this was not a CommonGroupAffixes', this);

        let self = this;

        this.currentSelection = null;
        this.currentSelectionExpansionKey = null;
        this.hasDungeonRoute = typeof this.options.dungeonroute !== 'undefined' && this.options.dungeonroute !== null;

        this._automaticSeasonalIndexChange = !this.hasDungeonRoute;
        $(this.options.seasonalIndexSelector).on('change', function () {
            self._automaticSeasonalIndexChange = false;
        });

        if (this.options.hasOwnProperty('teemingSelector')) {
            $(this.options.teemingSelector!).bind('change', function () {
                self._applyAffixRowSelection();
            });
        }

        $(`${this.options.selectSelector}_list_custom .affix_list_row`).unbind('click').bind('click', this._affixRowClicked.bind(this));
        $(`${this.options.dungeonSelector}`).on('change', this._dungeonChanged.bind(this));

        // Perform loading of existing affix groups
        this._dungeonChanged();
    }

    /**
     * Dungeon selection changed, we also need to change the list of affixes that may be selected
     * @private
     */
    _dungeonChanged() {
        let selectedDungeonId = parseInt($(`${this.options.dungeonSelector}`).val() as string);
        let expansionKeyOfDungeonAtRelease = this.options.dungeonExpansions[selectedDungeonId];

        // Don't mess with it if it's not working for whatever reason
        if (typeof expansionKeyOfDungeonAtRelease !== 'undefined' && expansionKeyOfDungeonAtRelease.length > 0) {
            let initialize = false;
            // Hide everything
            let $affixListRows = $(`${this.options.selectSelector}_list_custom .affix_list_row`).hide();

            // Check if the selected dungeon is part of the current or next season, if so, we need to offer a selection
            // of affixes based on season, not on expansion
            let seasonForSelectedDungeon = this._getSeasonForDungeon(selectedDungeonId);
            // By default, assume that the currently selected expansion is the expansion that the dungeon released in
            // This dungeon was from a season - so grab the expansion of the current season instead
            this.currentSelectionExpansionKey = seasonForSelectedDungeon !== null ? seasonForSelectedDungeon.expansion.key : expansionKeyOfDungeonAtRelease;

            // When initially loading the page, assign the default selected affixes
            if (this.currentSelection === null) {
                this.currentSelection = this.options.defaultSelected;
                initialize = true;
            }

            // Don't override the selection of an existing route at the start
            if (!initialize || (!this.hasDungeonRoute && this.options.defaultSelected.length === 0)) {
                this.currentSelection = this._getThisWeeksSelection(seasonForSelectedDungeon, this.currentSelectionExpansionKey);

                if (!initialize && this.currentSelection.length === 0 && seasonForSelectedDungeon !== null) {
                    this.currentSelection = [seasonForSelectedDungeon.affix_groups[0].id];
                }
            }

            if (seasonForSelectedDungeon !== null) {
                // Show the affixes for the season that was selected
                $affixListRows.filter(`.season.season-${seasonForSelectedDungeon.id}`).show();
            }
            else {
                // The next season's rows can be of this same expansion, and the server drops teeming affix groups
                $affixListRows.filter(`.${expansionKeyOfDungeonAtRelease}`)
                    .not(`.affix_row_teeming, .season-${this.options.nextSeason?.id ?? 0}`)
                    .show();
            }

            // Show the correct presets for this expansion (if any)
            $(`.presets`).hide().filter(`.${this.currentSelectionExpansionKey}`).show();

            this._applyAffixRowSelection();
        } else {
            console.warn(`Could not find expansionKey`, expansionKeyOfDungeonAtRelease);
        }
    }

    /**
     * @param season The season of the selected dungeon; one that has yet to start has no affix group this week.
     * @private
     */
    _getThisWeeksSelection(season: Season | null, expansionKey: string): number[] {
        if (season !== null && season.id !== this.options.currentSeason.id) {
            return [];
        }

        let affixGroup = this.options.currentAffixes[expansionKey] ?? null;

        return affixGroup === null ? [] : [affixGroup.id];
    }

    /**
     * Checks if teeming is currently selected or not
     * @private
     */
    _isTeemingSelected(): boolean {
        console.assert(this instanceof CommonGroupAffixes, 'this was not a CommonGroupAffixes', this);
        return $(this.options.teemingSelector!).is(':checked');
    }

    /**
     * Triggered whenever a user click on a row of affixes.
     * @private
     */
    _affixRowClicked(clickEvent: JQuery.TriggeredEvent) {
        console.assert(this instanceof CommonGroupAffixes, 'this was not a CommonGroupAffixes', this);

        let $el = $(clickEvent.currentTarget);
        // Convert to string since currentSelection has strings
        let id = parseInt($el.data('id'));

        // If it exists in the current selection
        let index = this.currentSelection!.indexOf(id);
        if (index >= 0) {
            // remove it from the list
            this.currentSelection!.splice(index, 1);
        }
        // Otherwise add it
        else {
            this.currentSelection!.push(id);
        }

        this._applyAffixRowSelection();
    }

    /**
     * @private
     */
    _hasNextSeason(): boolean {
        return typeof this.options.nextSeason !== 'undefined' && this.options.nextSeason !== null;
    }

    /**
     * @private
     */
    _getSeasonForDungeon(id: number): Season | null {
        let result = null;

        for (let i = 0; i < this.options.currentSeason.dungeons.length; i++) {
            if (this.options.currentSeason.dungeons[i].id === id) {
                result = this.options.currentSeason;
                break;
            }
        }

        if (this._hasNextSeason()) {
            for (let i = 0; i < this.options.nextSeason!.dungeons.length; i++) {
                if (this.options.nextSeason!.dungeons[i].id === id) {
                    result = this.options.nextSeason;
                    break;
                }
            }
        }

        return result;
    }

    /**
     * @private
     */
    _getAffixGroupById(id: number): AffixGroup | null {
        let result = null;

        // Check seasons first
        let seasons = [this.options.currentSeason, this.options.nextSeason];
        for (let i = 0; i < seasons.length; i++) {
            let season = seasons[i];
            if (season !== null && typeof season !== 'undefined') {
                for (let j = 0; j < season.affix_groups.length; j++) {
                    if (season.affix_groups[j].id === id) {
                        result = season.affix_groups[j];
                        break;
                    }
                }
            }
        }

        // Check expansions next
        for (let i = 0; i < this.options.allAffixGroups.length; i++) {
            if (this.options.allAffixGroups[i].id === id) {
                result = this.options.allAffixGroups[i];
                break;
            }
        }

        return result;
    }

    /**
     * Applies the current selection to the list of affixes that are being displayed.
     * @private
     */
    _applyAffixRowSelection() {
        console.assert(this instanceof CommonGroupAffixes, 'this was not a CommonGroupAffixes', this);
        let self = this;

        let $list = $(`${this.options.selectSelector}_list_custom`);
        let selectedSeasonalIndices: number[] = [];

        $.each($list.children(), function (index, child) {
            let $child = $(child);
            let found = false;
            let childId = $child.data('id');

            for (let i = 0; i < self.currentSelection!.length; i++) {
                let currentSelection = self.currentSelection![i];

                if (currentSelection === childId) {
                    let affixGroup = self._getAffixGroupById(childId)!;

                    if (affixGroup.seasonal_index !== null && typeof affixGroup.seasonal_index !== 'undefined') {
                        if (!selectedSeasonalIndices.hasOwnProperty(affixGroup.seasonal_index)) {
                            selectedSeasonalIndices[affixGroup.seasonal_index] = 0;
                        }
                        selectedSeasonalIndices[affixGroup.seasonal_index]++;
                    }

                    $child.addClass('affix_list_row_selected');
                    $child.find('.check').css('visibility', 'visible');
                    found = true;
                    break;
                }
            }

            if (!found) {
                $child.removeClass('affix_list_row_selected');
                // Keep space by using visibility
                $child.find('.check').css('visibility', 'hidden');
            }
        });

        // Will stop if user manually changed it
        if (this._automaticSeasonalIndexChange) {
            let max = 0;
            // Ends up holding a for..in key, which is a string
            let maxIndex: any = -1;
            for (let index in selectedSeasonalIndices) {
                if (selectedSeasonalIndices.hasOwnProperty(index)) {
                    let seasonalIndexCount = selectedSeasonalIndices[index];

                    if (max < seasonalIndexCount) {
                        max = seasonalIndexCount;
                        maxIndex = index;
                    }
                }
            }

            if (maxIndex >= 0) {
                $(this.options.seasonalIndexSelector).val(maxIndex);
                refreshSelectPickers();
            }
        }

        $(this.options.selectSelector).val(this.currentSelection as any);

        // Teeming is no longer a thing - this intervenes with the affix selection for expansions, re-instate if Teeming is ever a thing again
        // if (this._isTeemingSelected()) {
        //     $('.affix_row_no_teeming').hide();
        //     $('.affix_row_teeming').show();
        // } else {
        //     $('.affix_row_no_teeming').show();
        //     $('.affix_row_teeming').hide();
        // }
    }

    overrideSelection(dungeonId: number, newAffixGroups: number[]) {
        console.assert(this instanceof CommonGroupAffixes, 'this was not a CommonGroupAffixes', this)
        console.assert(typeof newAffixGroups === 'object', 'newAffixGroups was not an Object', this);

        $(`${this.options.dungeonSelector}`).val(dungeonId);

        this.currentSelection = newAffixGroups;
        this._applyAffixRowSelection();
    }
}
