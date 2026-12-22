// A connected user's color arrives from the server (presence channel and user-color-changed
// payloads) and is written into a <style> element and into the EchoUser that templates render.
// Only #rgb / #rrggbb colors may reach those sinks; anything else is replaced by the fallback.
import {EchoHandler} from '../echo/echohandler.ts';
import {EchoUser} from '../echo/echouser.ts';
import {EchoControls} from './echocontrols.ts';

const $ = require('jquery');

globalThis.$ = $;

const FALLBACK_COLOR = '#000';
const MARKUP_COLOR = 'red;}</style><script>window.injected = true;</script><img src="x">';

describe('EchoControls._applyUserColor', () => {
    let originalGetState;

    function applyUserColorWithRawColor(rawColor) {
        globalThis.getState = () => ({
            getEchoHandler: () => ({getUserColor: () => rawColor}),
        });

        Object.create(EchoControls.prototype)._applyUserColor({public_key: 'abc123', color: rawColor});

        return document.getElementById('style_echo_user_abc123');
    }

    beforeEach(() => {
        originalGetState = globalThis.getState;
    });

    afterEach(() => {
        globalThis.getState = originalGetState;
        document.head.innerHTML = '';
    });

    it('_applyUserColor_givenNonHexColor_appliesFallbackColor', () => {
        // Arrange
        const rawColor = 'red';

        // Act
        const style = applyUserColorWithRawColor(rawColor);

        // Assert
        expect(style.textContent).toContain(`border: 3px ${FALLBACK_COLOR} solid`);
        expect(style.textContent).toContain(`background-color: ${FALLBACK_COLOR};`);
        expect(style.textContent).not.toContain('red');
    });

    it('_applyUserColor_givenHexColor_appliesThatColor', () => {
        // Arrange
        const rawColor = '#12ab9F';

        // Act
        const style = applyUserColorWithRawColor(rawColor);

        // Assert
        expect(style.textContent).toContain('border: 3px #12ab9F solid');
        expect(style.textContent).toContain('background-color: #12ab9F;');
    });

    it('_applyUserColor_givenMarkupInColor_writesNoMarkupIntoStyle', () => {
        // Arrange
        const rawColor = MARKUP_COLOR;

        // Act
        const style = applyUserColorWithRawColor(rawColor);

        // Assert
        expect(style.children.length).toBe(0);
        expect(style.textContent).not.toContain('<');
        expect(style.textContent).toContain(`background-color: ${FALLBACK_COLOR};`);
        expect(window.injected).toBeUndefined();
    });

    it('_applyUserColor_givenColor_writesStyleAsTextNotHtml', () => {
        // Arrange
        const htmlSpy = vi.spyOn($.fn, 'html');
        const textSpy = vi.spyOn($.fn, 'text');

        // Act
        const style = applyUserColorWithRawColor('#ffffff');

        // Assert
        expect(htmlSpy).not.toHaveBeenCalled();
        expect(textSpy).toHaveBeenCalled();
        expect(style.textContent).toContain('background-color: #ffffff;');
    });
});

describe('EchoHandler.getUserColor', () => {
    function createHandlerWithUserColor(color) {
        const handler = Object.create(EchoHandler.prototype);
        handler._echoUsers = [{getPublicKey: () => 'abc123', getColor: () => color}];

        return handler;
    }

    it('getUserColor_givenNonHexColor_returnsFallbackColor', () => {
        // Arrange
        const handler = createHandlerWithUserColor(MARKUP_COLOR);

        // Act
        const result = handler.getUserColor('abc123');

        // Assert
        expect(result).toBe(FALLBACK_COLOR);
    });

    it('getUserColor_givenUnknownUser_returnsFallbackColor', () => {
        // Arrange
        const handler = createHandlerWithUserColor('#ff0000');

        // Act
        const result = handler.getUserColor('unknown');

        // Assert
        expect(result).toBe(FALLBACK_COLOR);
    });

    it('getUserColor_givenHexColor_returnsThatColor', () => {
        // Arrange
        const handler = createHandlerWithUserColor('#ff0000');

        // Act
        const result = handler.getUserColor('abc123');

        // Assert
        expect(result).toBe('#ff0000');
    });
});

describe('EchoUser color', () => {
    let originalGetState;

    function createEchoUser(color) {
        const map = {
            mapObjectGroupManager: {
                getUserMousePositionMapObjectGroup: () => ({createNewUserMousePosition: () => ({})}),
            },
        };

        return new EchoUser(map, {public_key: 'abc123', name: 'Wotuu', initials: 'WW', color: color});
    }

    beforeEach(() => {
        originalGetState = globalThis.getState;
        globalThis.getState = () => ({getUser: () => ({public_key: 'self'})});
    });

    afterEach(() => {
        globalThis.getState = originalGetState;
    });

    it('constructor_givenNonHexColor_storesFallbackColor', () => {
        // Arrange
        const color = MARKUP_COLOR;

        // Act
        const echoUser = createEchoUser(color);

        // Assert
        expect(echoUser.getColor()).toBe(FALLBACK_COLOR);
        expect(echoUser.color).toBe(FALLBACK_COLOR);
    });

    it('constructor_givenHexColor_storesThatColor', () => {
        // Arrange
        const color = '#abc';

        // Act
        const echoUser = createEchoUser(color);

        // Assert
        expect(echoUser.getColor()).toBe('#abc');
    });

    it('setColor_givenNonHexColor_storesFallbackColor', () => {
        // Arrange
        const echoUser = createEchoUser('#abcdef');

        // Act
        echoUser.setColor('url(https://example.com/x.png)');

        // Assert
        expect(echoUser.getColor()).toBe(FALLBACK_COLOR);
    });
});

describe('EchoControls._removeUser', () => {
    let originalGetState;
    let originalHandlebars;

    beforeEach(() => {
        originalGetState = globalThis.getState;
        originalHandlebars = globalThis.Handlebars;
    });

    afterEach(() => {
        globalThis.getState = originalGetState;
        globalThis.Handlebars = originalHandlebars;
        document.body.innerHTML = '';
    });

    it('_removeUser_givenAUserInTheOverflowMenu_showsThatUserInstead', () => {
        // Arrange
        document.body.innerHTML = '<div id="route_echo_container"><li class="echo_user_alice"></li></div>';
        globalThis.Handlebars = {templates: {
            map_controls_route_echo_connected_users_template: ({users}) => users.map(user => `<li class="echo_user_${user.public_key}"></li>`).join(''),
        }};
        globalThis.getState = () => ({
            getDungeonMap: () => ({options: {edit: false}}),
            getEchoCursorsEnabled: () => false,
            getEchoHandler: () => ({getUsers: () => [{public_key: 'bob'}]}),
            isMapAdmin: () => false,
            getMapContext: () => ({getType: () => 'livesession'}),
        });
        globalThis.refreshTooltips = () => {
        };
        globalThis.isUserAdmin = false;
        globalThis.csrfToken = 'csrf';

        // Act
        Object.create(EchoControls.prototype)._removeUser({public_key: 'alice'});

        // Assert
        expect(document.querySelectorAll('.echo_user_alice')).toHaveLength(0);
        expect(document.querySelectorAll('.echo_user_bob')).toHaveLength(1);
    });
});
