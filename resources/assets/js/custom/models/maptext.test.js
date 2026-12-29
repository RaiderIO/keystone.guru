import {readFileSync} from 'node:fs';
import {createMapTextContext, installMapTextEditorTemplate} from '../../test/fixtures/mapTextContext.js';
import {MAP_TEXT_PANE} from '../constants.ts';
import {MapObject} from './mapobject.ts';
import {MapText} from './maptext.ts';
import {createMapTextLabel} from './maptextlabel.ts';

const jQuery = require('jquery');
const Handlebars = require('handlebars');

/**
 * A text without its constructor, which wants a real map.
 */
function buildMapText(properties = {}) {
    const mapText = Object.create(MapText.prototype);

    return Object.assign(mapText, {
        id: 5,
        options: {name: 'map_text'},
        text: 'Wait here',
        color: '#ffffff',
        font_size: 12,
        align: 'left',
        background: false,
        rotation: null,
        _label: createMapTextLabel(),
        _isJustPlaced: false,
        font_scale: 1,
        setSynced: () => {},
    }, properties);
}

/** Replaces the whole text in the editor of the popup, as if it was typed */
function typeText(text) {
    const field = document.querySelector('.map_text_editor_field');
    field.textContent = text;
    field.dispatchEvent(new Event('input', {bubbles: true}));
}

