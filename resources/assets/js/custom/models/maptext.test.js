import {MapObject} from './mapobject.ts';
import {MapText} from './maptext.ts';
import {createMapTextLabel} from './maptextlabel.ts';

const jQuery = require('jquery');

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
        setSynced: () => {},
    }, properties);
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
        let mapText;
        let textarea;

        afterEach(() => {
            globalThis.$ = originalJQuery;
        });

        beforeEach(() => {
            globalThis.$ = jQuery;
            vi.spyOn(MapObject.prototype, '_initPopup').mockImplementation(() => {});
            document.body.innerHTML = `<div class="leaflet-popup-content">
                <textarea id="map_map_text_edit_popup_text_5">Wait here</textarea>
                <input id="map_map_text_edit_popup_color_5" value="#ff0000"></div>`;
            textarea = document.querySelector('textarea');
            mapText = buildMapText({layer: L.marker([0, 0])});
            mapText._getAttributes = () => [{name: 'text', type: 'textarea', isEditable: () => true}, {name: 'color', type: 'color', isEditable: () => true}, {name: 'lat', isEditable: () => false}];
            mapText._refreshLabel();
        });

        it('initPopup_givenTheUserTypes_previewsTheTextUntilThePopupCloses', () => {
            // Arrange
            mapText._initPopup();

            // Act
            textarea.value = 'Typed <b>text</b>';
            $(textarea).trigger('input');
            const preview = mapText._label.textContent;
            mapText.layer.fire('popupclose');

            // Assert
            expect(preview).toBe('Typed <b>text</b>');
            expect(mapText._label.textContent).toBe('Wait here');
        });

        it.each([[true], [false]])('initPopup_givenJustPlaced%s_onlyThenSelectsThePlaceholder', (isJustPlaced) => {
            // Arrange
            mapText._isJustPlaced = isJustPlaced;

            // Act
            mapText._initPopup();

            // Assert
            expect(document.activeElement === textarea).toBe(isJustPlaced);
            expect(textarea.maxLength).toBe(2000);
        });
    });
});
