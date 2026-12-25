import {UserMousePositionVisual, LeafletIconUserMousePositionMarker, LeafletIconUserMousePositionUnknown} from './usermousepositionvisual.ts';

// The initials shown for a connected user without an avatar must stay inside the marker circle at
// every zoom level: c.map.mapicon.calculateSize() doubles the marker across the zoom range, so the
// font size has to scale with it rather than by a fixed offset. The real Handlebars template is
// compiled here so the assertions cover the markup as it ships.

const fs = require('fs');
const path = require('path');
const Handlebars = require('handlebars');

// Mirrors the helper registered in bootstrap.ts, limited to the operator the template uses.
Handlebars.registerHelper('ifCond', function (v1, operator, v2, options) {
    return (v1 == v2) === (operator === '==') ? options.fn(this) : options.inverse(this);
});

global.Handlebars = {
    templates: {
        map_user_mouse_position_visual_template: Handlebars.compile(
            fs.readFileSync(
                path.join(__dirname, '../../handlebars/map_user_mouse_position_visual_template.handlebars'),
                'utf8'
            )
        ),
    },
};

let originalGetState;

beforeEach(() => {
    originalGetState = global.getState;
});

afterEach(() => {
    global.getState = originalGetState;
});

function renderAtZoomLevel(zoomLevel, userMousePosition = {}) {
    global.getState = () => ({
        getMapZoomLevel: () => zoomLevel,
    });

    return new UserMousePositionVisual(null, $.extend({
        public_key: 'abcdef',
        initials: 'WW',
        color: '#ff0000',
        avatar_url: null,
    }, userMousePosition)).createIcon();
}

function getFontSize(icon) {
    const match = icon.options.html.match(/font-size: (\d+(?:\.\d+)?)px/);

    return match === null ? null : parseFloat(match[1]);
}

test('createIcon_givenNoAvatar_returnsFontSizeThatFitsTheMarkerAtEveryZoomLevel', () => {
    // Arrange
    const zoomLevels = [0, 1, 2, 3, 4, 5];

    for (const zoomLevel of zoomLevels) {
        // Act
        const icon = renderAtZoomLevel(zoomLevel);

        // Assert - two initials at this font size are narrower than the circle they sit in
        const [width, height] = icon.options.iconSize;
        expect(getFontSize(icon)).toBeLessThanOrEqual(Math.min(width, height) / 2);
        expect(getFontSize(icon)).toBeGreaterThan(0);
    }
});

test('createIcon_givenIncreasingZoomLevel_returnsFontSizeProportionalToTheMarker', () => {
    // Act
    const zoomedOut = renderAtZoomLevel(0);
    const zoomedIn = renderAtZoomLevel(5);

    // Assert
    expect(zoomedIn.options.iconSize[0]).toBe(zoomedOut.options.iconSize[0] * 2);
    // Rounded down to whole pixels, so the doubled font size is allowed to be a pixel short
    expect(getFontSize(zoomedIn)).toBeCloseTo(getFontSize(zoomedOut) * 2, -0.5);
});

test('createIcon_givenNoAvatar_returnsInitialsInACentredContainer', () => {
    // Act
    const icon = renderAtZoomLevel(3, {initials: 'WW'});

    // Assert
    expect(icon.options.html).toContain('user_mouse_position_initials');
    expect(icon.options.html).toContain('WW');
    expect(icon.options.html).not.toContain('padding');
});

test('createIcon_givenAvatar_returnsTheAvatarImage', () => {
    // Act
    const icon = renderAtZoomLevel(3, {avatar_url: 'https://example.com/avatar.png'});

    // Assert
    expect(icon.options.html).toContain('<img src="https://example.com/avatar.png"');
    expect(getFontSize(icon)).toBeNull();
});

/**
 * @param {Object} options
 * @returns {{visual: UserMousePositionVisual, layer: Object}}
 */
function buildVisual({visible = false, layerIcon = null} = {}) {
    const layer = {getIcon: () => layerIcon, setIcon: vi.fn(), setLatLng: vi.fn()};
    const owner = {
        public_key: 'abcdef',
        initials: 'WW',
        color: '#ff0000',
        avatar_url: null,
        getVisualLayer: () => layer,
        isVisible: () => visible,
    };

    return {visual: new UserMousePositionVisual(null, owner), layer};
}

describe('UserMousePositionVisual.refresh', () => {
    beforeEach(() => {
        global.getState = () => ({getMapZoomLevel: () => 3});
    });

    test('refresh_givenAVisibleMarker_setsTheRenderedIcon', () => {
        // Arrange
        const {visual, layer} = buildVisual({visible: true, layerIcon: {}});

        // Act
        visual.refresh();

        // Assert
        expect(layer.setIcon).toHaveBeenCalledTimes(1);
        expect(layer.setIcon.mock.calls[0][0].options.html).toContain('WW');
    });

    test('refresh_givenAHiddenMarkerStillOnThePlaceholderIcon_setsTheRenderedIcon', () => {
        // Arrange
        const {visual, layer} = buildVisual({visible: false, layerIcon: LeafletIconUserMousePositionUnknown});

        // Act
        visual.refresh();

        // Assert
        expect(layer.setIcon).toHaveBeenCalledTimes(1);
    });

    test('refresh_givenAHiddenMarkerWithARenderedIcon_leavesTheIconAlone', () => {
        // Arrange
        const {visual, layer} = buildVisual({visible: false, layerIcon: {}});

        // Act
        visual.refresh();

        // Assert
        expect(layer.setIcon).not.toHaveBeenCalled();
    });
});

describe('UserMousePositionVisual.setLatLng', () => {
    test('setLatLng_givenAPosition_movesTheMarkerThere', () => {
        // Arrange
        const {visual, layer} = buildVisual();

        // Act
        visual.setLatLng(1.5, -2.5);

        // Assert
        expect(layer.setLatLng).toHaveBeenCalledWith({lat: 1.5, lng: -2.5});
    });
});

test('userMousePositionMarker_givenAddedToTheMap_letsClicksThroughUnlikeAnOrdinaryMarker', () => {
    // Arrange
    const map = L.map(document.createElement('div'), {center: [0, 0], zoom: 1});
    const ordinaryMarker = L.marker([0, 0]);
    const cursorMarker = new LeafletIconUserMousePositionMarker([0, 0]);

    try {
        // Act
        ordinaryMarker.addTo(map);
        cursorMarker.addTo(map);

        // Assert - Leaflet's stylesheet only gives marker icons with this class pointer events
        expect(ordinaryMarker.getElement().classList.contains('leaflet-interactive')).toBe(true);
        expect(cursorMarker.getElement().classList.contains('leaflet-interactive')).toBe(false);
    } finally {
        map.remove();
    }
});
