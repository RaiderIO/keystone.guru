export interface GroupSetupData {
    faction: {key: string, name: string};
    /** By party slot. A slot without the property is left out, which makes the list an object. */
    specializations: Record<string, {key: string, name: string}>;
    classes: Record<string, {key: string, name: string}>;
    races: Record<string, {name: string}>;
}

/**
 * Renders the faction and the party of a route. The party stays empty when the author chose no specializations.
 */
export function handlebarsGroupSetupParse(setup: GroupSetupData): string {
    let toCssKey = (key: string | undefined) => (key ?? '').replace(/_/g, '').toLowerCase();
    let translate = (name: string | undefined) => name === undefined ? '' : lang.get(name);

    return Handlebars.templates['group_setup_template']({
        css_class: `faction_icon_${setup.faction.key}`,
        faction_title: lang.get(setup.faction.name),
        classes: Object.entries(setup.specializations).map(([slot, specialization]) => {
            let characterClass: GroupSetupData['classes'][string] | undefined = setup.classes[slot];

            return {
                css_class: `spec_icon_${toCssKey(characterClass?.key)}-${toCssKey(specialization.key)}`,
                title: `${translate(setup.races[slot]?.name)} ${translate(specialization.name)} ${translate(characterClass?.name)}`.trim()
            };
        })
    });
}
