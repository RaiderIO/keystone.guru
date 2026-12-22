import {c} from '../constants.ts';
import {DungeonFloorSwitchMarkerVisual, LeafletDungeonFloorSwitchIcon} from './dungeonfloorswitchmarkervisual.js';

// ---------------------------------------------------------------------------
// DungeonFloorSwitchMarkerVisual draws a floor switch marker's line to its linked marker and hands its click and
// hover to the marker. The owner is a hand-rolled fake.
// ---------------------------------------------------------------------------

let originalConnectionOptions;
let originalConnectionMouseoverOptions;

beforeEach(() => {
    originalConnectionOptions = c.map.dungeonfloorswitchmarker.floorUnionConnectionPolylineOptions;
    originalConnectionMouseoverOptions = c.map.dungeonfloorswitchmarker.floorUnionConnectionPolylineMouseoverOptions;
    c.map.dungeonfloorswitchmarker.floorUnionConnectionPolylineOptions = {weight: 3, opacity: 0.4};
    c.map.dungeonfloorswitchmarker.floorUnionConnectionPolylineMouseoverOptions = {opacity: 1};
});

afterEach(() => {
    c.map.dungeonfloorswitchmarker.floorUnionConnectionPolylineOptions = originalConnectionOptions;
    c.map.dungeonfloorswitchmarker.floorUnionConnectionPolylineMouseoverOptions = originalConnectionMouseoverOptions;
});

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
        expect(layer.getLatLngs()).toEqual([{lat: 1, lng: 2}, {lat: 3, lng: 4}]);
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
