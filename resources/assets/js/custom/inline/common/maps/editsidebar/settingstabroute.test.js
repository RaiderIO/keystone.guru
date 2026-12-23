// A real jQuery over a jsdom body stands in for the settings modal and the map header.
import {SettingsTabRoute} from './settingstabroute.js';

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
            <input id="dungeon_route_title">
            <textarea id="dungeon_route_description"></textarea>
            <input id="dungeon_route_level" value="10;15">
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

        new SettingsTabRoute({})._saveRouteSettings();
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

    describe('the party', () => {
        const SLOTS = [1, 2, 3, 4, 5];
        const EMPTY = ['0', '0', '0', '0', '0'];

        /**
         * @param {string} modalId
         * @returns {string} A route form as common/group/composition.blade.php renders it: the select has the class itself.
         */
        function routeFormHtml(modalId) {
            const options = ['0', '1', '2', '3', '4', '5'].map((value) => `<option value="${value}">${value}</option>`).join('');
            const slots = SLOTS.map((slot) => ['class', 'specialization', 'race'].map((name) =>
                `<select name="${name}[]" class="selectpicker ${name}select" data-id="${slot}">${options}</select>`,
            ).join('')).join('');

            return `<div id="${modalId}"><select id="faction_id"><option value="1"></option><option value="2"></option></select>${slots}</div>`;
        }

        /**
         * @param {string} modalId
         * @param {string} selector
         * @param {string[]} values
         */
        function choose(modalId, selector, values) {
            document.querySelectorAll(`#${modalId} ${selector}`).forEach((select, index) => {
                select.value = values[index];
                select.dispatchEvent(new Event('change', {bubbles: true}));
            });
        }

        /**
         * @returns {{tab: SettingsTabRoute, save: () => Object}}
         */
        function activateTab() {
            const tab = new SettingsTabRoute({dungeonroute: {level_min: 10, level_max: 15}, levelMin: 2, levelMax: 30});
            tab.activate();

            return {
                tab,
                save: () => {
                    let sent = null;
                    globalThis.$.ajax = (options) => {
                        sent = options.data;
                    };
                    tab._saveRouteSettings();

                    return sent;
                },
            };
        }

        beforeEach(() => {
            globalThis.$.fn.rangeSlider = function () {
                return this;
            };
            // The create route modal comes first, so reading the whole page would put its selects in front
            document.body.insertAdjacentHTML('afterbegin', routeFormHtml('create_route_modal') + routeFormHtml('edit_route_settings_modal'));
        });

        test('_saveRouteSettings_givenAPartyWithADuplicateClass_sendsEverySlotInOrder', () => {
            // Arrange
            const {save} = activateTab();
            choose('edit_route_settings_modal', '#faction_id', ['2']);
            choose('edit_route_settings_modal', '.classselect', ['3', '1', '3', '0', '2']);
            choose('edit_route_settings_modal', '.specializationselect', ['5', '1', '4', '0', '0']);
            choose('edit_route_settings_modal', '.raceselect', ['2', '2', '1', '0', '3']);

            // Act
            const data = save();

            // Assert
            expect(data).toMatchObject({
                faction_id:     '2',
                class:          ['3', '1', '3', '0', '2'],
                specialization: ['5', '1', '4', '0', '0'],
                race:           ['2', '2', '1', '0', '3'],
            });
        });

        test('_saveRouteSettings_givenAPartyThatWasNeverLoaded_doesNotSendIt', () => {
            // Arrange - the selects stay on 0 until the advanced options are opened, whatever the route has stored
            const {save} = activateTab();
            document.getElementById('dungeon_route_title').value = 'New title';

            // Act
            const data = save();

            // Assert
            expect(data.dungeon_route_title).toBe('New title');
            expect(data).not.toHaveProperty('class');
            expect(data).not.toHaveProperty('specialization');
            expect(data).not.toHaveProperty('race');
            expect(data).not.toHaveProperty('faction_id');
        });

        test('_saveRouteSettings_givenAPartyThatWasCleared_sendsTheEmptySlots', () => {
            // Arrange
            const {save} = activateTab();
            choose('edit_route_settings_modal', '.classselect', ['3', '1', '3', '0', '2']);
            choose('edit_route_settings_modal', '.classselect', EMPTY);

            // Act
            const data = save();

            // Assert
            expect(data).toMatchObject({class: EMPTY, specialization: EMPTY, race: EMPTY});
        });

        test('_saveRouteSettings_givenAChoiceInTheCreateRouteModal_doesNotSendIt', () => {
            // Arrange
            const {save} = activateTab();
            choose('edit_route_settings_modal', '.classselect', ['3', '1', '3', '0', '2']);
            choose('create_route_modal', '.classselect', ['5', '5', '5', '5', '5']);

            // Act
            const data = save();

            // Assert
            expect(data.class).toEqual(['3', '1', '3', '0', '2']);
        });

        test('_saveRouteSettings_givenSelectsRefilledByAnotherForm_sendsThePartyFromBefore', () => {
            // Arrange - opening the create route modal rebuilds every party select on the page, without a change event
            const {save} = activateTab();
            choose('edit_route_settings_modal', '.classselect', ['3', '1', '3', '0', '2']);
            document.querySelectorAll('select.classselect').forEach((select) => {
                select.value = '0';
            });

            // Act
            const data = save();

            // Assert
            expect(data.class).toEqual(['3', '1', '3', '0', '2']);
        });
    });
});
