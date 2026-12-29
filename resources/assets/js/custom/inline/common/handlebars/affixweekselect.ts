import {getHandlebarsDefaultVariables} from '../../../util.ts';
import {InlineCode} from '../../inlinecode.ts';
import {refreshAffixSelect, toOptionAffixes} from './affixselect.ts';
import type {AffixSelectAffix} from './affixselect.ts';

export interface CommonHandlebarsAffixWeekSelectOptions {
    selectSelector: string;
    weeklyAffixGroups: {week: number, date: string, affixGroup: {affixes: AffixSelectAffix[]}}[];
}

/**
 * Shows the date and the icons of the affixes of that week in every option of a week select.
 */
export class CommonHandlebarsAffixWeekSelect extends InlineCode {
    declare options: CommonHandlebarsAffixWeekSelectOptions;

    activate() {
        super.activate();

        let $select = $(this.options.selectSelector);
        let dateFormat = new Intl.DateTimeFormat('default', {
            day: '2-digit',
            month: '2-digit',
            year: '2-digit'
        });

        for (let {week, date, affixGroup} of this.options.weeklyAffixGroups) {
            let formattedDate = dateFormat.format(new Date(date));

            $select.find(`option[value=${week}]`)
                .attr('data-content', Handlebars.templates['weekly_affix_group_select_option_template']({
                    ...getHandlebarsDefaultVariables(),
                    week: week,
                    date: formattedDate,
                    affixes: toOptionAffixes(affixGroup.affixes),
                }))
                .attr('data-date', formattedDate);
        }

        refreshAffixSelect($select);
    }
}