describe('MapText', () => {
    afterEach(() => {
        vi.restoreAllMocks();
        document.body.innerHTML = '';
    });

    it('onLayerInit_givenALayer_showsTheTextOnIt', () => {
        // Arrange
        const mapText = buildMapText({layer: L.marker([0, 0])});

        // Act
        mapText.onLayerInit();

        // Assert
        expect(mapText.layer.options.icon.createIcon().textContent).toBe('Wait here');
    });

    it.each([[-1, 1], [5, 0]])('save_givenTheTextHasId%i_opensThePopupAfterwards%iTimes', (id, expectedTimes) => {
        // Arrange
        vi.spyOn(MapObject.prototype, 'save').mockImplementation(() => {});
        const mapText = buildMapText({id, layer: {openPopup: vi.fn()}});

        // Act
        mapText.save();
        mapText.onSaveSuccess({});
        mapText.onSaveSuccess({});

        // Assert
        expect(mapText.layer.openPopup).toHaveBeenCalledTimes(expectedTimes);
    });

    describe('popup', () => {
        const originalJQuery = globalThis.$;
        const originalGetState = globalThis.getState;
        let mapText;

        afterEach(() => {
            globalThis.$ = originalJQuery;
            globalThis.getState = originalGetState;
        });

        beforeEach(() => {
            globalThis.$ = jQuery;
            globalThis.getState = () => ({getMapContext: createMapTextContext});
            installMapTextEditorTemplate();
            vi.spyOn(MapObject.prototype, '_initPopup').mockImplementation(() => {});
            document.body.innerHTML = `<div class="leaflet-popup-content">
                <textarea id="map_map_text_edit_popup_text_5">Wait here</textarea>
                <input id="map_map_text_edit_popup_color_5" value="#ff0000"></div>`;
            mapText = buildMapText({layer: L.marker([0, 0])});
            mapText._getAttributes = () => [{name: 'text', type: 'textarea', isEditable: () => true}, {name: 'color', type: 'color', isEditable: () => true}, {name: 'lat', isEditable: () => false}];
            mapText._refreshLabel();
        });

        it('initPopup_givenTheUserTypes_previewsTheTextUntilThePopupCloses', () => {
            // Arrange
            mapText._initPopup();

            // Act
            typeText('Typed <b>text</b>');
            const preview = mapText._label.textContent;
            mapText.layer.fire('popupclose');

            // Assert
            expect(preview).toBe('Typed <b>text</b>');
            expect(mapText._label.textContent).toBe('Wait here');
        });

        it('initPopup_givenAPickedColor_previewsIt', () => {
            // Arrange
            const listeners = {};
            const color = {name: 'color', type: 'color', isEditable: () => true, _pickr: {on: (event, listener) => {
                listeners[event] = listener;
            }}};
            mapText._getAttributes = () => [{name: 'text', type: 'textarea', isEditable: () => true}, color];
            mapText._initPopup();

            // Act
            document.querySelector('#map_map_text_edit_popup_color_5').value = '#00ff00';
            listeners.save?.();

            // Assert
            expect(mapText._label.style.color).toBe('rgb(0, 255, 0)');
        });

        it('initPopup_givenAFontScale_previewsTheTextAtThatScale', () => {
            // Arrange
            document.querySelector('.leaflet-popup-content').insertAdjacentHTML('beforeend', '<input id="map_map_text_edit_popup_font_size_5" value="24">');
            mapText._getAttributes = () => ['text', 'color', 'font_size'].map((name) => ({name, type: 'text', isEditable: () => true}));
            mapText.font_scale = 2;
            mapText._initPopup();

            // Act
            typeText('Bigger');

            // Assert
            expect(mapText._label.style.fontSize).toBe('48px');
        });

        it('popupTextarea_givenMarkup_keepsItLiteral', () => {
            // Arrange
            const text = '</textarea><img src=x onerror="alert(1)"> <-- left';
            const template = Handlebars.compile(readFileSync('resources/assets/js/handlebars/map_popup_type_textarea_template.handlebars', 'utf8'));
            const container = document.createElement('div');

            // Act
            container.innerHTML = template({value: text});

            // Assert
            expect(container.querySelector('textarea').value).toBe(text);
            expect(container.querySelector('img')).toBeNull();
        });

        it.each([[true], [false]])('initPopup_givenJustPlaced%s_onlyThenSelectsThePlaceholder', (isJustPlaced) => {
            // Arrange
            mapText._isJustPlaced = isJustPlaced;

            // Act
            mapText._initPopup();

            // Assert
            expect(document.activeElement === document.querySelector('.map_text_editor_field')).toBe(isJustPlaced);
            expect(document.getSelection().toString()).toBe(isJustPlaced ? 'Wait here' : '');
        });

        it('initPopup_givenThePopupOpensAgain_editsTheTextOnce', () => {
            // Arrange
            mapText._initPopup();
            mapText.layer.fire('popupclose');
            document.querySelector('.map_text_editor').remove();

            // Act
            mapText._initPopup();
            typeText('Again');

            // Assert
            expect(document.querySelectorAll('.map_text_editor')).toHaveLength(1);
            expect(mapText._label.textContent).toBe('Again');
        });

        it('readPopupValue_givenMarkupATextareaWouldChange_returnsItToTheLetter', () => {
            // Arrange
            mapText.text = '\n|cFF3030ffred\r\n{foo}';
            mapText._initPopup();

            // Act
            const text = mapText._readPopupValue({name: 'text', type: 'textarea'}, 5);

            // Assert
            expect(text).toBe('\n|cFF3030ffred\r\n{foo}');
        });

        it.each([
            [false, '{tank} left', '{tank} left'],
            [true, '{tank} left', 'Being typed'],
        ])('refreshOpenPopup_givenSomebodyElseSavesAndTheUserTyped%s_keepsWhatTheUserTyped', (hasTyped, remoteText, expected) => {
            // Arrange
            const attribute = {name: 'text', type: 'textarea', isEditable: () => true};
            const originalLodash = globalThis._;
            const originalRefreshSelectPickers = globalThis.refreshSelectPickers;
            globalThis._ = require('lodash');
            globalThis.refreshSelectPickers = () => {};
            mapText._initPopup();
            mapText._openPopup = {popup: {}, untouchedValues: {text: mapText._readPopupValue(attribute, 5)}};
            mapText._getPopupHtml = () => {
                const textarea = document.createElement('textarea');
                textarea.id = 'map_map_text_edit_popup_text_5';
                textarea.textContent = mapText.text;

                return `${textarea.outerHTML}<input id="map_map_text_edit_popup_color_5" value="#ff0000">`;
            };
            if (hasTyped) {
                typeText('Being typed');
            }

            // Act
            mapText.text = remoteText;
            mapText._refreshOpenPopup();
            globalThis._ = originalLodash;
            globalThis.refreshSelectPickers = originalRefreshSelectPickers;

            // Assert
            expect(mapText._readPopupValue(attribute, 5)).toBe(expected);
            expect(document.querySelector('.map_text_editor_field img') === null).toBe(hasTyped);
        });
    });

    describe('on a map', () => {
        const originalGetState = globalThis.getState;
        const originalJQuery = globalThis.$;
        const originalAjax = jQuery.ajax;
        const originalErrorFn = globalThis.defaultAjaxErrorFn;
        const SAVED = {id: 5, floor_id: 1, text: 'Wait here', color: '#ffffff', font_size: 12, font_scale: 1, align: 'left', background: 0, rotation: 15, lat: -1, lng: 2};
        let requests;
        let mapText;

        beforeEach(() => {
            requests = [];
            globalThis.$ = jQuery;
            jQuery.ajax = (options) => requests.push(options);
            globalThis.defaultAjaxErrorFn = vi.fn();
            globalThis.getState = () => ({
                getCurrentFloor: () => ({id: 1}),
                getMapContext: createMapTextContext,
                isMapAdmin: () => false,
            });
            vi.spyOn(MapObject.prototype, '_assignPopup').mockImplementation(() => {});
            mapText = new MapText({register: vi.fn(), unregister: vi.fn(), options: {}, leafletMap: {closePopup: vi.fn()}}, L.marker([-1, 2]));
            mapText.loadRemoteMapObject(SAVED);
        });

        afterEach(() => {
            globalThis.getState = originalGetState;
            globalThis.defaultAjaxErrorFn = originalErrorFn;
            jQuery.ajax = originalAjax;
            globalThis.$ = originalJQuery;
        });

        const refuse = (request) => {
            request.error({responseJSON: {message: 'Invalid'}}, 'error', '');
            request.complete();
        };
        const accept = (request, json) => {
            request.success(json);
            request.complete();
        };

        it('objectChanged_givenAnotherText_showsIt', () => {
            // Arrange
            mapText.text = 'Go left';

            // Act
            mapText.signal(MapObject.SIGNALS.OBJECT_CHANGED);

            // Assert
            expect(mapText._label.textContent).toBe('Go left');
        });

        it('objectChanged_givenAnOpenPopup_showsWhatIsEnteredUntilItCloses', () => {
            // Arrange
            installMapTextEditorTemplate();
            document.body.innerHTML = '<div class="leaflet-popup-content"><textarea id="map_map_text_edit_popup_text_5"></textarea><input id="map_map_text_edit_popup_color_5" value="#ff0000"></div>';
            mapText._getAttributes = () => [{name: 'text', type: 'textarea', isEditable: () => true}, {name: 'color', type: 'color', isEditable: () => true}];
            vi.spyOn(MapObject.prototype, '_initPopup').mockImplementation(() => {});
            mapText._initPopup();
            typeText('Being typed');
            mapText._openPopup = {};
            mapText.text = 'Go left';

            // Act
            mapText.signal(MapObject.SIGNALS.OBJECT_CHANGED);
            const preview = mapText._label.textContent;
            mapText.layer.fire('popupclose');

            // Assert
            expect(preview).toBe('Being typed');
            expect(mapText._label.textContent).toBe('Go left');
        });

        it('toString_givenMarkup_leavesOutItsColors', () => {
            // Arrange
            mapText.text = '|cffff0000red|r {tank}';

            // Act, Assert
            expect(mapText.toString()).toBe('js.map_text (red {tank})');
        });

        it('save_givenADraggedText_sendsItsPositionToItsOwnUrl', () => {
            // Arrange
            mapText.layer.setLatLng([-30, 40]);

            // Act
            mapText.save();

            // Assert
            expect(requests[0]).toMatchObject({type: 'PUT', url: '/ajax/abc/maptext/5'});
            expect(requests[0].data).toMatchObject({lat: -30, lng: 40, text: 'Wait here', floor_id: 1});
            expect(requests[0].data).not.toHaveProperty('font_scale');
        });

        it('save_givenItIsRefused_restoresWhatWasLastSaved', () => {
            // Arrange
            mapText.save();
            accept(requests[0], {...SAVED, text: 'Go left', color: '#ff0000'});
            Object.assign(mapText, {text: '', color: '#00ff00', font_size: 40, align: 'right', background: 1, rotation: 400});

            // Act
            mapText.save();
            refuse(requests[1]);

            // Assert
            expect(requests[1].data).toMatchObject({text: '', rotation: 400});
            expect(mapText).toMatchObject({text: 'Go left', color: '#ff0000', font_size: 12, align: 'left', background: false, rotation: 15});
        });

        it('afterSaving_givenTwoSavesInFlight_callsBackOnceAfterBoth', () => {
            // Arrange
            const callback = vi.fn();
            mapText.save();
            mapText.save();
            mapText.afterSaving(callback);

            // Act
            refuse(requests[0]);
            const callCountAfterOne = callback.mock.calls.length;
            accept(requests[1], SAVED);

            // Assert
            expect(callCountAfterOne).toBe(0);
            expect(callback).toHaveBeenCalledTimes(1);
            expect(mapText.isSaving()).toBe(false);
        });

        it('afterSaving_givenNoSaveInFlight_callsBackAtOnce', () => {
            // Arrange
            const callback = vi.fn();

            // Act
            mapText.afterSaving(callback);

            // Assert
            expect(callback).toHaveBeenCalledTimes(1);
        });
    });
});

describe('L.Draw.MapText', () => {
    it('fireCreatedEvent_givenAPlacedText_createsItInThePaneOfTheTexts', () => {
        // Arrange
        const leafletMap = L.map(document.createElement('div'));
        const onCreated = vi.fn();
        leafletMap.on('draw:created', onCreated);
        const handler = new L.Draw.MapText(leafletMap, {});
        handler._marker = L.marker([-3, 4]);

        // Act
        handler._fireCreatedEvent();

        // Assert
        const {layer, layerType} = onCreated.mock.calls[0][0];
        expect(layerType).toBe('maptext');
        expect(layer.options.pane).toBe(MAP_TEXT_PANE);
        expect(layer.getLatLng()).toMatchObject({lat: -3, lng: 4});
    });
});
