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
});
