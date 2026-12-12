// ---------------------------------------------------------------------------
// DungeonFloorSwitchMarkerVisual draws a floor switch marker's line to its linked marker and hands its click and
// hover to the marker. Follows the global-script recipe from killzone.test.js: Leaflet is a recording stand-in, the
// owner is a hand-rolled fake.
// ---------------------------------------------------------------------------

global.L = {
    divIcon: function (options) {
        this.options = options;
    },
    Marker: {extend: (options) => options},
    polyline: (latLngs, options) => ({latLngs, options}),
};
global.$.extend = Object.assign;
global.c = {
    map: {
        dungeonfloorswitchmarker: {
            floorUnionConnectionPolylineOptions: {weight: 3, opacity: 0.4},
            floorUnionConnectionPolylineMouseoverOptions: {opacity: 1},
        },
    },
};
global.IconVisual = class IconVisual {
    constructor(map, owner) {
        this.map = map;
        this.owner = owner;
    }
};

const {DungeonFloorSwitchMarkerVisual, LeafletDungeonFloorSwitchIcon} = require('./dungeonfloorswitchmarkervisual');

/**
 * @returns {DungeonFloorSwitchMarkerVisual}
 */
function buildVisual() {
    const layer = {
        handlers: {},
        on(event, handler) {
            this.handlers[event] = handler;

            return this;
        },
    };
    const owner = {getVisualLayer: () => layer, switchFloor: vi.fn(), setMouseOver: vi.fn()};

    return new DungeonFloorSwitchMarkerVisual(null, owner);
}

describe('DungeonFloorSwitchMarkerVisual icons', () => {
    it('leafletDungeonFloorSwitchIcon_givenTheDefaultDoor_isA32PixelDoorIcon', () => {
        // Assert
        expect(LeafletDungeonFloorSwitchIcon.options).toEqual({
            className: 'door_icon', iconSize: [32, 32], tooltipAnchor: [0, -16], popupAnchor: [0, -16],
        });
    });
});

describe('DungeonFloorSwitchMarkerVisual.createConnectionLayer', () => {
    it('createConnectionLayer_givenNoMouseOver_drawsTheLineWithTheConnectionOptions', () => {
        // Arrange
        const visual = buildVisual();

        // Act
        const layer = visual.createConnectionLayer({lat: 1, lng: 2}, {lat: 3, lng: 4}, false);

        // Assert
        expect(layer.latLngs).toEqual([{lat: 1, lng: 2}, {lat: 3, lng: 4}]);
        expect(layer.options).toEqual({weight: 3, opacity: 0.4});
    });

    it('createConnectionLayer_givenMouseOver_drawsTheLineWithTheMouseoverOptionsOnTop', () => {
        // Arrange
        const visual = buildVisual();

        // Act
        const layer = visual.createConnectionLayer({lat: 1, lng: 2}, {lat: 3, lng: 4}, true);

        // Assert
        expect(layer.options).toEqual({weight: 3, opacity: 1});
        expect(c.map.dungeonfloorswitchmarker.floorUnionConnectionPolylineOptions).toEqual({weight: 3, opacity: 0.4});
    });
});

describe('DungeonFloorSwitchMarkerVisual.bindInteractions', () => {
    it('bindInteractions_givenAClick_switchesFloor', () => {
        // Arrange
        const visual = buildVisual();
        visual.bindInteractions();

        // Act
        visual.owner.getVisualLayer().handlers.click();

        // Assert
        expect(visual.owner.switchFloor).toHaveBeenCalledTimes(1);
        expect(visual.owner.setMouseOver).not.toHaveBeenCalled();
    });

    test.each([
        ['Mouseover', 'mouseover', true],
        ['Mouseout', 'mouseout', false],
    ])('bindInteractions_given%s_setsTheMouseOver', (label, event, expectedMouseOver) => {
        // Arrange
        const visual = buildVisual();
        visual.bindInteractions();

        // Act
        visual.owner.getVisualLayer().handlers[event]();

        // Assert
        expect(visual.owner.setMouseOver).toHaveBeenCalledWith(expectedMouseOver);
        expect(visual.owner.switchFloor).not.toHaveBeenCalled();
    });
});
