// ---------------------------------------------------------------------------
// CommonGroupComposition uses `$`/`jQuery`, `Handlebars` (stubbed - only used for `data-content`, never asserted on),
// `lang.get` (stubbed by test/setup.js to return the translation key) and `refreshSelectPickers`
// (stubbed here with a spy) at runtime.
//
// Note: the change handlers only run their "changed by the user" branch when `changeEvent.
// originalEvent` is truthy, which jQuery's own `.trigger('change')` does NOT set - only a change
// event that reaches jQuery via a real/native dispatch does (this is how TomSelect's real sync
// reaches these handlers in production). So `dispatchNativeChange()` below uses the native DOM
// `dispatchEvent` API rather than jQuery's `.trigger()`.
//
// DOM is a single-party-member subset of common/group/composition.blade.php's markup (the full
// PARTY_SIZE=5 form from the shared fixture is overkill for these scenarios); options extend
// buildInlineOptions()'s composition shape with one extra race (a different faction) so the
// cross-filter scenario has something to filter.
// ---------------------------------------------------------------------------
import {InlineCode} from '../../inlinecode.ts';
import {CommonGroupComposition} from './composition.ts';

globalThis.$ = globalThis.jQuery = require('jquery');

globalThis.Handlebars = {templates: {composition_icon_option_template: () => ''}};
globalThis.refreshSelectPickers = vi.fn();

const {
    buildInlineOptions,
    FACTION_UNSPECIFIED_ID,
    FACTION_HORDE_ID,
    FACTION_ALLIANCE_ID,
    CLASS_WARRIOR_ID,
    SPEC_FURY_ID,
    RACE_ORC_ID,
} = require('#test/fixtures/createRouteForm');

const RACE_HUMAN_ID = 32;
const CLASS_MAGE_ID = 12;
const SPEC_FROST_ID = 22;

/**
 * @param {string} selector
 * @param {number} value
 * @returns {HTMLOptionElement}
 */
function findOption(selector, value) {
    return Array.from(document.querySelector(selector).options).find((option) => option.value === String(value));
}

/**
 * @param {Element} element
 */
function dispatchNativeChange(element) {
    element.dispatchEvent(new Event('change', {bubbles: true}));
}

/**
 * @param {boolean} withMage - add a Mage class (with a Frost spec) that only Human can play, so the
 *        race/class/specialization cross-filters have something to filter.
 * @param {Object} extraOptions
 * @returns {CommonGroupComposition}
 */
function buildAndActivate(withMage = false, extraOptions = {}) {
    document.body.innerHTML = `
        <div id="collapse"></div>
        <div id="composition">
        <select name="faction_id" id="faction_id" class="form-control selectpicker"></select>
        <select name="class[]" class="form-control selectpicker classselect" data-id="1"></select>
        <select data-live-search="true" name="specialization[]" class="form-control selectpicker specializationselect" data-id="1"></select>
        <select name="race[]" id="race_1" class="form-control selectpicker raceselect" data-id="1"></select>
        <button id="reload_button"></button>
        </div>`;

    const options = {...buildInlineOptions().composition, ...extraOptions};
    // Add a second race belonging to a different faction than RACE_ORC_ID (Horde), so the
    // faction cross-filter scenario has an incompatible option to hide.
    options.races = [...options.races, {id: RACE_HUMAN_ID, key: 'human', name: 'races.human.name', faction_id: FACTION_ALLIANCE_ID, classes: []}];

    if (withMage) {
        options.classDetails = [...options.classDetails, {id: CLASS_MAGE_ID, key: 'mage', name: 'classes.mage.name', specializations: [{id: SPEC_FROST_ID}]}];
        options.specializations = [...options.specializations, {id: SPEC_FROST_ID, key: 'frost', name: 'specializations.frost.name', character_class_id: CLASS_MAGE_ID}];
        options.races = options.races.map((race) => race.id === RACE_HUMAN_ID ? {...race, classes: [{id: CLASS_WARRIOR_ID}, {id: CLASS_MAGE_ID}]} : race);
    }

    const code = new CommonGroupComposition('composition', 'common/group/composition', options);
    code.activate();

    return code;
}

