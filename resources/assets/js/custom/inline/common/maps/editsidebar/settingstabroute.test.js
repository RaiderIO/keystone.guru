// A real jQuery over a jsdom body stands in for the settings modal and the map header.
import {CommonGroupComposition} from '../../group/composition.js';
import {SettingsTabRoute} from './settingstabroute.js';

const {buildInlineOptions} = require('#test/fixtures/createRouteForm');

const SETTINGS = 'edit_route_settings_modal';
const CREATE = 'create_route_modal';

/**
 * @returns {Object} The options as dungeonroute/edit.blade.php passes them.
 */
function buildOptions() {
    return {
        dungeonroute:           {level_min: 10, level_max: 15},
        levelMin:               2,
        levelMax:               30,
        teamSelector:           `#${SETTINGS} #team_id_select`,
        titleSelector:          `#${SETTINGS} #dungeon_route_title`,
        descriptionSelector:    `#${SETTINGS} #dungeon_route_description`,
        vanityKeySelector:      `#${SETTINGS} #dungeon_route_vanity_key`,
        levelSelector:          `#${SETTINGS} #dungeon_route_level`,
        attributesSelector:     `#${SETTINGS} #attributes`,
        seasonalIndexSelector:  `#${SETTINGS} #seasonal_index`,
        dungeonStartSelector:   `#${SETTINGS} #dungeon_start_id`,
        teemingSelector:        `#${SETTINGS} #teeming`,
        unlistedSelector:       `#${SETTINGS} #unlisted`,
        demoSelector:           `#${SETTINGS} #demo`,
        affixesSelector:        `#${SETTINGS} #route_select_affixes`,
        factionSelector:        `#${SETTINGS} #faction_id`,
        classSelector:          `#${SETTINGS} select.classselect`,
        specializationSelector: `#${SETTINGS} select.specializationselect`,
        raceSelector:           `#${SETTINGS} select.raceselect`,
        undoPartySelector:      `#${SETTINGS} #reload_button`,
        saveSelector:           `#${SETTINGS} #save_route_settings`,
        savingSelector:         `#${SETTINGS} #save_route_settings_saving`,
    };
}

/**
 * @param {string} title
 * @param {string} level
 * @returns {string} The fields every route form has, with the same ids in every form.
 */
function routeFieldsHtml(title, level) {
    return `
        <input id="dungeon_route_title" value="${title}">
        <textarea id="dungeon_route_description"></textarea>
        <input id="dungeon_route_level" value="${level}">`;
}

