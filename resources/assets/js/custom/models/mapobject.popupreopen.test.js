import {createRequire} from 'node:module';

import jQuery from 'jquery';

import {Attribute} from './attribute.ts';
import {MapObject} from './mapobject.ts';

// Leaflet itself: which popup is on the page, and for how long, is what goes wrong
const L = createRequire(import.meta.url)('leaflet');

const originalGlobals = {
    $: globalThis.$,
    refreshSelectPickers: globalThis.refreshSelectPickers,
};

/** @type {L.Map} */
let leafletMap;

beforeEach(() => {
    globalThis.$ = jQuery;
    globalThis.refreshSelectPickers = vi.fn();
    document.body.innerHTML = '<div id="map"></div>';
    leafletMap = L.map('map', {center: [0, 0], zoom: 1});
    // jsdom has no CSS transitions, so Leaflet turns this off by itself; a closed popup then leaves at once
    leafletMap._fadeAnimated = true;
});

afterEach(() => {
    leafletMap.remove();
    document.body.innerHTML = '';
    Object.assign(globalThis, originalGlobals);
});

/** @returns {MapObject} A map object with a popup that holds a weight and a submit button */
function createMapObject() {
    const mapObject = Object.create(MapObject.prototype);
    const attributes = [new Attribute({name: 'weight', type: 'int'})];
    Object.assign(mapObject, {
        id: 7,
        map: {options: {edit: true}, leafletMap},
        options: {name: 'brushline'},
        layer: L.marker([0, 0]).addTo(leafletMap),
        weight: 3,
        signal: vi.fn(),
        save: vi.fn(),
        isEditable: () => true,
        _getAttributes: () => attributes,
        _getPopupHtml: () => `
            <input id="map_brushline_edit_popup_weight_7" value="${mapObject.weight}"/>
            <button id="map_brushline_edit_popup_submit_7"></button>
        `,
    });
    mapObject._assignPopup();

    return mapObject;
}

describe('MapObject popup that replaces another popup of the same map object', () => {
    it('submit_givenTheMapObjectChangedWhileItsPopupWasOpen_savesTheReopenedPopup', () => {
        // Arrange: another user's change binds a new popup, while the one on screen stays
        const mapObject = createMapObject();
        mapObject.layer.openPopup();
        mapObject.weight = 5;
        mapObject._assignPopup();

        // Act
        mapObject.layer.openPopup();
        const popup = mapObject.layer.getPopup().getElement();
        popup.querySelector('input').value = '4';
        popup.querySelector('button').click();

        // Assert
        expect(mapObject.save).toHaveBeenCalledTimes(1);
        expect(mapObject.weight).toBe(4);
    });

    it('submit_givenThePopupWasOpenOnAnotherLayerOfTheMapObject_savesTheOneThatIsOpen', () => {
        // Arrange: the arrow heads of a line are a layer of their own with the same popup
        const mapObject = createMapObject();
        const decorator = L.marker([0, 0]).addTo(leafletMap);
        mapObject._assignPopup(decorator);
        mapObject.layer.openPopup();

        // Act
        decorator.openPopup();
        const popup = decorator.getPopup().getElement();
        popup.querySelector('input').value = '4';
        popup.querySelector('button').click();

        // Assert
        expect(mapObject.save).toHaveBeenCalledTimes(1);
        expect(mapObject.weight).toBe(4);
    });
});