describe('CommonGroupComposition.activate', () => {
    afterEach(() => {
        document.body.innerHTML = '';
        vi.clearAllMocks();
    });

    it('activate_givenNoSelectionMade_fillsClassSpecializationAndRaceSelectsWithAZeroValueDefaultOption', () => {
        // Arrange + Act
        buildAndActivate();

        // Assert: class[]/specialization[]/race[] each get a synthetic "unset" option valued "0"
        // (Laravel then accepts values that haven't been set) ahead of the real data-driven options.
        const classFirstOption = document.querySelector('.classselect[data-id="1"]').options[0];
        const specializationFirstOption = document.querySelector('.specializationselect[data-id="1"]').options[0];
        const raceFirstOption = document.querySelector('.raceselect[data-id="1"]').options[0];

        expect(classFirstOption.value).toBe('0');
        expect(classFirstOption.text).toBe('js.class_select');
        expect(specializationFirstOption.value).toBe('0');
        expect(specializationFirstOption.text).toBe('js.specialization_select');
        expect(raceFirstOption.value).toBe('0');
        expect(raceFirstOption.text).toBe('js.race_select');
    });

    it('activate_givenNoSelectionMade_fillsClassSpecializationAndRaceSelectsWithEveryOption', () => {
        // Arrange + Act
        buildAndActivate();

        // Assert
        const valuesOf = (selector) => Array.from(document.querySelector(selector).options).map((option) => option.value);
        expect(valuesOf('.classselect[data-id="1"]')).toEqual(['0', String(CLASS_WARRIOR_ID)]);
        expect(valuesOf('.specializationselect[data-id="1"]')).toEqual(['0', String(SPEC_FURY_ID)]);
        expect(valuesOf('.raceselect[data-id="1"]')).toEqual(['0', String(RACE_ORC_ID), String(RACE_HUMAN_ID)]);
    });

    const DEFAULTS = {
        faction: String(FACTION_HORDE_ID),
        classes: [{id: CLASS_WARRIOR_ID}],
        specializations: [{id: SPEC_FURY_ID}],
        races: [{id: RACE_ORC_ID}],
    };

    function chosenValues() {
        return ['#faction_id', '.classselect', '.specializationselect', '.raceselect'].map((selector) => document.querySelector(selector).value);
    }

    it('activate_givenDefaults_choosesThem', () => {
        // Arrange + Act
        buildAndActivate(false, {defaults: DEFAULTS});

        // Assert
        expect(chosenValues()).toEqual([FACTION_HORDE_ID, CLASS_WARRIOR_ID, SPEC_FURY_ID, RACE_ORC_ID].map(String));
    });

    it('activate_givenDefaultsInACollapse_choosesThemWhenItOpens', () => {
        // Arrange
        buildAndActivate(false, {defaults: DEFAULTS, collapseSelector: '#collapse'});
        const before = chosenValues();

        // Act
        $('#collapse').trigger('shown.bs.collapse');

        // Assert
        expect(before.slice(1)).toEqual(['0', '0', '0']);
        expect(chosenValues()).toEqual([FACTION_HORDE_ID, CLASS_WARRIOR_ID, SPEC_FURY_ID, RACE_ORC_ID].map(String));
    });

    it('activate_givenNoSelectionMade_fillsFactionSelectWithEveryFaction', () => {
        // Arrange + Act
        buildAndActivate();

        // Assert: unlike class/specialization/race, the faction select has no extra "0" default -
        // options.factions already includes an "Unspecified" entry.
        const factionOptions = Array.from(document.getElementById('faction_id').options);
        expect(factionOptions.map((option) => option.value)).toEqual([
            String(FACTION_UNSPECIFIED_ID),
            String(FACTION_HORDE_ID),
            String(FACTION_ALLIANCE_ID),
        ]);
    });

    it('activate_givenRaceSelectedByUser_syncsFactionSelectToThatRacesFaction', () => {
        // Arrange
        buildAndActivate();
        const raceSelect = document.querySelector('.raceselect[data-id="1"]');
        expect($('#faction_id').val()).toBe(String(FACTION_UNSPECIFIED_ID));

        // Act: pick Orc (Horde) as a real (native) user selection.
        raceSelect.value = String(RACE_ORC_ID);
        dispatchNativeChange(raceSelect);

        // Assert
        expect($('#faction_id').val()).toBe(String(FACTION_HORDE_ID));
    });

    it('activate_givenFactionSelectedByUser_hidesRaceOptionsBelongingToADifferentFaction', () => {
        // Arrange
        buildAndActivate();
        const factionSelect = document.getElementById('faction_id');
        const raceSelect = document.querySelector('.raceselect[data-id="1"]');

        // Act: pick Horde as a real (native) user selection.
        factionSelect.value = String(FACTION_HORDE_ID);
        dispatchNativeChange(factionSelect);

        // Assert: Orc (Horde) stays selectable, Human (Alliance) is filtered out.
        const orcOption = Array.from(raceSelect.options).find((option) => option.value === String(RACE_ORC_ID));
        const humanOption = Array.from(raceSelect.options).find((option) => option.value === String(RACE_HUMAN_ID));
        expect(orcOption.style.display).not.toBe('none');
        expect(humanOption.style.display).toBe('none');
    });

    it('activate_givenFactionSelectedByUser_refreshesTheSelectPickers', () => {
        // Arrange
        buildAndActivate();
        const factionSelect = document.getElementById('faction_id');

        // Act
        factionSelect.value = String(FACTION_HORDE_ID);
        dispatchNativeChange(factionSelect);

        // Assert
        expect(refreshSelectPickers).toHaveBeenCalledTimes(1);
    });

    it('factionChanged_givenAFactionTheChosenRaceIsNotPartOf_resetsTheRace', () => {
        // Arrange
        buildAndActivate();
        const factionSelect = document.getElementById('faction_id');
        const raceSelect = document.querySelector('.raceselect[data-id="1"]');
        raceSelect.value = String(RACE_ORC_ID);

        // Act
        factionSelect.value = String(FACTION_ALLIANCE_ID);
        dispatchNativeChange(factionSelect);

        // Assert
        expect(raceSelect.value).toBe('0');
    });

    it('factionChanged_givenTheChosenRacesOwnFaction_keepsTheRace', () => {
        // Arrange
        buildAndActivate();
        const factionSelect = document.getElementById('faction_id');
        const raceSelect = document.querySelector('.raceselect[data-id="1"]');
        raceSelect.value = String(RACE_ORC_ID);

        // Act
        factionSelect.value = String(FACTION_HORDE_ID);
        dispatchNativeChange(factionSelect);

        // Assert
        expect(raceSelect.value).toBe(String(RACE_ORC_ID));
    });

    it('factionChanged_givenUnspecifiedAfterAFaction_showsAndKeepsEveryRace', () => {
        // Arrange
        buildAndActivate();
        const factionSelect = document.getElementById('faction_id');
        const raceSelect = document.querySelector('.raceselect[data-id="1"]');
        factionSelect.value = String(FACTION_HORDE_ID);
        dispatchNativeChange(factionSelect);
        raceSelect.value = String(RACE_ORC_ID);

        // Act
        factionSelect.value = String(FACTION_UNSPECIFIED_ID);
        dispatchNativeChange(factionSelect);

        // Assert
        const humanOption = Array.from(raceSelect.options).find((option) => option.value === String(RACE_HUMAN_ID));
        expect(humanOption.style.display).not.toBe('none');
        expect(raceSelect.value).toBe(String(RACE_ORC_ID));
    });
});

