export interface AffixSelectAffix {
    image_name: string;
    name: string;
}

/** What the option templates show of an affix. */
export function toOptionAffixes(affixes: AffixSelectAffix[]): {class: string, name: string}[] {
    return affixes.map(affix => ({class: affix.image_name, name: affix.name}));
}

/**
 * Shows the content that was put on the options of the select. A select cannot be read-only, so the options of one that
 * says it is are disabled instead.
 */
export function refreshAffixSelect($select: JQuery) {
    if (typeof $select.attr('readonly') !== 'undefined') {
        $select.find('option').attr('disabled', 'disabled');
    }

    refreshSelectPickers();
}
