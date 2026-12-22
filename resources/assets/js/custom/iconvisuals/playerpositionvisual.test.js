import {c} from '../constants.ts';
import {PlayerPositionVisual} from './playerpositionvisual.ts';

// ---------------------------------------------------------------------------
// PlayerPositionVisual draws a live session player's marker and moves it. Handlebars is a recording stand-in, the
// owner is a hand-rolled fake.
// ---------------------------------------------------------------------------

global.Handlebars = {templates: {map_player_position_visual_template: (data) => data}};

let originalGetState;
let originalMaxNativeZoom;

beforeEach(() => {
    originalGetState = global.getState;
    originalMaxNativeZoom = c.map.leafletSettings.maxNativeZoom;
    c.map.leafletSettings.maxNativeZoom = 5;
    global.getState = () => ({getMapZoomLevel: () => 3});
    vi.spyOn(c.map.mapicon, 'calculateSize').mockImplementation((value) => value * 2);
});

afterEach(() => {
    global.getState = originalGetState;
    c.map.leafletSettings.maxNativeZoom = originalMaxNativeZoom;
});

/**
 * @param {Object} ownerOverrides
 * @returns {{visual: PlayerPositionVisual, layer: Object}}
 */
function buildVisual(ownerOverrides = {}) {
    const layer = {setIcon: vi.fn(), setLatLng: vi.fn()};
    const owner = Object.assign({
        character_name: 'wotuu',
        specialization_icon_url: 'https://assets/spec.png',
        getVisualLayer: () => layer,
    }, ownerOverrides);

    return {visual: new PlayerPositionVisual(null, owner), layer};
}

describe('PlayerPositionVisual.createIcon', () => {
    it('createIcon_givenAPlayer_drawsTheirInitialsAndSpecializationAtTheScaledSize', () => {
        // Arrange
        const {visual} = buildVisual();

        // Act
        const icon = visual.createIcon();

        // Assert
        expect(icon.options).toEqual({
            html: {
                character_name: 'wotuu',
                initials: 'WO',
                specialization_icon_url: 'https://assets/spec.png',
                width: 64,
                height: 64,
                textWidth: 44,
            },
            iconSize: [64, 64],
            iconAnchor: [32, 32],
            tooltipAnchor: [0, -32],
            popupAnchor: [0, -32],
            className: 'player_position',
        });
    });

    it('createIcon_givenNoCharacterName_drawsAQuestionMark', () => {
        // Arrange
        const {visual} = buildVisual({character_name: null, specialization_icon_url: undefined});

        // Act
        const html = visual.createIcon().options.html;

        // Assert
        expect(html.character_name).toBe('');
        expect(html.initials).toBe('?');
        expect(html.specialization_icon_url).toBeNull();
    });

    it('createIcon_givenAOneLetterCharacterName_drawsThatLetter', () => {
        // Arrange
        const {visual} = buildVisual({character_name: 'x'});

        // Act
        const html = visual.createIcon().options.html;

        // Assert
        expect(html.initials).toBe('X');
    });
});

describe('PlayerPositionVisual.refresh', () => {
    it('refresh_givenALayer_setsTheIcon', () => {
        // Arrange
        const {visual, layer} = buildVisual();

        // Act
        visual.refresh();

        // Assert
        expect(layer.setIcon).toHaveBeenCalledTimes(1);
        expect(layer.setIcon.mock.calls[0][0].options.className).toBe('player_position');
    });

    it('refresh_givenNoLayer_drawsNothing', () => {
        // Arrange
        const {visual} = buildVisual({getVisualLayer: () => null});

        // Act + Assert
        expect(() => visual.refresh()).not.toThrow();
    });
});

describe('PlayerPositionVisual.setLatLng', () => {
    it('setLatLng_givenAPosition_movesTheMarkerThere', () => {
        // Arrange
        const {visual, layer} = buildVisual();

        // Act
        visual.setLatLng(1.5, -2.5);

        // Assert
        expect(layer.setLatLng).toHaveBeenCalledWith({lat: 1.5, lng: -2.5});
    });
});
