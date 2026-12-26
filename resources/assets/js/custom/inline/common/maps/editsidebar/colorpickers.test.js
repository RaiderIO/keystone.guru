import Pickr from '@simonwep/pickr';
import jQuery from 'jquery';

import {withPickrDefaultColorFix} from '../../../../../pickr-default-color-fix.ts';
import {c} from '../../../../constants.ts';
import {PullWorkBench} from './pullworkbench.js';
import {SettingsTabMap} from './settingstabmap.ts';
import {SettingsTabPull} from './settingstabpull.ts';

// ---------------------------------------------------------------------------
// The colour pickers of the edit sidebar, on the real Pickr: the pull workbench, the pull gradient
// and the default colour of new lines. They share c.map.colorPickerDefaultOptions.
// ---------------------------------------------------------------------------

const originalGlobals = {
    $: globalThis.$,
    Pickr: globalThis.Pickr,
    Cookies: globalThis.Cookies,
    getState: globalThis.getState,
    Grapick: globalThis.Grapick,
};

/** @type {Object[]} The options every picker was created with */
let createdWith;

/** @type {Object<string, string>} */
let cookies;

beforeEach(() => {
    const FixedPickr = withPickrDefaultColorFix(Pickr);
    createdWith = [];
    cookies = {};
    // jsdom lays nothing out, and Pickr waits for a width before it initialises
    vi.spyOn(HTMLElement.prototype, 'offsetWidth', 'get').mockReturnValue(100);
    globalThis.$ = jQuery;
    globalThis.Cookies = {get: (name) => cookies[name], set: vi.fn()};
    globalThis.Pickr = {
        create: (options) => {
            createdWith.push({...options});

            return FixedPickr.create(options);
        },
    };
});

afterEach(() => {
    document.body.innerHTML = '';
    Object.assign(globalThis, originalGlobals);
});

/**
 * @param {Object} pickr
 * @returns {Promise<Object>} The picker, once it takes colours
 */
function initialised(pickr) {
    return new Promise((resolve) => pickr.on('init', () => setTimeout(() => resolve(pickr))));
}

/** @returns {PullWorkBench} */
function createWorkBench() {
    document.body.insertAdjacentHTML('beforeend', '<button id="map_killzonessidebar_killzone_color"></button>');
    const workBench = new PullWorkBench({});
    workBench.colorPicker = workBench._initColorPicker();

    return workBench;
}

function openGradientPicker() {
    document.body.insertAdjacentHTML('beforeend', `
        <div id="edit_route_freedraw_options_gradient"></div>
        <div id="grapick_color_picker"></div>
    `);
    globalThis.getState = () => ({
        getPullGradientHandlers: () => [],
        getMapContext: () => ({getPullGradientApplyAlways: () => false}),
    });
    globalThis.Grapick = class {
        setColorPicker(createPicker) {
            createPicker({getColor: () => '#ff0000'});
        }

        on() {
        }
    };

    new SettingsTabPull({dungeonroute: {}}).activate();
}

function openDefaultLineColorPicker() {
    document.body.insertAdjacentHTML('beforeend', '<button id="edit_route_freedraw_options_color"></button>');

    const settingsTabMap = new SettingsTabMap({});
    settingsTabMap.activate();

    return settingsTabMap._colorPicker;
}

describe('PullWorkBench colour picker', () => {
    it.each([
        ['Uppercase', '#AB12CD', '#AB12CD'],
        ['Shorthand', '#abc', '#AABBCC'],
        ['Lowercase', '#ab12cd', '#AB12CD'],
    ])('initColorPickerButton_givenAPullWithColorIn%s_showsItWithoutSavingThePull', async (notation, color, shownColor) => {
        // Arrange
        const workBench = createWorkBench();
        await initialised(workBench.colorPicker);
        workBench.killZone = {id: 5, color, save: vi.fn()};

        // Act
        workBench._initColorPickerButton();

        // Assert
        expect(workBench.colorPicker.getSelectedColor().toHEXA().toString()).toBe(shownColor);
        expect(workBench.killZone.save).not.toHaveBeenCalled();
        expect(workBench.killZone.color).toBe(color);
    });

    it('save_givenAnotherColor_savesThePull', async () => {
        // Arrange
        const workBench = createWorkBench();
        await initialised(workBench.colorPicker);
        workBench.killZone = {id: 5, color: '#AB12CD', save: vi.fn()};
        workBench._initColorPickerButton();
        workBench.colorPicker.setColor('#112233', true);

        // Act
        workBench.colorPicker.applyColor();

        // Assert
        expect(workBench.killZone.save).toHaveBeenCalledTimes(1);
        expect(workBench.killZone.color).toBe('#112233');
    });
});

describe('Transparency in the colour pickers', () => {
    it('create_givenTheSharedOptions_offersNoTransparency', async () => {
        // Arrange
        const pickr = await initialised(createWorkBench().colorPicker);
        const isOpaqueAccepted = pickr.setColor('#112233', true);

        // Act
        const isTranslucentAccepted = pickr.setColor('#44556680', true);

        // Assert
        expect(isOpaqueAccepted).toBe(true);
        expect(isTranslucentAccepted).toBe(false);
        expect(pickr.getColor().toHEXA().toString()).toBe('#112233');
        expect(pickr.getRoot().palette.palette.parentElement.hidden).toBe(false);
        expect(pickr.getRoot().opacity.slider.parentElement.hidden).toBe(true);
    });

    it('activate_givenATranslucentDefaultLineColorInTheCookie_opensOnItsOpaqueColor', async () => {
        // Arrange
        cookies.polyline_default_color = '#abcdef80';

        // Act
        const pickr = await initialised(openDefaultLineColorPicker());

        // Assert
        expect(pickr.getSelectedColor().toHEXA().toString()).toBe('#ABCDEF');
    });
});

describe('The shared colour picker options', () => {
    it.each([
        ['ThePullWorkbench', createWorkBench],
        ['ThePullGradient', openGradientPicker],
    ])('create_givenAPickerOf%s_leavesTheNextPickerItsOwnDefaultColor', (name, createPicker) => {
        // Arrange
        const sharedOptions = structuredClone(c.map.colorPickerDefaultOptions);

        // Act
        createPicker();
        openDefaultLineColorPicker();

        // Assert
        expect(createdWith).toHaveLength(2);
        expect(createdWith[0].default).toBeDefined();
        expect(createdWith[1].default).toBeUndefined();
        expect(c.map.colorPickerDefaultOptions).toEqual(sharedOptions);
    });
});
