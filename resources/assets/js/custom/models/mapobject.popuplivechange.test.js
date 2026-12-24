import {readFileSync} from 'node:fs';
import {createRequire} from 'node:module';
import path from 'node:path';

import jQuery from 'jquery';
import lodash from 'lodash';

import {Attribute} from './attribute.ts';
import {MapObject} from './mapobject.ts';

// Another user changes or deletes a map object while this user has its popup open. Leaflet, the popup's templates and
// the way a change is loaded are the real ones.

const require = createRequire(import.meta.url);
const L = require('leaflet');
const Handlebars = require('handlebars').create();

const ORIGINAL = {color: '#ff0000', weight: 3, comment: 'old', permanent_tooltip: false};
const CHANGED = {color: '#00ff00', weight: 5, comment: 'theirs', permanent_tooltip: true};

const globalNames = ['$', '_', 'Handlebars', 'Pickr', 'refreshSelectPickers', 'getState', 'Cookies', 'isUserAdmin', 'csrfToken'];
const originalGlobals = Object.fromEntries(globalNames.map((name) => [name, globalThis[name]]));

/** @type {L.Map} */
let leafletMap;
/** @type {{setColor: Function, applyColor: Function}} */
let pickr;

beforeEach(() => {
    globalThis.$ = jQuery;
    globalThis._ = lodash;
    globalThis.refreshSelectPickers = vi.fn();
    globalThis.getState = () => ({isMapAdmin: () => false});
    globalThis.isUserAdmin = false;
    globalThis.csrfToken = 'token';
    globalThis.Cookies = {get: () => undefined, set: vi.fn()};
    pickr = {
        on: () => pickr,
        setColor: vi.fn(),
        applyColor: vi.fn(),
        destroyAndRemove: vi.fn(),
    };
    globalThis.Pickr = {create: () => pickr};

    Handlebars.registerHelper('select', function (value, options) {
        const $select = jQuery('<select>').html(options.fn(this));
        $select.find(`[value="${value}"]`).attr('selected', 'selected');

        return $select.html();
    });
    Handlebars.registerHelper('ifCond', function (left, operator, right, options) {
        return left === right ? options.fn(this) : options.inverse(this);
    });
    Handlebars.registerHelper('t', (key) => key);
    globalThis.Handlebars = {
        templates: Object.fromEntries(['', '_type_bool', '_type_color', '_type_select', '_type_textarea'].map((type) => {
            const name = `map_popup${type}_template`;

            return [name, Handlebars.compile(readFileSync(path.join(import.meta.dirname, `../../handlebars/${name}.handlebars`), 'utf8'))];
        })),
    };

    document.body.innerHTML = '<div id="map"></div>';
    leafletMap = L.map('map', {center: [0, 0], zoom: 1, fadeAnimation: false});
});

afterEach(() => {
    leafletMap.remove();
    document.body.innerHTML = '';
    Object.assign(globalThis, originalGlobals);
});

/** @returns {MapObject} A map object with a nested color and weight as a line has, and a comment and a switch as an icon has */
function createMapObject() {
    const mapObject = Object.create(MapObject.prototype);
    const attributes = [
        new Attribute({
            name: 'polyline',
            type: 'object',
            attributes: [
                new Attribute({name: 'color', type: 'color'}),
                new Attribute({name: 'weight', type: 'select', show_default: false, values: [3, 4, 5].map((id) => ({id, name: id}))}),
            ],
        }),
        new Attribute({name: 'comment', type: 'textarea'}),
        new Attribute({name: 'permanent_tooltip', type: 'bool'}),
    ];
    Object.assign(mapObject, {
        id: 7,
        map: {options: {edit: true}, leafletMap},
        options: {name: 'brushline'},
        layer: L.marker([0, 0]).addTo(leafletMap),
        signal: vi.fn(),
        save: vi.fn(),
        bindTooltip: vi.fn(),
        isEditable: () => true,
        _getAttributes: () => attributes,
    });
    receiveChange(mapObject, ORIGINAL);

    return mapObject;
}

/** Loads a change by another user, as MapObjectGroup.loadMapObject() does. */
function receiveChange(mapObject, {color, weight, comment, permanent_tooltip}) {
    mapObject.loadRemoteMapObject({polyline: {color, weight}, comment, permanent_tooltip});
    mapObject.setSynced(true);
}

/** @returns {HTMLInputElement} */
function field(name) {
    return document.getElementById(`map_brushline_edit_popup_${name}_7`);
}

function popupValues() {
    return {
        color: field('color').value,
        weight: Number(field('weight').value),
        comment: field('comment').value,
        permanent_tooltip: field('permanent_tooltip').checked,
    };
}

/** @returns {Object} What Submit left in the map object, which is what it saves */
function submit(mapObject) {
    document.getElementById('map_brushline_edit_popup_submit_7').click();
    expect(mapObject.save).toHaveBeenCalledTimes(1);

    return {...mapObject.polyline, comment: mapObject.comment, permanent_tooltip: Boolean(mapObject.permanent_tooltip)};
}

const enteredValues = [
    ['color', () => (field('color').value = '#0000ff'), '#0000ff'],
    ['weight', () => (field('weight').value = '4'), 4],
    ['comment', () => (field('comment').value = 'mine'), 'mine'],
];

