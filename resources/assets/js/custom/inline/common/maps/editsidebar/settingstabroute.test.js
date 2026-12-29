// A real jQuery over a jsdom body stands in for the settings modal and the map header.
import {CommonGroupComposition} from '../../group/composition.ts';
import {SettingsTabRoute} from './settingstabroute.ts';

const {buildInlineOptions} = require('#test/fixtures/createRouteForm');

const SETTINGS = 'route_settings_';
const CREATE = 'create_route_';

/**
 * @returns {Object} The options as dungeonroute/edit.blade.php passes them.
 */
function buildOptions() {
    return {
        dungeonroute:           {level_min: 10, level_max: 15},
        levelMin:               2,
        levelMax:               30,
        teamSelector:           `#${SETTINGS}team_id_select`,
        titleSelector:          `#${SETTINGS}dungeon_route_title`,
        descriptionSelector:    `#${SETTINGS}dungeon_route_description`,
        vanityKeySelector:      `#${SETTINGS}dungeon_route_vanity_key`,
        levelSelector:          `#${SETTINGS}dungeon_route_level`,
        attributesSelector:     `#${SETTINGS}attributes`,
        seasonalIndexSelector:  `#${SETTINGS}seasonal_index`,
        dungeonStartSelector:   `#${SETTINGS}dungeon_start_id`,
        dungeonDifficultySelector: `#${SETTINGS}dungeon_difficulty_select`,
        demoSelector:           `#${SETTINGS}demo`,
        affixesSelector:        `#${SETTINGS}route_select_affixes`,
        factionSelector:        `#${SETTINGS}faction_id`,
        classSelector:          `#${SETTINGS}composition select.classselect`,
        specializationSelector: `#${SETTINGS}composition select.specializationselect`,
        raceSelector:           `#${SETTINGS}composition select.raceselect`,
        undoPartySelector:      `#${SETTINGS}reload_button`,
        saveSelector:           '#save_route_settings',
        savingSelector:         '#save_route_settings_saving',
    };
}

/**
 * @param {string} idPrefix
 * @param {string} title
 * @param {string} level
 * @returns {string} The fields every route form has.
 */
