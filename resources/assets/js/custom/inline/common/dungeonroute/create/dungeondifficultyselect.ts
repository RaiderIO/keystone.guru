import {InlineCode} from '../../../inlinecode.ts';

export interface CommonDungeonrouteCreateDungeondifficultySelectOptions {
    dungeonSelectSelector: string;
    dungeonDifficultySelectSelector: string;
    dungeonDifficultySelectContainerSelector: string;
    speedrunDungeonIds: number[];
    difficultyByDungeon: Record<string, Record<string, boolean>>;
    /** What the edited route has, 0 for none; null when creating one. */
    selectedDungeonDifficulty: number | null;
}

export class CommonDungeonRouteCreateDungeonDifficultySelect extends InlineCode {

    declare options: CommonDungeonrouteCreateDungeondifficultySelectOptions;

    activate() {
        super.activate();

        let self = this;
        let $dungeonSelect = $(this.options.dungeonSelectSelector);

        let dungeonSelectionChanged = function () {
            let $dungeonDifficultySelect = $(self.options.dungeonDifficultySelectSelector);
            let $dungeonDifficultySelectContainer = $(self.options.dungeonDifficultySelectContainerSelector);

            let selectedDungeonId = parseInt($dungeonSelect.val() as string);
            if (self.options.speedrunDungeonIds.includes(selectedDungeonId)) {
                let enabledDifficultyForDungeon = self.options.difficultyByDungeon[selectedDungeonId];
                $dungeonDifficultySelect.find('option').remove();

                let selectedDifficulty = self.options.selectedDungeonDifficulty;
                if (selectedDifficulty !== null && !enabledDifficultyForDungeon[selectedDifficulty]) {
                    // An existing route without a difficulty; the first option would pass for a choice
                    $dungeonDifficultySelect.append(jQuery('<option>', {value: '', text: ''}));
                }

                for (let difficultyId in enabledDifficultyForDungeon) {
                    if (enabledDifficultyForDungeon[difficultyId]) {
                        $dungeonDifficultySelect.append(jQuery('<option>', {
                            value: difficultyId,
                            text: lang.get(`dungeons.difficulty.${difficultyId}`),
                            selected: parseInt(difficultyId) === selectedDifficulty
                        }));
                    }
                }

                refreshSelectPickers();
                $dungeonDifficultySelectContainer.show();
            } else {
                // Only touch the select when it actually still holds options from a previously-selected
                // speedrun dungeon: refreshSelectPickers() is a page-wide sync, so calling it unconditionally
                // here (even when there is nothing to clear) would prematurely initialize Tom Select on other
                // not-yet-activated .selectpicker elements on the page.
                if ($dungeonDifficultySelect.find('option').length > 0) {
                    $dungeonDifficultySelect.find('option').remove();
                    refreshSelectPickers();
                }
                $dungeonDifficultySelectContainer.hide();
            }
        };

        $dungeonSelect.bind('change', dungeonSelectionChanged);
        dungeonSelectionChanged();
    }
}
