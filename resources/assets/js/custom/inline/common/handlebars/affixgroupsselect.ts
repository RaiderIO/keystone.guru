import {InlineCode} from '../../inlinecode.ts';
import {refreshAffixSelect, toOptionAffixes} from './affixselect.ts';
import type {AffixSelectAffix} from './affixselect.ts';

export interface CommonHandlebarsAffixGroupsSelectOptions {
    selectSelector: string;
    affixGroups: {id: number, affixes: AffixSelectAffix[]}[];
}

/**
 * Shows the icons of its affixes in every option of an affix group select.
 */
export class CommonHandlebarsAffixGroupsSelect extends InlineCode {
    declare options: CommonHandlebarsAffixGroupsSelectOptions;

    activate() {
        super.activate();

        let $select = $(this.options.selectSelector);

        for (let affixGroup of this.options.affixGroups) {
            $select.find(`option[value=${affixGroup.id}]`).attr(
                'data-content',
                Handlebars.templates['affixgroup_select_option_template']({affixes: toOptionAffixes(affixGroup.affixes)})
            );
        }

        refreshAffixSelect($select);
    }
}