function routeFieldsHtml(idPrefix, title, level) {
    return `
        <input id="${idPrefix}dungeon_route_title" value="${title}">
        <textarea id="${idPrefix}dungeon_route_description"></textarea>
        <input id="${idPrefix}dungeon_route_level" value="${level}">`;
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
            getDungeonDifficulty: () => null,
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
            ${routeFieldsHtml(SETTINGS, 'Old title', '10;15')}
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

    test.each([
        ['ARouteWithKeyLevels', true, [[10]], [[15]]],
        ['ARouteWithoutKeyLevels', false, [], []],
    ])('_saveRouteSettings_given%s_updatesTheMapAfterTheSave', (label, hasKeyLevels, expectedMin, expectedMax) => {
        // Arrange
        if (!hasKeyLevels) {
            document.getElementById(`${SETTINGS}dungeon_route_level`).remove();
        }

        // Act
        saveWithResponse({public_key: 'abc1234', title: 'Title', description: 'New description'});

        // Assert
        expect(mapContext.setLevelMin.mock.calls).toEqual(expectedMin);
        expect(mapContext.setLevelMax.mock.calls).toEqual(expectedMax);
        expect(mapContext.setDescription).toHaveBeenCalledExactlyOnceWith('New description');
    });

    test('_saveRouteSettings_givenACreateRouteModalBeforeTheSettings_sendsTheValuesOfTheSettings', () => {
        // Arrange
        document.body.insertAdjacentHTML('afterbegin', routeFieldsHtml(CREATE, 'Another route', '2;5'));
        let sent = null;
        globalThis.$.ajax = (options) => {
            sent = options.data;
        };

        // Act
        new SettingsTabRoute(buildOptions())._saveRouteSettings();

        // Assert
        expect(sent).toMatchObject({dungeon_route_title: 'Old title', dungeon_route_level: '10;15'});
    });

    test('_saveRouteSettings_givenNoTeamSelectAndNoStartToChoose_leavesBothOut', () => {
        // Arrange - no team select for a user without teams, no options for a dungeon with a single start
        document.body.insertAdjacentHTML('beforeend', `<select id="${SETTINGS}dungeon_start_id"></select>`);
        let sent = null;
        globalThis.$.ajax = (options) => {
            sent = options.data;
        };

        // Act
        new SettingsTabRoute(buildOptions())._saveRouteSettings();

        // Assert
        expect(sent).toMatchObject({dungeon_route_title: 'Old title'});
        expect(sent).not.toHaveProperty('team_id');
        expect(sent).not.toHaveProperty('dungeon_start_id');
    });

    /**
     * @param {string} html The select under test.
     * @returns {Object} What a save sends.
     */
    function sentWith(html) {
        document.body.insertAdjacentHTML('beforeend', html);
        let sent = null;
        globalThis.$.ajax = (options) => {
            sent = options.data;
        };

        new SettingsTabRoute(buildOptions())._saveRouteSettings();

        return sent;
    }

    describe('the affixes', () => {
        const previousAffixGlobals = {};

        beforeEach(() => {
            previousAffixGlobals.showErrorNotification = globalThis.showErrorNotification;
            globalThis.showErrorNotification = vi.fn();
            globalThis.$.fn.rangeSlider = function () {
                return this;
            };
        });

        afterEach(() => {
            Object.assign(globalThis, previousAffixGlobals);
        });

        /**
         * @param {boolean} hasAffix
         * @param {number} clicks On the row of the affix group; each toggles it, as common/group/affixes does.
         * @returns {Object|null} What a save sends, null when it sends nothing.
         */
        function sentAfterClicks(hasAffix, clicks) {
            document.body.insertAdjacentHTML('beforeend', `
                <select id="${SETTINGS}route_select_affixes" multiple><option value="100" ${hasAffix ? 'selected' : ''}></option></select>
                <div id="${SETTINGS}route_select_affixes_list_custom"><div class="affix_list_row"></div></div>`);
            const option = document.querySelector(`#${SETTINGS}route_select_affixes option`);
            const row = document.querySelector('.affix_list_row');
            row.addEventListener('click', () => {
                option.selected = !option.selected;
            });
            let sent = null;
            globalThis.$.ajax = (options) => {
                sent = options.data;
            };
            const tab = new SettingsTabRoute(buildOptions());
            tab.activate();
            for (let i = 0; i < clicks; i++) {
                row.click();
            }

            tab._saveRouteSettings();

            return sent;
        }

        test('_saveRouteSettings_givenTheLastAffixTakenAway_asksForOneAndSavesNothing', () => {
            // Act
            const sent = sentAfterClicks(true, 1);

            // Assert
            expect(sent).toBeNull();
            expect(globalThis.showErrorNotification).toHaveBeenCalledExactlyOnceWith(lang.get('js.affixes_required'));
        });

        test.each([
            ['AnAffixPickedAgain', true, 2, ['100']],
            ['ARouteWithoutAffixesLeftAlone', false, 0, []],
        ])('_saveRouteSettings_given%s_saves', (label, hasAffix, clicks, expected) => {
            // Act
            const sent = sentAfterClicks(hasAffix, clicks);

            // Assert
            expect(sent?.route_select_affixes).toEqual(expected);
            expect(globalThis.showErrorNotification).not.toHaveBeenCalled();
        });
    });

    describe('the team', () => {
        const TEAMS = `<select id="${SETTINGS}team_id_select"><option value="-1" selected></option><option value="5"></option></select>`;

        /**
         * @param {function(HTMLSelectElement): void} act
         * @returns {Object} What a save sends after it.
         */
        function sentAfter(act) {
            document.body.insertAdjacentHTML('beforeend', TEAMS);
            let sent = null;
            globalThis.$.ajax = (options) => {
                sent = options.data;
            };
            globalThis.$.fn.rangeSlider = function () {
                return this;
            };
            const tab = new SettingsTabRoute(buildOptions());
            tab.activate();

            act(/** @type {HTMLSelectElement} */ (document.getElementById(`${SETTINGS}team_id_select`)));
            tab._saveRouteSettings();

            return sent;
        }

        function choose(select, value) {
            select.value = value;
            select.dispatchEvent(new Event('change', {bubbles: true}));
        }

        test('_saveRouteSettings_givenAnUntouchedTeam_leavesItOut', () => {
            // Act - a refresh of the select pickers triggers through jQuery
            const sent = sentAfter((select) => $(select).trigger('change'));

            // Assert
            expect(sent).toMatchObject({dungeon_route_title: 'Old title'});
            expect(sent).not.toHaveProperty('team_id');
        });

        test.each([['ATeam', ['5'], '5'], ['NoTeam', ['5', '-1'], '-1']])('_saveRouteSettings_given%sChosen_sendsIt', (label, choices, expected) => {
            // Act
            const sent = sentAfter((select) => choices.forEach((value) => choose(select, value)));

            // Assert
            expect(sent).toMatchObject({team_id: expected});
        });
    });

    test.each([
        ['Attributes', 'selected', ['3']],
        ['NoAttributes', '', ['0']],
    ])('_saveRouteSettings_given%s_sendsAListThatIsNotEmpty', (label, selected, expected) => {
        // Arrange
        const html = `<select multiple id="${SETTINGS}attributes"><option value="3" ${selected}></option></select>`;

        // Act
        const sent = sentWith(html);

        // Assert
        expect(sent).toMatchObject({attributes: expected});
    });

    test('_saveRouteSettings_givenADifficulty_sendsIt', () => {
        // Arrange
        const html = `<select id="${SETTINGS}dungeon_difficulty_select"><option value="1"></option><option value="2" selected></option></select>`;

        // Act
        const sent = sentWith(html);

        // Assert
        expect(sent).toMatchObject({dungeon_difficulty: '2'});
    });

    test('_saveRouteSettings_givenARouteWithoutADifficulty_leavesItOut', () => {
        // Arrange
        const html = `<select id="${SETTINGS}dungeon_difficulty_select"><option value=""></option><option value="1"></option></select>`;

        // Act
        const sent = sentWith(html);

        // Assert
        expect(sent).toMatchObject({dungeon_route_title: 'Old title'});
        expect(sent).not.toHaveProperty('dungeon_difficulty');
    });

    test.each([
        ['AnotherDifficulty', 1, 1],
        ['TheSameDifficulty', 2, 0],
        ['AFirstDifficulty', null, 1],
    ])('_saveRouteSettings_given%s_reloadsOnlyWhenItChanged', (label, loadedDifficulty, reloads) => {
        // Arrange
        document.body.insertAdjacentHTML('beforeend',
            `<select id="${SETTINGS}dungeon_difficulty_select"><option value="2" selected></option></select>`);
        mapContext.getDungeonDifficulty = () => loadedDifficulty;
        const reload = vi.fn();
        vi.stubGlobal('window', {location: {reload}});

        try {
            // Act
            saveWithResponse({public_key: 'abc1234', title: 'Title', description: ''});
        } finally {
            vi.unstubAllGlobals();
        }

        // Assert
        expect(reload).toHaveBeenCalledTimes(reloads);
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
         * @param {string} idPrefix
         * @returns {string} The party form as common/group/composition.blade.php renders it.
         */
        function partyFormHtml(idPrefix) {
            const slots = [1, 2, 3, 4, 5].map((slot) => ['class', 'specialization', 'race'].map((name) =>
                `<select name="${name}[]" class="selectpicker ${name}select" data-id="${slot}"></select>`,
            ).join('')).join('');

            return `<div id="${idPrefix}composition">
                <select id="${idPrefix}faction_id"></select><button id="${idPrefix}reload_button"></button>${slots}
            </div>`;
        }

        /**
         * @param {string} idPrefix
         * @param {Object[]} characters The user's own characters.
         * @returns {CommonGroupComposition}
         */
        function activateComposition(idPrefix, characters = []) {
            const classes = [
                {id: WARRIOR, key: 'warrior', name: 'warrior', specializations: [{id: FURY}, {id: ARMS}]},
                {id: MAGE, key: 'mage', name: 'mage', specializations: [{id: FROST}]},
            ];
            const composition = new CommonGroupComposition(idPrefix, 'common/group/composition', {
                ...buildInlineOptions({idPrefix}).composition,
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
         * @param {string} idPrefix
         * @param {string} name
         * @param {number} slot
         * @param {number} value
         */
        function choose(idPrefix, name, slot, value) {
            const select = document.querySelector(`#${idPrefix}composition select.${name}select[data-id="${slot}"]`);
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
            document.body.insertAdjacentHTML('beforeend', partyFormHtml(SETTINGS) + partyFormHtml(CREATE));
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
            document.getElementById(`${SETTINGS}composition`).insertAdjacentHTML('beforeend', `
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
            expect(document.getElementById(`${CREATE}faction_id`).value).toBe(String(HORDE));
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
            document.querySelector(`#${SETTINGS}reload_button`).click();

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
