import type {AffixGroup} from '../../../../types/mapping.d.ts';
import {InlineCode} from '../../inlinecode.ts';

/** A season with the affix groups the server accepts for a route of it. */
export interface RouteAffixSeason {
    id: number;
    /** The group the server gives a route of this season when none is picked. */
    default_affix_group_id: number | null;
    affix_groups: AffixGroup[];
}

export interface CommonGroupAffixesOptions {
    /** The route being edited; null when a new one is created. */
    dungeonroute: object | null;
    selectSelector: string;
    dungeonSelector: string;
    teemingSelector: string | null;
    seasonalIndexSelector: string;
    /** Empty for a new route: the default affix group of the selected dungeon is selected instead. */
    defaultSelected: number[];
    /** The season whose affix groups a route of the dungeon can have, per dungeon id; a dungeon may have none. */
    dungeonSeasonIds: Record<string, number>;
    /** Per season id. */
    seasons: Record<string, RouteAffixSeason>;
    /** The expansion whose enemy presets are offered, per dungeon id. */
    presetExpansions: Record<string, string | null>;
}

export class CommonGroupAffixes extends InlineCode {

    declare options: CommonGroupAffixesOptions;
    /** Ids of the selected affix groups; null until the first dungeon is known. */
    declare currentSelection: number[] | null;
    declare hasDungeonRoute: boolean;
    declare _automaticSeasonalIndexChange: boolean;

    activate() {
        super.activate();

        console.assert(this instanceof CommonGroupAffixes, 'this was not a CommonGroupAffixes', this);

        let self = this;

        this.currentSelection = null;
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
        let season = this._getSeasonForDungeon(selectedDungeonId);
        let initialize = false;

        // When initially loading the page, assign the default selected affixes
        if (this.currentSelection === null) {
            this.currentSelection = this.options.defaultSelected;
            initialize = true;
        }

        // Don't override the selection of an existing route at the start
        if (!initialize || (!this.hasDungeonRoute && this.options.defaultSelected.length === 0)) {
            let defaultAffixGroupId = season?.default_affix_group_id ?? null;

            this.currentSelection = defaultAffixGroupId === null ? [] : [defaultAffixGroupId];
        }

        $(`${this.options.selectSelector}_list_custom .affix_list_row`).hide().filter(`.season-${season?.id ?? 0}`).show();

        // Show the correct presets for this expansion (if any)
        $(`.presets`).hide().filter(`.${this.options.presetExpansions[selectedDungeonId]}`).show();

        this._applyAffixRowSelection();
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
    _getSeasonForDungeon(id: number): RouteAffixSeason | null {
        return this.options.seasons[this.options.dungeonSeasonIds[id]] ?? null;
    }

    /**
     * @private
     */
    _getAffixGroupById(id: number): AffixGroup | null {
        for (let season of Object.values(this.options.seasons)) {
            let affixGroup = season.affix_groups.find((affixGroup) => affixGroup.id === id);
            if (affixGroup !== undefined) {
                return affixGroup;
            }
        }

        return null;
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
