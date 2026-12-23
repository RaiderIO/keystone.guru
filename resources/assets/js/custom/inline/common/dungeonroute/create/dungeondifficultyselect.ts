import {InlineCode} from '../../../inlinecode.ts';

/**
 * @typedef {Object} CommonDungeonrouteCreateDungeondifficultySelectOptions
 * @property {string} dungeonSelectSelector
 * @property {string} dungeonDifficultySelectSelector
 * @property {string} dungeonDifficultySelectContainerSelector
 * @property {Array<Number>} speedrunDungeonIds
 * @property {Object} difficultyByDungeon
 */

/**
 * @property {CommonDungeonrouteCreateDungeondifficultySelectOptions} options
 */
export class CommonDungeonRouteCreateDungeonDifficultySelect extends InlineCode {

    activate() {
        super.activate();

        let self = this;
        let $dungeonSelect = $(this.options.dungeonSelectSelector);

        let dungeonSelectionChanged = function () {
            let $dungeonDifficultySelect = $(self.options.dungeonDifficultySelectSelector);
            let $dungeonDifficultySelectContainer = $(self.options.dungeonDifficultySelectContainerSelector);

            let selectedDungeonId = parseInt($dungeonSelect.val());
            if (self.options.speedrunDungeonIds.includes(selectedDungeonId)) {
                let enabledDifficultyForDungeon = self.options.difficultyByDungeon[selectedDungeonId];
                $dungeonDifficultySelect.find('option').remove();

                for (let difficultyId in enabledDifficultyForDungeon) {
                    if (enabledDifficultyForDungeon[difficultyId]) {
                        $dungeonDifficultySelect.append(jQuery('<option>', {
                            value: difficultyId,
                            text: lang.get(`dungeons.difficulty.${difficultyId}`)
                        }));
                    }
                }

                refreshSelectPickers();
                $dungeonDifficultySelectContainer.show();
            } else {
                // Only touch the select when it actually still holds options from a previously-selected
                // speedrun dungeon: refreshSelectPickers() is a page-wide sync, so calling it unconditionally
                // here (even when there is nothing to clear) would prematurely initialize Tom Select on other
                // not-yet-activated .selectpicker elements on the page (see GitHub issue #3535).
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
