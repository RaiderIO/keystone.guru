// RouteOverlayPull is what a KillZoneVisual sees of one overlay pull: its points, margin, outline style and chip.
import {c} from '../constants.ts';
import {KillZoneGeometry} from '../killzonevisuals/killzonegeometry.ts';
import {RouteOverlayPull} from './routeoverlaypull.ts';

global.getState = () => ({getCurrentFloor: () => ({id: 7})});

/**
 * @param {Number} slot
 * @param {Number} chipAngle
 * @returns {Object} The parts of a RouteOverlay a pull reads
 */
function makeFakeOverlay(slot = 2, chipAngle = 0) {
    const style = {slot: slot, color: '#F0509E', dashArray: '1 6', chipAngle: chipAngle};

    return {
        map: {id: 'map'},
        layerGroup: {id: 'layerGroup'},
        getSlot: () => slot,
        getStyle: () => style,
        getPane: () => `routeoverlay${slot}`,
        getLabelPane: () => `routeoverlaylabel${slot}`,
    };
}

/**
 * @param {Object} overrides
 * @returns {Object}
 */
function makeKillZone(overrides = {}) {
    return {id: 42, index: 3, floor_id: 7, lat: -10, lng: 20, enemies: [1, 2], ...overrides};
}

beforeEach(() => {
    vi.spyOn(KillZoneGeometry, 'getPoints').mockReturnValue({latLngs: [[1, 2]], labelDirection: 'center'});
});

afterEach(() => {
    vi.restoreAllMocks();
});

describe('RouteOverlayPull', () => {
    it('id_givenAPull_returnsAStringThatIsNeverAMapPullsId', () => {
        // Act
        const pull = new RouteOverlayPull(makeFakeOverlay(2), makeKillZone());

        // Assert
        expect(pull.id).toBe('routeoverlay-2-42');
    });

    it('getVisualLayerGroup_givenAnOverlay_returnsTheOverlaysLayerGroup', () => {
        // Arrange
        const overlay = makeFakeOverlay();
        const pull = new RouteOverlayPull(overlay, makeKillZone());

        // Act
        const layerGroup = pull.getVisualLayerGroup();

        // Assert
        expect(layerGroup).toBe(overlay.layerGroup);
    });

    it('getVisualPoints_givenAKillArea_passesTheEnemiesFloorAndKillArea', () => {
        // Arrange
        const overlay = makeFakeOverlay();
        const pull = new RouteOverlayPull(overlay, makeKillZone());

        // Act
        pull.getVisualPoints();

        // Assert
        expect(KillZoneGeometry.getPoints.mock.calls).toEqual([[overlay.map, [1, 2], 7, {floorId: 7, lat: -10, lng: 20}]]);
    });

    it('getVisualPoints_givenAKillAreaWithoutFloor_passesNull', () => {
        // Arrange
        const pull = new RouteOverlayPull(makeFakeOverlay(), makeKillZone({floor_id: null}));

        // Act
        pull.getVisualPoints();

        // Assert
        expect(KillZoneGeometry.getPoints.mock.calls[0][3]).toBeNull();
    });

    it('getVisualPoints_givenAKillAreaWithoutLng_passesNull', () => {
        // Arrange
        const pull = new RouteOverlayPull(makeFakeOverlay(), makeKillZone({lng: undefined}));

        // Act
        pull.getVisualPoints();

        // Assert
        expect(KillZoneGeometry.getPoints.mock.calls[0][3]).toBeNull();
    });

    it('getVisualMargin_givenAHigherSlot_returnsAWiderMargin', () => {
        // Arrange
        const first = new RouteOverlayPull(makeFakeOverlay(0), makeKillZone());
        const third = new RouteOverlayPull(makeFakeOverlay(2), makeKillZone());

        // Act
        const margins = [first.getVisualMargin(), third.getVisualMargin()];

        // Assert
        expect(margins).toEqual([
            c.map.routeOverlay.margin,
            c.map.routeOverlay.margin + (2 * c.map.routeOverlay.marginStep),
        ]);
        expect(margins[1]).toBeGreaterThan(margins[0]);
    });

    it('getVisualPolygonOptions_givenAStyle_returnsAnUnfilledUninteractiveOutlineInTheRoutesStyle', () => {
        // Arrange
        const pull = new RouteOverlayPull(makeFakeOverlay(), makeKillZone());

        // Act
        const options = pull.getVisualPolygonOptions();

        // Assert
        expect(options).toEqual({
            color: '#F0509E',
            weight: c.map.routeOverlay.outlineWeight,
            opacity: 1,
            fill: false,
            dashArray: '1 6',
            interactive: false,
            pane: 'routeoverlay2',
        });
    });

    it('getVisualLabel_givenAPull_returnsItsNumberInTheRoutesColour', () => {
        // Arrange
        const pull = new RouteOverlayPull(makeFakeOverlay(), makeKillZone());

        // Act
        const label = pull.getVisualLabel();

        // Assert
        expect(label).toEqual({text: '3', color: '#F0509E', spells: []});
    });

    it('getLabelTooltipOptions_givenAnAngle_offsetsTheChipThatWay', () => {
        // Arrange: -90 degrees is straight up
        const pull = new RouteOverlayPull(makeFakeOverlay(0, -90), makeKillZone());

        // Act
        const options = pull.getLabelTooltipOptions();

        // Assert
        expect(options).toEqual({
            direction: 'center',
            offset: [0, -c.map.routeOverlay.chipDistance],
            className: 'leaflet-tooltip-route-overlay-chip',
            pane: 'routeoverlaylabel0',
        });
    });
});
