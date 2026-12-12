// The initials shown for a connected user without an avatar must stay inside the marker circle at
// every zoom level: c.map.mapicon.calculateSize() doubles the marker across the zoom range, so the
// font size has to scale with it rather than by a fixed offset.
//
// Follows the global-script recipe from dungeonfloorswitchmarker.test.js: define the globals
// usermousepositionvisual.js touches at load time, then require() it. The real Handlebars template is
// compiled here so the assertions cover the markup as it ships.
const fs = require('fs');
const path = require('path');
const Handlebars = require('handlebars');

const createdDivIcons = [];
global.L = {
    divIcon: (options) => {
        createdDivIcons.push(options);

        return options;
    },
    Marker: {extend: () => class {}},
    Draw: {
        Marker: {extend: () => class {}},
        Feature: {prototype: {initialize() {}}},
    },
};
global.$.extend = Object.assign;

// Mirrors the helper registered in bootstrap.js, limited to the operator the template uses.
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

const {c} = require('../constants');

global.c = c;

const {UserMousePositionVisual, LeafletIconUserMousePositionUnknown} = require('./usermousepositionvisual');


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
    const match = icon.html.match(/font-size: (\d+(?:\.\d+)?)px/);

    return match === null ? null : parseFloat(match[1]);
}

test('createIcon_givenNoAvatar_returnsFontSizeThatFitsTheMarkerAtEveryZoomLevel', () => {
    // Arrange
    const zoomLevels = [0, 1, 2, 3, 4, 5];

    for (const zoomLevel of zoomLevels) {
        // Act
        const icon = renderAtZoomLevel(zoomLevel);

        // Assert - two initials at this font size are narrower than the circle they sit in
        const [width, height] = icon.iconSize;
        expect(getFontSize(icon)).toBeLessThanOrEqual(Math.min(width, height) / 2);
        expect(getFontSize(icon)).toBeGreaterThan(0);
    }
});

test('createIcon_givenIncreasingZoomLevel_returnsFontSizeProportionalToTheMarker', () => {
    // Act
    const zoomedOut = renderAtZoomLevel(0);
    const zoomedIn = renderAtZoomLevel(5);

    // Assert
    expect(zoomedIn.iconSize[0]).toBe(zoomedOut.iconSize[0] * 2);
    // Rounded down to whole pixels, so the doubled font size is allowed to be a pixel short
    expect(getFontSize(zoomedIn)).toBeCloseTo(getFontSize(zoomedOut) * 2, -0.5);
});

test('createIcon_givenNoAvatar_returnsInitialsInACentredContainer', () => {
    // Act
    const icon = renderAtZoomLevel(3, {initials: 'WW'});

    // Assert
    expect(icon.html).toContain('user_mouse_position_initials');
    expect(icon.html).toContain('WW');
    expect(icon.html).not.toContain('padding');
});

test('createIcon_givenAvatar_returnsTheAvatarImage', () => {
    // Act
    const icon = renderAtZoomLevel(3, {avatar_url: 'https://example.com/avatar.png'});

    // Assert
    expect(icon.html).toContain('<img src="https://example.com/avatar.png"');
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
        expect(layer.setIcon.mock.calls[0][0].html).toContain('WW');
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
        global.L.latLng = (lat, lng) => ({lat, lng});
        const {visual, layer} = buildVisual();

        // Act
        visual.setLatLng(1.5, -2.5);

        // Assert
        expect(layer.setLatLng).toHaveBeenCalledWith({lat: 1.5, lng: -2.5});
    });
});