describe('CommonGroupComposition race, class and specialization cross-filters', () => {
    afterEach(() => {
        document.body.innerHTML = '';
        vi.clearAllMocks();
    });

    it('raceChanged_givenARaceThatCannotPlayAClass_hidesThatClass', () => {
        // Arrange
        buildAndActivate(true);
        const raceSelect = document.querySelector('.raceselect[data-id="1"]');

        // Act
        raceSelect.value = String(RACE_ORC_ID);
        dispatchNativeChange(raceSelect);

        // Assert
        expect(findOption('.classselect[data-id="1"]', CLASS_WARRIOR_ID).style.display).not.toBe('none');
        expect(findOption('.classselect[data-id="1"]', CLASS_MAGE_ID).style.display).toBe('none');
    });

    it('raceChanged_givenARaceThatCannotPlayTheChosenClass_resetsTheClass', () => {
        // Arrange
        buildAndActivate(true);
        const classSelect = document.querySelector('.classselect[data-id="1"]');
        const raceSelect = document.querySelector('.raceselect[data-id="1"]');
        classSelect.value = String(CLASS_MAGE_ID);

        // Act
        raceSelect.value = String(RACE_ORC_ID);
        dispatchNativeChange(raceSelect);

        // Assert
        expect(classSelect.value).toBe('0');
    });

    it('classChanged_givenAClassARaceCannotPlay_hidesThatRace', () => {
        // Arrange
        buildAndActivate(true);
        const classSelect = document.querySelector('.classselect[data-id="1"]');

        // Act
        classSelect.value = String(CLASS_MAGE_ID);
        dispatchNativeChange(classSelect);

        // Assert
        expect(findOption('.raceselect[data-id="1"]', RACE_HUMAN_ID).style.display).not.toBe('none');
        expect(findOption('.raceselect[data-id="1"]', RACE_ORC_ID).style.display).toBe('none');
    });

    it('classChanged_givenAClass_hidesTheSpecializationsOfOtherClasses', () => {
        // Arrange
        buildAndActivate(true);
        const classSelect = document.querySelector('.classselect[data-id="1"]');

        // Act
        classSelect.value = String(CLASS_MAGE_ID);
        dispatchNativeChange(classSelect);

        // Assert
        expect(findOption('.specializationselect[data-id="1"]', SPEC_FROST_ID).style.display).not.toBe('none');
        expect(findOption('.specializationselect[data-id="1"]', SPEC_FURY_ID).style.display).toBe('none');
    });

    it('specializationChanged_givenASpecialization_selectsItsClass', () => {
        // Arrange
        buildAndActivate(true);
        const specializationSelect = document.querySelector('.specializationselect[data-id="1"]');

        // Act
        specializationSelect.value = String(SPEC_FROST_ID);
        dispatchNativeChange(specializationSelect);

        // Assert
        expect($('.classselect[data-id="1"]').val()).toBe(String(CLASS_MAGE_ID));
    });
    it('specializationChanged_givenAnEmptyValueOptionInTheClassSelect_stillSelectsTheSpecializationsClass', () => {
        // Arrange: Tom Select's clear() leaves an <option value=""> behind in the <select>
        buildAndActivate(true);
        $('.classselect[data-id="1"]').append('<option value=""></option>');
        const specializationSelect = document.querySelector('.specializationselect[data-id="1"]');

        // Act
        specializationSelect.value = String(SPEC_FROST_ID);
        dispatchNativeChange(specializationSelect);

        // Assert
        expect($('.classselect[data-id="1"]').val()).toBe(String(CLASS_MAGE_ID));
    });
});

