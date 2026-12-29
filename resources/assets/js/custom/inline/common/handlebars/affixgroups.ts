import {getHandlebarsDefaultVariables} from '../../../util.ts';

export interface AffixGroupData {
    seasonal_index?: number | null;
    affixes: {name: string, image_name: string}[];
}

/**
 * Renders the affix groups of a route: one as its icons, more as a count with the icons in its tooltip.
 *
 * @param summarizeMultipleAffixes False leaves the icons of more than one affix group in place, without a tooltip.
 */
export function handlebarsAffixGroupsParse(affixGroups: AffixGroupData[], summarizeMultipleAffixes = true): string {
    let template = Handlebars.templates[affixGroups.length === 1 ? 'affixgroups_single' : 'affixgroups_complex'];

    let result = template({
        ...getHandlebarsDefaultVariables(),
        count: affixGroups.length,
        affixgroups: affixGroups.map(affixGroup => ({
            affixes: affixGroup.affixes.map(affix => ({
                title: lang.get(affix.name),
                name: lang.get(affix.name),
                class: affix.image_name
            })),
            // Make it 1-indexed
            seasonal_index: typeof affixGroup.seasonal_index === 'number' ? affixGroup.seasonal_index + 1 : null
        }))
    });
    // .html() takes the inner html, which would lose the template's outer element
    let $result = $('<div>').append($(result));

    if (affixGroups.length > 1) {
        let $targetTooltip = $result.find('.target_tooltip');
        if (summarizeMultipleAffixes) {
            let $rowContainer = $result.find('.affix_list_row_container');

            // The container is only there to be moved to the tooltip
            $targetTooltip.attr('title', $rowContainer.html());
            $rowContainer.remove();

            bootstrap.Tooltip.getOrCreateInstance($targetTooltip[0]);
        } else {
            $targetTooltip.remove();
        }
    }

    return $result.html();
}