describe('MapObject popup that is open while another user changes the map object', () => {
    it('receiveChange_givenNothingWasTouched_showsAndSavesTheOtherUsersValues', () => {
        // Arrange
        const mapObject = createMapObject();
        mapObject.layer.openPopup();
        expect(popupValues()).toEqual(ORIGINAL);

        // Act
        receiveChange(mapObject, CHANGED);

        // Assert
        expect(popupValues()).toEqual(CHANGED);
        expect(submit(mapObject)).toEqual(CHANGED);
    });

    it.each(enteredValues)('receiveChange_givenTheUserEntered_%s_keepsOnlyThatField', (name, enter, entered) => {
        // Arrange
        const mapObject = createMapObject();
        mapObject.layer.openPopup();
        enter();

        // Act
        receiveChange(mapObject, CHANGED);

        // Assert
        expect(popupValues()).toEqual({...CHANGED, [name]: entered});
        expect(submit(mapObject)).toEqual({...CHANGED, [name]: entered});
    });

    it('receiveChange_givenTheUserSwitchedACheckbox_keepsOnlyThatField', () => {
        // Arrange
        const mapObject = createMapObject();
        mapObject.layer.openPopup();
        field('permanent_tooltip').checked = true;

        // Act
        receiveChange(mapObject, {...CHANGED, permanent_tooltip: false});

        // Assert
        expect(submit(mapObject)).toEqual(CHANGED);
    });

    it('receiveChange_givenTheUserEnteredTheOldValueAgainAfterAChange_keepsWhatTheUserEntered', () => {
        // Arrange
        const mapObject = createMapObject();
        mapObject.layer.openPopup();
        field('comment').value = 'mine';
        receiveChange(mapObject, CHANGED);
        field('comment').value = ORIGINAL.comment;

        // Act
        receiveChange(mapObject, CHANGED);

        // Assert
        expect(popupValues()).toEqual({...CHANGED, comment: ORIGINAL.comment});
    });

    it('receiveChange_givenAnotherColor_showsItInThePickerWithoutAPick', () => {
        // Arrange
        const mapObject = createMapObject();
        mapObject.layer.openPopup();

        // Act
        receiveChange(mapObject, CHANGED);

        // Assert
        expect(pickr.setColor.mock.calls).toEqual([[CHANGED.color, true]]);
        expect(pickr.applyColor.mock.calls).toEqual([[true]]);
    });

    it('receiveChange_givenThePopupWasOpenedFromALayerThatIsReplaced_staysOpenWithWhatTheUserEntered', () => {
        // Arrange: such as the arrow heads of a line
        const mapObject = createMapObject();
        const decorator = L.marker([0, 0]).addTo(leafletMap);
        mapObject._assignPopup(decorator);
        decorator.openPopup();
        field('comment').value = 'mine';

        // Act
        decorator.remove();
        receiveChange(mapObject, CHANGED);

        // Assert
        expect(field('comment')).not.toBeNull();
        expect(popupValues()).toEqual({...CHANGED, comment: 'mine'});
    });

    it('closePopup_givenItWasOpenedFromAnotherLayer_canBeOpenedFromThatLayerAgain', () => {
        // Arrange
        const mapObject = createMapObject();
        const decorator = L.marker([0, 0]).addTo(leafletMap);
        mapObject._assignPopup(decorator);
        decorator.openPopup();
        leafletMap.closePopup();
        expect(field('comment')).toBeNull();

        // Act
        decorator.openPopup();

        // Assert
        expect(field('comment')).not.toBeNull();
        expect(popupValues()).toEqual(ORIGINAL);
    });

    it('openPopup_givenAChangeWhileItWasOpenBefore_showsTheCurrentValues', () => {
        // Arrange
        const mapObject = createMapObject();
        mapObject.layer.openPopup();
        field('comment').value = 'mine';
        receiveChange(mapObject, CHANGED);
        leafletMap.closePopup();

        // Act
        mapObject.layer.openPopup();

        // Assert
        expect(popupValues()).toEqual(CHANGED);
    });

    it('openPopup_givenItWasRenderedBeforeEveryValueWasLoaded_showsAndSavesTheCurrentValues', () => {
        // Arrange: such as the animated layer of a line, which is made before the weight of the line is loaded
        const mapObject = createMapObject();
        const animatedLayer = L.marker([0, 0]).addTo(leafletMap);
        mapObject.polyline.weight = undefined;
        mapObject._assignPopup(animatedLayer);
        mapObject.polyline.weight = CHANGED.weight;

        // Act
        animatedLayer.openPopup();

        // Assert
        expect(popupValues()).toEqual({...ORIGINAL, weight: CHANGED.weight});
        expect(submit(mapObject)).toEqual({...ORIGINAL, weight: CHANGED.weight});
    });

    it('removeLayer_givenAChangeWhileThePopupWasOpen_closesThePopup', () => {
        // Arrange
        const mapObject = createMapObject();
        mapObject.layer.openPopup();
        receiveChange(mapObject, CHANGED);
        expect(field('comment')).not.toBeNull();

        // Act: as when the user goes to another floor
        mapObject.layer.remove();

        // Assert
        expect(field('comment')).toBeNull();
    });

    it('localDelete_givenThePopupIsOpen_closesThePopup', () => {
        // Arrange
        const mapObject = createMapObject();
        mapObject.layer.openPopup();
        receiveChange(mapObject, CHANGED);
        expect(field('comment')).not.toBeNull();

        // Act
        mapObject.localDelete();

        // Assert
        expect(field('comment')).toBeNull();
    });
});
