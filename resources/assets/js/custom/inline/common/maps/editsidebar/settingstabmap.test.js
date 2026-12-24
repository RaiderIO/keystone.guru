// A real jQuery over a jsdom body stands in for the settings modal.
import {c} from '../../../../constants.ts';
import {SettingsTabMap} from './settingstabmap.ts';

describe('SettingsTabMap line width', () => {
    const originalCookies = globalThis.Cookies;
    const originalGetState = globalThis.getState;
    const originalJQuery = globalThis.$;
    let cookies;
    let refreshPather;

    beforeEach(() => {
        cookies = {};
        refreshPather = vi.fn();
        globalThis.$ = require('jquery');
        globalThis.Cookies = {get: (name) => cookies[name], set: (name, value) => (cookies[name] = value)};
        globalThis.getState = () => ({getDungeonMap: () => ({refreshPather})});
        document.body.innerHTML = `<select id="edit_route_freedraw_options_weight">
            ${[1, 2, 3, 4, 5].map((weight) => `<option value="${weight}">${weight}</option>`).join('')}
        </select>`;
    });

    afterEach(() => {
        globalThis.$ = originalJQuery;
        globalThis.Cookies = originalCookies;
        globalThis.getState = originalGetState;
        document.body.innerHTML = '';
    });

    it.each([
        ['0', '1'],
        ['4', '4'],
        [undefined, '3'],
    ])('activate_givenCookie%s_selects%s', (cookie, expected) => {
        // Arrange
        cookies.polyline_default_weight = cookie;

        // Act
        new SettingsTabMap({}).activate();

        // Assert
        expect($('#edit_route_freedraw_options_weight').val()).toBe(expected);
    });

    it('activate_givenAnotherWidthIsChosen_drawsNewLinesWithThatWidth', () => {
        // Arrange
        new SettingsTabMap({}).activate();

        // Act
        $('#edit_route_freedraw_options_weight').val('5').trigger('change');

        // Assert
        expect(c.map.polyline.defaultWeight()).toBe(5);
        expect(refreshPather).toHaveBeenCalledTimes(1);
    });
});
