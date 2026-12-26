/** One of the user's own characters, as composition.blade.php passes it. */
export interface PartyCharacter {
    id: number;
    name: string;
    level: number;
    realm: string;
    /** Translation key of the region's name. */
    region: string;
    character_class_id: number;
    character_race_id: number;
}

export interface CharacterPickerOptions {
    factionSelector: string;
    characters: PartyCharacter[];
    classDetails: Array<{id: number, key: string, name: string}>;
    races: Array<{id: number, faction_id: number, name: string}>;
    unspecifiedFactionId: number;
    /** Whether the form can hold this class and race together. */
    isClassPartOfRace: (raceId: number, classId: number) => boolean;
}

/** The value of the option that picks no character. */
const NO_CHARACTER = '0';

/**
 * Lets the user pick one of their own characters for each party member of the composition form. A pick is only a
 * shortcut: it is not submitted, and sync() clears it when the party member's class or race stops matching.
 */
export class CharacterPicker {
    private readonly charactersById: Map<string, PartyCharacter>;
    private readonly factionIdsByRaceId: Map<number, number>;

    /**
     * @param root The element around one composition form.
     * @param options
     * @param onPick Told which party member the user picked a character for, or null when they picked none.
     */
    constructor(
        private readonly root: HTMLElement,
        private readonly options: CharacterPickerOptions,
        onPick: (slotId: string, character: PartyCharacter | null) => void,
    ) {
        this.charactersById = new Map(options.characters.map((character) => [String(character.id), character]));
        this.factionIdsByRaceId = new Map(options.races.map((race) => [race.id, race.faction_id]));

        for (const select of this.getSelects()) {
            this.fill(select);
            select.addEventListener('change', () => onPick(select.dataset.id!, this.getPicked(select)));
        }

        this.sync();
    }

    /** Brings the pickers in line with the rest of the form. Refreshing the select pickers is up to the caller. */
    sync(): void {
        const selects = this.getSelects();

        for (const select of selects) {
            const character = this.getPicked(select);
            // Clearing a select picker with the keyboard leaves it without a value
            if (character === null || !this.isInSlot(character, select.dataset.id!)) {
                select.value = NO_CHARACTER;
            }

            this.showSpecializationHint(select);
        }

        const factionId = Number(this.getSelect(this.options.factionSelector).value);
        const pickedIds = selects.map((select) => select.value);

        for (const select of selects) {
            for (const option of select.options) {
                const character = this.charactersById.get(option.value);
                option.hidden = character !== undefined && option.value !== select.value
                    && (pickedIds.includes(option.value) || !this.isInFaction(character, factionId));
            }
        }
    }

    private fill(select: HTMLSelectElement): void {
        select.replaceChildren(new Option(lang.get('js.composition_character_select'), NO_CHARACTER));

        for (const character of this.options.characters) {
            const characterClass = this.options.classDetails.find((classDetail) => classDetail.id === character.character_class_id)!;
            const details = lang.get('js.composition_character_details', {
                class: lang.get(characterClass.name),
                level: character.level,
                realm: character.realm,
                region: lang.get(character.region),
            });
            const isSelectable = this.options.isClassPartOfRace(character.character_race_id, character.character_class_id);

            // The text is what the search of the select picker looks through
            const option = new Option(`${character.name} ${details}`, String(character.id));
            option.disabled = !isSelectable;
            option.dataset.content = Handlebars.templates.composition_character_option_template!({
                name: character.name,
                details: details,
                blocked_text: isSelectable ? null : this.getBlockedText(character, characterClass.name),
                css_class: `class_icon_${characterClass.key.replace(/_/g, '').toLowerCase()}`,
            });
            select.append(option);
        }
    }

    private getBlockedText(character: PartyCharacter, className: string): string {
        const race = this.options.races.find((race) => race.id === character.character_race_id)!;

        return lang.get('js.composition_character_blocked', {race: lang.get(race.name), class: lang.get(className)});
    }

    private showSpecializationHint(select: HTMLSelectElement): void {
        const character = this.getPicked(select);
        const hasSpecialization = Number(this.getSelect(`select.specializationselect[data-id="${select.dataset.id}"]`).value) > 0;

        const hint = this.root.querySelector(`.characterselect_hint[data-id="${select.dataset.id}"]`)!;
        const text = character === null || hasSpecialization ? '' : lang.get('js.composition_character_specialization', {name: character.name});
        // Setting the same text again would make a screen reader repeat it
        if (hint.textContent !== text) {
            hint.textContent = text;
        }
    }

    private isInSlot(character: PartyCharacter, slotId: string): boolean {
        return Number(this.getSelect(`select.classselect[data-id="${slotId}"]`).value) === character.character_class_id
            && Number(this.getSelect(`select.raceselect[data-id="${slotId}"]`).value) === character.character_race_id;
    }

    private isInFaction(character: PartyCharacter, factionId: number): boolean {
        return factionId === this.options.unspecifiedFactionId
            || factionId === this.factionIdsByRaceId.get(character.character_race_id);
    }

    private getPicked(select: HTMLSelectElement): PartyCharacter | null {
        return this.charactersById.get(select.value) ?? null;
    }

    private getSelects(): HTMLSelectElement[] {
        return Array.from(this.root.querySelectorAll<HTMLSelectElement>('select.characterselect'));
    }

    private getSelect(selector: string): HTMLSelectElement {
        return this.root.querySelector<HTMLSelectElement>(selector)!;
    }
}