describe('CommonGroupComposition._loadDungeonRouteDefaults', () => {
    afterEach(() => {
        document.body.innerHTML = '';
        vi.restoreAllMocks();
        vi.clearAllMocks();
    });

    it('reloadButton_givenDefaults_restoresTheFactionAndRefreshesTheSelectPickersOnce', () => {
        // Arrange
        const code = buildAndActivate();
        code.setDefaults(String(FACTION_ALLIANCE_ID), [], [], []);
        refreshSelectPickers.mockClear();

        // Act
        document.getElementById('reload_button').click();

        // Assert
        expect($('#faction_id').val()).toBe(String(FACTION_ALLIANCE_ID));
        expect(refreshSelectPickers).toHaveBeenCalledTimes(1);
    });

    it('reloadButton_givenDefaultsForEveryPick_restoresTheClassSpecializationAndRace', () => {
        // Arrange: same argument order as both setDefaults() calls in composition.blade.php
        const code = buildAndActivate(true);
        code.setDefaults(String(FACTION_ALLIANCE_ID), [{id: CLASS_MAGE_ID}], [{id: SPEC_FROST_ID}], [{id: RACE_HUMAN_ID}]);

        // Act
        document.getElementById('reload_button').click();

        // Assert
        expect($('.classselect[data-id="1"]').val()).toBe(String(CLASS_MAGE_ID));
        expect($('.specializationselect[data-id="1"]').val()).toBe(String(SPEC_FROST_ID));
        expect($('.raceselect[data-id="1"]').val()).toBe(String(RACE_HUMAN_ID));
    });

    it('reloadButton_givenNoDefaults_changesNothing', () => {
        // Arrange
        buildAndActivate();
        const consoleError = vi.spyOn(console, 'error').mockImplementation(() => {});
        $('#faction_id').val(String(FACTION_HORDE_ID));

        // Act
        document.getElementById('reload_button').click();

        // Assert
        expect($('#faction_id').val()).toBe(String(FACTION_HORDE_ID));
        expect(refreshSelectPickers).not.toHaveBeenCalled();
        expect(consoleError).toHaveBeenCalledWith('No defaults found - call setDefaults() first.');
    });
});
