// ---------------------------------------------------------------------------
// Each theme has a full Bootstrap build in a stylesheet of its own and a page links one of them, so the theme class on
// <html> may only change once the stylesheet of the new theme is there.
// jsdom loads no stylesheets: the tests fire each link's load event themselves.
// ---------------------------------------------------------------------------
import {LayoutsApp} from './app.ts';

globalThis.$ = globalThis.jQuery = require('jquery');

const themeStylesheets = {
    darkly: 'https://assets.test/css/bootstrap-darkly-1.css',
    lux: 'https://assets.test/css/bootstrap-lux-1.css',
    vapor: 'https://assets.test/css/bootstrap-vapor-1.css',
};

/**
 * @returns {string[]}
 */
function stylesheets() {
    return Array.from(document.querySelectorAll('link[rel="stylesheet"]')).map(link => link.href);
}

/**
 * @param {string} theme
 */
function finishLoading(theme) {
    document.querySelector(`link[href="${themeStylesheets[theme]}"]`).dispatchEvent(new Event('load'));
}

describe('LayoutsApp theme switch', () => {
    const sharedStylesheet = 'https://assets.test/css/app-1.css';
    let layoutsApp;

    beforeEach(() => {
        document.documentElement.className = 'theme darkly';
        document.head.innerHTML = `<link id="theme_stylesheet" href="${themeStylesheets.darkly}" rel="stylesheet">`
            + `<link href="${sharedStylesheet}" rel="stylesheet">`;
        document.body.innerHTML = '<nav class="navbar-dark"></nav>';
        layoutsApp = new LayoutsApp('1', 'layouts/app', {guest: false, themeStylesheets});
    });

    test('_switchTheme_givenTheStylesheetIsStillLoading_keepsTheCurrentTheme', () => {
        // Act
        layoutsApp._switchTheme('lux');

        // Assert
        expect(document.documentElement.className).toBe('theme darkly');
        expect(stylesheets()).toEqual([themeStylesheets.darkly, themeStylesheets.lux, sharedStylesheet]);
    });

    test('_switchTheme_givenTheStylesheetLoaded_leavesOnlyTheNewThemeBeforeTheSharedStylesheet', () => {
        // Act
        layoutsApp._switchTheme('lux');
        finishLoading('lux');

        // Assert
        expect(document.documentElement.className).toBe('theme lux');
        expect(document.querySelector('nav').className).toBe('navbar-light');
        expect(stylesheets()).toEqual([themeStylesheets.lux, sharedStylesheet]);
    });

    test('_switchTheme_givenASecondSwitch_replacesTheFirst', () => {
        // Act
        layoutsApp._switchTheme('lux');
        finishLoading('lux');
        layoutsApp._switchTheme('vapor');
        finishLoading('vapor');

        // Assert
        expect(document.documentElement.className).toBe('theme vapor');
        expect(document.querySelector('nav').className).toBe('navbar-dark');
        expect(stylesheets()).toEqual([themeStylesheets.vapor, sharedStylesheet]);
    });

    test.each([
        ['InOrder', ['lux', 'vapor']],
        ['OutOfOrder', ['vapor', 'lux']],
    ])('_switchTheme_givenTwoQuickSwitchesLoading%s_endsOnTheLastPickedTheme', (label, loadOrder) => {
        // Act
        layoutsApp._switchTheme('lux');
        layoutsApp._switchTheme('vapor');
        loadOrder.forEach(finishLoading);

        // Assert
        expect(document.documentElement.className).toBe('theme vapor');
        expect(stylesheets()).toEqual([themeStylesheets.vapor, sharedStylesheet]);
    });
});