describe('SettingsTabRoute._saveRouteSettings', () => {
    const previousGlobals = {};
    let mapContext;

    beforeEach(() => {
        for (const name of ['$', 'getState', 'showSuccessNotification', 'isUserAdmin']) {
            previousGlobals[name] = globalThis[name];
        }

        mapContext = {
            getPublicKey:   () => 'abc1234',
            setLevelMin:    vi.fn(),
            setLevelMax:    vi.fn(),
            setDescription: vi.fn(),
        };

        globalThis.$ = require('jquery');
        globalThis.getState = () => ({getMapContext: () => mapContext, getSanitizeAllowedDomains: () => []});
        globalThis.showSuccessNotification = vi.fn();
        globalThis.isUserAdmin = false;

        document.body.innerHTML = `
            <h5 id="route_title">Old title</h5>
            <span id="killzones_description"></span>
            <div id="${SETTINGS}">${routeFieldsHtml('Old title', '10;15')}</div>
        `;
    });

    afterEach(() => {
        Object.assign(globalThis, previousGlobals);
        document.body.innerHTML = '';
    });

    /**
     * @param {Object} response What the server answers the save with.
     */
    function saveWithResponse(response) {
        globalThis.$.ajax = (options) => {
            options.beforeSend();
            options.success(response);
            options.complete();
        };

        new SettingsTabRoute(buildOptions())._saveRouteSettings();
    }

    test.each([
        ['APlainTitle', 'Tyrannical week 3'],
        ['AnAmpersand', 'Skips & pulls'],
        ['AngleBrackets', 'Skip <first boss> & go'],
        ['AnEntity', 'Fish &amp; chips'],
    ])('_saveRouteSettings_given%s_showsTheTitleAsTyped', (label, title) => {
        // Arrange - the title comes back in the response

        // Act
        saveWithResponse({public_key: 'abc1234', title: title, description: ''});

        // Assert
        expect(document.getElementById('route_title').textContent).toBe(title);
        expect(document.getElementById('route_title').children).toHaveLength(0);
    });

    test('_saveRouteSettings_givenDescriptionWithAllowedMarkup_showsTheMarkup', () => {
        // Arrange
        const description = 'Pull <b>slowly</b>';

        // Act
        saveWithResponse({public_key: 'abc1234', title: 'Title', description: description});

        // Assert
        expect(document.querySelector('#killzones_description b')?.textContent).toBe('slowly');
        expect(mapContext.setDescription).toHaveBeenCalledWith(description);
    });

    test('_saveRouteSettings_givenACreateRouteModalBeforeTheSettings_sendsTheValuesOfTheSettings', () => {
        // Arrange
        document.body.insertAdjacentHTML('afterbegin', `<div id="${CREATE}">${routeFieldsHtml('Another route', '2;5')}</div>`);
        let sent = null;
        globalThis.$.ajax = (options) => {
            sent = options.data;
        };

        // Act
        new SettingsTabRoute(buildOptions())._saveRouteSettings();

        // Assert
        expect(sent).toMatchObject({dungeon_route_title: 'Old title', dungeon_route_level: '10;15'});
    });

    describe('the party', () => {
        const UNSPECIFIED = 1, HORDE = 2, ALLIANCE = 3;
        const WARRIOR = 11, MAGE = 12;
        const FURY = 21, ARMS = 22, FROST = 23;
        const HUMAN = 31, ORC = 32;
        const EMPTY = ['0', '0', '0', '0', '0'];
        const STORED = {
            class:          [WARRIOR, MAGE, WARRIOR, WARRIOR, MAGE],
            specialization: [FURY, FROST, ARMS, FURY, FROST],
            race:           [HUMAN, HUMAN, HUMAN, HUMAN, HUMAN],
        };

        /**
         * @param {string} modalId
         * @returns {string} The party form as common/group/composition.blade.php renders it, with the same ids in every form.
         */
        function partyFormHtml(modalId) {
            const slots = [1, 2, 3, 4, 5].map((slot) => ['class', 'specialization', 'race'].map((name) =>
                `<select name="${name}[]" class="selectpicker ${name}select" data-id="${slot}"></select>`,
            ).join('')).join('');

            return `<div id="${modalId}_composition">
                <select id="faction_id"></select><button id="reload_button"></button>${slots}
            </div>`;
        }

        /**
         * @param {string} modalId
         * @param {Object[]} characters The user's own characters.
         * @returns {CommonGroupComposition}
         */
        function activateComposition(modalId, characters = []) {
            const classes = [
                {id: WARRIOR, key: 'warrior', name: 'warrior', specializations: [{id: FURY}, {id: ARMS}]},
                {id: MAGE, key: 'mage', name: 'mage', specializations: [{id: FROST}]},
            ];
            const composition = new CommonGroupComposition(modalId, 'common/group/composition', {
                ...buildInlineOptions().composition,
                rootSelector:         `#${modalId}_composition`,
                unspecifiedFactionId: UNSPECIFIED,
                factions:             [UNSPECIFIED, HORDE, ALLIANCE].map((id) => ({id, key: `faction${id}`, name: `faction${id}`})),
                classDetails:         classes,
                specializations:      [
                    {id: FURY, key: 'fury', name: 'fury', character_class_id: WARRIOR},
                    {id: ARMS, key: 'arms', name: 'arms', character_class_id: WARRIOR},
                    {id: FROST, key: 'frost', name: 'frost', character_class_id: MAGE},
                ],
                races:                [
                    {id: HUMAN, key: 'human', name: 'human', faction_id: ALLIANCE, classes},
                    {id: ORC, key: 'orc', name: 'orc', faction_id: HORDE, classes},
                ],
                characters,
            });
            composition.activate();

            return composition;
        }

        /**
         * Shows the stored party, as opening the advanced options does.
         *
         * @param {CommonGroupComposition} composition
         * @param {{class: number[], specialization: number[], race: number[]}} party
         */
        function openAdvancedOptions(composition, party) {
            const toDefaults = (ids) => ids.map((id) => ({id}));
            composition.setDefaults(String(UNSPECIFIED), toDefaults(party.class), toDefaults(party.specialization), toDefaults(party.race));
            composition._loadDungeonRouteDefaults();
        }

        /**
         * @param {string} modalId
         * @param {string} name
         * @param {number} slot
         * @param {number} value
         */
        function choose(modalId, name, slot, value) {
            const select = document.querySelector(`#${modalId} select.${name}select[data-id="${slot}"]`);
            select.value = String(value);
            select.dispatchEvent(new Event('change', {bubbles: true}));
        }

        /**
         * @returns {() => Object} Saves the settings, and returns what was sent.
         */
        function activateTab() {
            const tab = new SettingsTabRoute(buildOptions());
            tab.activate();

            return () => {
                let sent = null;
                globalThis.$.ajax = (options) => {
                    sent = options.data;
                };
                tab._saveRouteSettings();

                return sent;
            };
        }

        /**
         * @param {Object} data
         */
        function expectNoPartyIn(data) {
            expect(data).toHaveProperty('dungeon_route_title');
            for (const name of ['faction_id', 'class', 'specialization', 'race']) {
                expect(data).not.toHaveProperty(name);
            }
        }

        const toStrings = (ids) => ids.map(String);

        beforeEach(() => {
            for (const name of ['jQuery', 'Handlebars', 'refreshSelectPickers']) {
                previousGlobals[name] = globalThis[name];
            }
            globalThis.jQuery = globalThis.$;
            globalThis.Handlebars = {templates: {composition_icon_option_template: () => ''}};
            globalThis.refreshSelectPickers = vi.fn();
            globalThis.$.fn.rangeSlider = function () {
                return this;
            };
            document.getElementById(SETTINGS).insertAdjacentHTML('beforeend', partyFormHtml(SETTINGS));
            document.body.insertAdjacentHTML('beforeend', `<div id="${CREATE}">${partyFormHtml(CREATE)}</div>`);
        });

        test('_saveRouteSettings_givenAPartyWithADuplicateClassAndAGap_sendsEverySlotInOrder', () => {
            // Arrange
            const save = activateTab();
            activateComposition(SETTINGS);
            choose(SETTINGS, 'specialization', 1, FURY);
            choose(SETTINGS, 'race', 1, ORC);
            choose(SETTINGS, 'class', 2, MAGE);
            choose(SETTINGS, 'specialization', 4, ARMS);

            // Act
            const data = save();

            // Assert
            expect(data).toMatchObject({
                faction_id:     String(HORDE),
                class:          toStrings([WARRIOR, MAGE, 0, WARRIOR, 0]),
                specialization: toStrings([FURY, 0, 0, ARMS, 0]),
                race:           toStrings([ORC, 0, 0, 0, 0]),
            });
        });

        test('_saveRouteSettings_givenAMemberFilledFromACharacter_sendsThePartyWithIt', () => {
            // Arrange
            const orcMage = {id: 101, name: 'Garona', level: 90, realm: 'Realm', region: 'eu', character_class_id: MAGE, character_race_id: ORC};
            globalThis.Handlebars.templates.composition_character_option_template = () => '';
            document.getElementById(`${SETTINGS}_composition`).insertAdjacentHTML('beforeend', `
                <select class="characterselect" data-id="3"></select><div class="characterselect_hint" data-id="3"></div>`);
            const save = activateTab();
            openAdvancedOptions(activateComposition(SETTINGS, [orcMage]), {class: [WARRIOR], specialization: [FURY], race: [ORC]});
            choose(SETTINGS, 'character', 3, orcMage.id);

            // Act
            const data = save();

            // Assert
            expect(data).toMatchObject({
                faction_id:     String(HORDE),
                class:          toStrings([WARRIOR, 0, MAGE, 0, 0]),
                specialization: toStrings([FURY, 0, 0, 0, 0]),
                race:           toStrings([ORC, 0, ORC, 0, 0]),
            });
        });

        test('_saveRouteSettings_givenAPartyThatWasNeverLoaded_doesNotSendIt', () => {
            // Arrange - the selects stay on 0 until the advanced options are opened, whatever the route has stored
            const save = activateTab();
            activateComposition(SETTINGS);

            // Act
            const data = save();

            // Assert
            expectNoPartyIn(data);
        });

        test('_saveRouteSettings_givenAPartyThatWasOnlyShown_doesNotSendIt', () => {
            // Arrange
            const save = activateTab();
            openAdvancedOptions(activateComposition(SETTINGS), STORED);

            // Act
            const data = save();

            // Assert
            expectNoPartyIn(data);
        });

        test('_saveRouteSettings_givenAPartyThatWasCleared_sendsTheEmptySlots', () => {
            // Arrange
            const save = activateTab();
            openAdvancedOptions(activateComposition(SETTINGS), {class: [WARRIOR], specialization: [FURY], race: [HUMAN]});
            choose(SETTINGS, 'specialization', 1, 0);
            choose(SETTINGS, 'class', 1, 0);
            choose(SETTINGS, 'race', 1, 0);

            // Act
            const data = save();

            // Assert
            expect(data).toMatchObject({class: EMPTY, specialization: EMPTY, race: EMPTY});
        });

        test('_saveRouteSettings_givenAChoiceInTheCreateRouteModal_doesNotSendIt', () => {
            // Arrange
            const save = activateTab();
            activateComposition(SETTINGS);
            activateComposition(CREATE);
            choose(CREATE, 'race', 1, ORC);
            choose(CREATE, 'specialization', 2, FURY);

            // Act
            const data = save();

            // Assert
            expectNoPartyIn(data);
            expect(document.querySelector(`#${CREATE} #faction_id`).value).toBe(String(HORDE));
        });

        test('_saveRouteSettings_givenACreateRouteModalUsedAfterThePartyWasShown_keepsTheOtherMembers', () => {
            // Arrange
            const save = activateTab();
            openAdvancedOptions(activateComposition(SETTINGS), STORED);
            activateComposition(CREATE);
            choose(CREATE, 'race', 1, ORC);
            choose(CREATE, 'specialization', 2, FURY);
            choose(SETTINGS, 'specialization', 5, ARMS);

            // Act
            const data = save();

            // Assert
            expect(data).toMatchObject({
                faction_id:     String(UNSPECIFIED),
                class:          toStrings([WARRIOR, MAGE, WARRIOR, WARRIOR, WARRIOR]),
                specialization: toStrings([FURY, FROST, ARMS, FURY, ARMS]),
                race:           toStrings(STORED.race),
            });
        });

        test('_saveRouteSettings_givenAnUndoneChange_sendsThePartyAsItWasShown', () => {
            // Arrange - the change is to a member the route has not stored
            const save = activateTab();
            openAdvancedOptions(activateComposition(SETTINGS), {class: [WARRIOR], specialization: [FURY], race: [HUMAN]});
            choose(SETTINGS, 'specialization', 3, FROST);
            choose(SETTINGS, 'race', 3, HUMAN);
            document.querySelector(`#${SETTINGS} #reload_button`).click();

            // Act
            const data = save();

            // Assert
            expect(data).toMatchObject({
                faction_id:     String(UNSPECIFIED),
                class:          toStrings([WARRIOR, 0, 0, 0, 0]),
                specialization: toStrings([FURY, 0, 0, 0, 0]),
                race:           toStrings([HUMAN, 0, 0, 0, 0]),
            });
        });
    });
});
