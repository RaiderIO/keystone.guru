import fs from 'node:fs';
import path from 'node:path';
import Handlebars from 'handlebars';
import jQuery from 'jquery';
import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';
import {CommonGroupComposition} from './composition.ts';
import type {PartyCharacter} from './characterpicker.ts';

const UNSPECIFIED = 1;
const HORDE = 2;
const ALLIANCE = 3;
const WARRIOR = 11;
const MAGE = 12;
const FURY = 21;
const ARMS = 22;
const FROST = 23;
const ORC = 31;
const HUMAN = 32;

const ORC_WARRIOR: PartyCharacter = {id: 101, name: 'Grommash', level: 90, realm: 'Tarren Mill', region: 'gameserverregions.eu', character_class_id: WARRIOR, character_race_id: ORC};
const HUMAN_MAGE: PartyCharacter = {id: 102, name: 'Khadgar', level: 90, realm: 'Silvermoon', region: 'gameserverregions.eu', character_class_id: MAGE, character_race_id: HUMAN};
const HUMAN_WARRIOR: PartyCharacter = {id: 103, name: 'Anduin', level: 84, realm: 'Silvermoon', region: 'gameserverregions.eu', character_class_id: WARRIOR, character_race_id: HUMAN};
/** The table of races and classes of the form does not have this pair. */
const ORC_MAGE: PartyCharacter = {id: 104, name: 'Garona', level: 90, realm: 'Tarren Mill', region: 'gameserverregions.eu', character_class_id: MAGE, character_race_id: ORC};

const slotHtml = (slot: number): string => `
    <select class="characterselect" data-id="${slot}"></select>
    <select class="classselect" data-id="${slot}"></select>
    <select class="specializationselect" data-id="${slot}"></select>
    <select class="raceselect" data-id="${slot}"></select>
    <div class="characterselect_hint" data-id="${slot}"></div>`;

const formHtml = (id: string): string => `<div id="${id}"><select id="${id}_faction_id"></select>${slotHtml(1)}${slotHtml(2)}</div>`;

/** The form around `rootId`, with the choices a user makes on it. */
function activateForm(characters: PartyCharacter[], rootId = 'composition') {
    new CommonGroupComposition(rootId, 'common/group/composition', {
        rootSelector: `#${rootId}`,
        factionSelector: `#${rootId}_faction_id`,
        undoSelector: `#${rootId}_reload_button`,
        unspecifiedFactionId: UNSPECIFIED,
        factions: [
            {id: UNSPECIFIED, key: 'unspecified', name: 'Unspecified'},
            {id: HORDE, key: 'horde', name: 'Horde'},
            {id: ALLIANCE, key: 'alliance', name: 'Alliance'},
        ],
        classDetails: [
            {id: WARRIOR, key: 'warrior', name: 'Warrior', specializations: [{id: FURY}, {id: ARMS}]},
            {id: MAGE, key: 'mage', name: 'Mage', specializations: [{id: FROST}]},
        ],
        specializations: [
            {id: FURY, key: 'fury', name: 'Fury', character_class_id: WARRIOR},
            {id: ARMS, key: 'arms', name: 'Arms', character_class_id: WARRIOR},
            {id: FROST, key: 'frost', name: 'Frost', character_class_id: MAGE},
        ],
        // Orcs cannot be a mage here, so the filters between class and race have something to hide
        races: [
            {id: ORC, key: 'orc', name: 'Orc', faction_id: HORDE, classes: [{id: WARRIOR}]},
            {id: HUMAN, key: 'human', name: 'Human', faction_id: ALLIANCE, classes: [{id: WARRIOR}, {id: MAGE}]},
        ],
        characters,
        defaults: null,
        collapseSelector: null,
    }).activate();

    const root = document.getElementById(rootId)!;
    const select = (selector: string): HTMLSelectElement => root.querySelector<HTMLSelectElement>(selector)!;
    const slotSelect = (kind: string, slot: number): HTMLSelectElement => select(`select.${kind}select[data-id="${slot}"]`);
    const choose = (element: HTMLSelectElement, value: number): void => {
        element.value = String(value);
        element.dispatchEvent(new Event('change', {bubbles: true}));
    };
    const characterOption = (character: PartyCharacter): HTMLOptionElement => slotSelect('character', 1)
        .querySelector<HTMLOptionElement>(`option[value="${character.id}"]`)!;
    const offered = (kind: string, slot: number): number[] => Array.from(slotSelect(kind, slot).options)
        .filter((option) => !option.hidden && option.style.display !== 'none' && option.value !== '0')
        .map((option) => Number(option.value));

    return {
        pick: (slot: number, character: PartyCharacter) => choose(slotSelect('character', slot), character.id),
        /** Leaves the select without a value, as Tom Select does on Backspace. */
        clearPicker: (slot: number) => {
            slotSelect('character', slot).selectedIndex = -1;
            slotSelect('character', slot).dispatchEvent(new Event('change', {bubbles: true}));
        },
        pickerValue: (slot: number) => slotSelect('character', slot).value,
        choose: (kind: string, slot: number, value: number) => choose(slotSelect(kind, slot), value),
        chooseFaction: (value: number) => choose(select(`#${rootId}_faction_id`), value),
        slot: (slot: number) => ({
            character: Number(slotSelect('character', slot).value),
            class: Number(slotSelect('class', slot).value),
            specialization: Number(slotSelect('specialization', slot).value),
            race: Number(slotSelect('race', slot).value),
        }),
        faction: () => Number(select(`#${rootId}_faction_id`).value),
        offeredCharacters: (slot: number) => offered('character', slot),
        offeredSpecializations: (slot: number) => offered('specialization', slot),
        hint: (slot: number) => root.querySelector(`.characterselect_hint[data-id="${slot}"]`)!.textContent,
        isSelectable: (character: PartyCharacter) => !characterOption(character).disabled,
        optionContent: (character: PartyCharacter) => characterOption(character).dataset.content!,
    };
}

