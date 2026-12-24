import jQuery from 'jquery';

import {c} from '../constants.ts';
import {Attribute} from './attribute.ts';
import {MapObject} from './mapobject.ts';

// ---------------------------------------------------------------------------
// The colour pickers in the popup of a map object. A pick only lands in the popup's hidden input;
// the map object keeps its own colour until the popup is submitted.
// ---------------------------------------------------------------------------

const ORIGINAL_COLOR = '#8d14c5';
const OTHER_COLOR = '#112233';

const original$ = globalThis.$;
const originalPickr = globalThis.Pickr;
const originalRefreshSelectPickers = globalThis.refreshSelectPickers;

/** @type {Object<string, Function>} The save handler of every created picker, by its button selector */
let saveHandlers;

beforeEach(() => {
    saveHandlers = {};
    globalThis.$ = jQuery;
    globalThis.refreshSelectPickers = vi.fn();
    globalThis.Pickr = {
        create: (options) => {
            const {el} = options;

            return {
                on(event, handler) {
                    saveHandlers[el] = handler;

                    return this;
                },
            };
        },
    };
});

afterEach(() => {
    document.body.innerHTML = '';
    globalThis.$ = original$;
    globalThis.Pickr = originalPickr;
    globalThis.refreshSelectPickers = originalRefreshSelectPickers;
});

/**
 * A map object with a colour of its own (as a pull has) and one in a nested object (as a line has), with its popup open.
 *
 * @returns {MapObject}
 */
function openPopup() {
    const mapObject = Object.create(MapObject.prototype);
    const attributes = [
        new Attribute({name: 'color', type: 'color'}),
        new Attribute({
            name: 'polyline',
            type: 'object',
            attributes: [new Attribute({name: 'color_animated', type: 'color'})],
        }),
    ];
    Object.assign(mapObject, {
        id: 7,
        options: {name: 'brushline'},
        color: ORIGINAL_COLOR,
        polyline: {color_animated: ORIGINAL_COLOR},
        signal: vi.fn(),
        save: vi.fn(),
        _getAttributes: () => attributes,
    });

    for (const name of ['color', 'color_animated']) {
        document.body.insertAdjacentHTML('beforeend', `
            <button id="map_brushline_edit_popup_${name}_btn_7"></button>
            <input type="hidden" id="map_brushline_edit_popup_${name}_7" value="${ORIGINAL_COLOR}"/>
        `);
    }

    mapObject._initPopup();

    return mapObject;
}

/**
 * Presses Save in a picker, which hands over the colour as Pickr does: its hex pairs in lowercase.
 *
 * @param {string} name
 * @param {string} color
 */
function pick(name, color) {
    const pairs = color.slice(1).match(/../g);

    saveHandlers[`#map_brushline_edit_popup_${name}_btn_7`]({toHEXA: () => pairs}, {hide: vi.fn()});
}

describe('MapObject popup colour pickers', () => {
    it('popupSubmitClicked_givenAnotherColorPicked_savesThatColor', () => {
        // Arrange
        const mapObject = openPopup();
        pick('color', OTHER_COLOR);
        pick('color_animated', OTHER_COLOR);

        // Act
        mapObject._popupSubmitClicked();

        // Assert
        expect(mapObject.color).toBe(OTHER_COLOR);
        expect(mapObject.polyline.color_animated).toBe(OTHER_COLOR);
        expect(mapObject.save).toHaveBeenCalledTimes(1);
    });

    it('popupSubmitClicked_givenTheOriginalColorPickedAgain_savesTheOriginalColor', () => {
        // Arrange
        const mapObject = openPopup();
        pick('color', OTHER_COLOR);
        pick('color', ORIGINAL_COLOR);

        // Act
        mapObject._popupSubmitClicked();

        // Assert
        expect(mapObject.color).toBe(ORIGINAL_COLOR);
    });

    it('popupSubmitClicked_givenTheOriginalNestedColorPickedAgain_savesTheOriginalColor', () => {
        // Arrange
        const mapObject = openPopup();
        pick('color_animated', OTHER_COLOR);
        pick('color_animated', ORIGINAL_COLOR);

        // Act
        mapObject._popupSubmitClicked();

        // Assert
        expect(mapObject.polyline.color_animated).toBe(ORIGINAL_COLOR);
    });

    it('popupSubmitClicked_givenATranslucentColorPicked_keepsTheOriginalColor', () => {
        // Arrange
        const mapObject = openPopup();
        pick('color', `${OTHER_COLOR}44`);

        // Act
        mapObject._popupSubmitClicked();

        // Assert
        expect(mapObject.color).toBe(ORIGINAL_COLOR);
    });

    it('initPopup_givenTwoPickers_leavesTheSharedOptionsAsTheyWere', () => {
        // Act
        openPopup();

        // Assert
        expect(Object.keys(saveHandlers)).toHaveLength(2);
        expect(c.map.colorPickerDefaultOptions).not.toHaveProperty('el');
        expect(c.map.colorPickerDefaultOptions).not.toHaveProperty('default');
    });
});