describe('CharacterPicker', () => {
    let refreshSelectPickers: ReturnType<typeof vi.fn>;

    beforeEach(() => {
        const template = fs.readFileSync(path.resolve('resources/assets/js/handlebars/composition_character_option_template.handlebars'), 'utf8');
        refreshSelectPickers = vi.fn();
        Object.assign(globalThis, {
            $: jQuery,
            jQuery,
            refreshSelectPickers,
            lang: {get: (key: string, replacements?: object) => replacements === undefined ? key : `${key} ${Object.values(replacements).join(' ')}`},
            Handlebars: {
                templates: {
                    composition_icon_option_template: () => '',
                    composition_character_option_template: Handlebars.compile(template),
                },
            },
        });
        document.body.innerHTML = formHtml('composition');
    });

    afterEach(() => {
        document.body.innerHTML = '';
    });

    it('pick_givenACharacter_setsClassRaceAndFactionAndLeavesTheSpecializationUnset', () => {
        // Arrange
        const form = activateForm([ORC_WARRIOR, HUMAN_MAGE]);

        // Act
        form.pick(2, HUMAN_MAGE);

        // Assert
        expect(form.slot(2)).toEqual({character: HUMAN_MAGE.id, class: MAGE, specialization: 0, race: HUMAN});
        expect(form.slot(1)).toEqual({character: 0, class: 0, specialization: 0, race: 0});
        expect(form.faction()).toBe(ALLIANCE);
        expect(refreshSelectPickers).toHaveBeenCalledOnce();
    });

    it('pick_givenASpecializationOfThePreviousClass_clearsItAndOffersThoseOfTheNewClass', () => {
        // Arrange
        const form = activateForm([HUMAN_MAGE]);
        form.choose('specialization', 1, FURY);

        // Act
        form.pick(1, HUMAN_MAGE);

        // Assert
        expect(form.slot(1)).toEqual({character: HUMAN_MAGE.id, class: MAGE, specialization: 0, race: HUMAN});
        expect(form.offeredSpecializations(1)).toEqual([FROST]);
    });

    it('pick_givenASpecializationOfTheSameClass_clearsIt', () => {
        // Arrange
        const form = activateForm([ORC_WARRIOR]);
        form.choose('specialization', 1, FURY);

        // Act
        form.pick(1, ORC_WARRIOR);

        // Assert
        expect(form.slot(1).specialization).toBe(0);
        expect(form.offeredSpecializations(1)).toEqual([FURY, ARMS]);
    });

    it('pick_givenACharacter_asksForTheSpecializationUntilOneIsChosen', () => {
        // Arrange
        const form = activateForm([ORC_WARRIOR]);

        // Act
        form.pick(1, ORC_WARRIOR);
        const hintAfterPick = form.hint(1);
        form.choose('specialization', 1, FURY);

        // Assert
        expect(hintAfterPick).toBe('js.composition_character_specialization Grommash');
        expect(form.hint(1)).toBe('');
        expect(form.slot(1)).toEqual({character: ORC_WARRIOR.id, class: WARRIOR, specialization: FURY, race: ORC});
    });

    it('pick_givenAClassAndRaceTheFormCannotHold_leavesTheSlotAndFactionAsTheyWere', () => {
        // Arrange
        const form = activateForm([HUMAN_WARRIOR, ORC_MAGE]);
        form.pick(1, HUMAN_WARRIOR);
        form.choose('specialization', 1, FURY);

        // Act
        form.pick(1, ORC_MAGE);

        // Assert
        expect(form.slot(1)).toEqual({character: 0, class: WARRIOR, specialization: FURY, race: HUMAN});
        expect(form.faction()).toBe(ALLIANCE);
    });

    it('fill_givenAClassAndRaceTheFormCannotHold_showsTheCharacterAsNotSelectableWithTheReason', () => {
        // Arrange + Act
        const form = activateForm([ORC_WARRIOR, ORC_MAGE]);

        // Assert
        expect(form.offeredCharacters(1)).toEqual([ORC_WARRIOR.id, ORC_MAGE.id]);
        expect(form.isSelectable(ORC_MAGE)).toBe(false);
        expect(form.optionContent(ORC_MAGE)).toContain('js.composition_character_blocked Orc Mage');
        expect(form.isSelectable(ORC_WARRIOR)).toBe(true);
        expect(form.optionContent(ORC_WARRIOR)).not.toContain('js.composition_character_blocked');
    });

    it('pick_givenACharacterInAnotherSlot_isNotOfferedThereUntilTheSlotTakesSomeoneElse', () => {
        // Arrange
        const form = activateForm([HUMAN_MAGE, HUMAN_WARRIOR]);

        // Act
        form.pick(1, HUMAN_MAGE);
        const offeredAfterFirstPick = form.offeredCharacters(2);
        form.pick(1, HUMAN_WARRIOR);

        // Assert
        expect(offeredAfterFirstPick).toEqual([HUMAN_WARRIOR.id]);
        expect(form.offeredCharacters(2)).toEqual([HUMAN_MAGE.id]);
        expect(form.offeredCharacters(1)).toEqual([HUMAN_MAGE.id, HUMAN_WARRIOR.id]);
    });

    it('sync_givenAnotherClassChosenByHand_letsTheCharacterGoAndKeepsTheChoice', () => {
        // Arrange
        const form = activateForm([HUMAN_MAGE, HUMAN_WARRIOR]);
        form.pick(1, HUMAN_MAGE);

        // Act
        form.choose('class', 1, WARRIOR);

        // Assert
        expect(form.slot(1)).toEqual({character: 0, class: WARRIOR, specialization: 0, race: HUMAN});
        expect(form.hint(1)).toBe('');
        expect(form.offeredCharacters(2)).toEqual([HUMAN_MAGE.id, HUMAN_WARRIOR.id]);
    });

    it('sync_givenAPickerClearedWithTheKeyboard_fallsBackToNoCharacterAndKeepsTheRest', () => {
        // Arrange
        const form = activateForm([ORC_WARRIOR]);
        form.pick(1, ORC_WARRIOR);

        // Act
        form.clearPicker(1);

        // Assert
        expect(form.pickerValue(1)).toBe('0');
        expect(form.slot(1)).toEqual({character: 0, class: WARRIOR, specialization: 0, race: ORC});
    });

    it('sync_givenAChosenFaction_offersOnlyItsCharacters', () => {
        // Arrange
        const form = activateForm([ORC_WARRIOR, HUMAN_MAGE, HUMAN_WARRIOR]);

        // Act
        form.chooseFaction(HORDE);
        const offeredToTheHorde = form.offeredCharacters(1);
        form.chooseFaction(UNSPECIFIED);

        // Assert
        expect(offeredToTheHorde).toEqual([ORC_WARRIOR.id]);
        expect(form.offeredCharacters(1)).toEqual([ORC_WARRIOR.id, HUMAN_MAGE.id, HUMAN_WARRIOR.id]);
    });

    it('sync_givenTheOtherFactionAfterAPick_letsTheCharacterGoWithItsRaceAndKeepsTheClass', () => {
        // Arrange
        const form = activateForm([ORC_WARRIOR, HUMAN_WARRIOR]);
        form.pick(1, ORC_WARRIOR);

        // Act
        form.chooseFaction(ALLIANCE);

        // Assert
        expect(form.slot(1)).toEqual({character: 0, class: WARRIOR, specialization: 0, race: 0});
        expect(form.offeredCharacters(1)).toEqual([HUMAN_WARRIOR.id]);
    });

    it('fill_givenANameWithHtml_showsItAsText', () => {
        // Arrange
        const character = {...ORC_WARRIOR, name: '<img src=x onerror=alert(1)>', realm: '<b>Realm</b>'};

        // Act
        const content = document.createElement('div');
        content.innerHTML = activateForm([character]).optionContent(character);

        // Assert
        expect(content.querySelector('img, b')).toBeNull();
        expect(content.textContent).toContain(character.name);
        expect(content.textContent).toContain(character.realm);
    });

    it('pick_givenTwoFormsOnThePage_changesOnlyItsOwn', () => {
        // Arrange
        document.body.innerHTML = formHtml('settings') + formHtml('create');
        const settings = activateForm([ORC_WARRIOR, HUMAN_MAGE], 'settings');
        settings.pick(1, ORC_WARRIOR);
        const create = activateForm([ORC_WARRIOR, HUMAN_MAGE], 'create');

        // Act
        create.pick(1, HUMAN_MAGE);

        // Assert
        expect(create.slot(1)).toEqual({character: HUMAN_MAGE.id, class: MAGE, specialization: 0, race: HUMAN});
        expect(create.faction()).toBe(ALLIANCE);
        expect(settings.slot(1)).toEqual({character: ORC_WARRIOR.id, class: WARRIOR, specialization: 0, race: ORC});
        expect(settings.faction()).toBe(HORDE);
    });
});
