const {signalsOf} = require('../../test/signals');
// Follows the global-script recipe from killzone.test.js: stub the collaborators the class body
// touches at LOAD time, then require the source.

global.MapObject = class MapObject {
    static SIGNALS = signalsOf('MapObject');
};
global.PlayerPositionVisual = class PlayerPositionVisual {
    constructor(map, owner) {
        this.map = map;
        this.owner = owner;
    }
};

const {PlayerPosition} = require('./playerposition');

/**
 * A player position on a bare prototype (Object.create), so the constructor's signal wiring does not run.
 *
 * @returns {PlayerPosition}
 */
function buildPlayerPosition() {
    const playerPosition = Object.create(PlayerPosition.prototype);
    playerPosition.layer = {};
    playerPosition.floor_id = 1;
    playerPosition.visual = {refresh: vi.fn(), setLatLng: vi.fn()};

    return playerPosition;
}

describe('PlayerPosition visual', () => {
    it('getVisualLayer_givenALayer_returnsIt', () => {
        // Arrange
        const playerPosition = buildPlayerPosition();

        // Act + Assert
        expect(playerPosition.getVisualLayer()).toBe(playerPosition.layer);
    });

    it('refreshVisual_givenAPlayer_hasTheVisualRedrawIt', () => {
        // Arrange
        const playerPosition = buildPlayerPosition();

        // Act
        playerPosition._refreshVisual();

        // Assert
        expect(playerPosition.visual.refresh).toHaveBeenCalledTimes(1);
    });
});

describe('PlayerPosition positions', () => {
    it('setPosition_givenAPositionOnAnotherFloor_storesItMovesTheMarkerAndRedrawsIt', () => {
        // Arrange
        const playerPosition = buildPlayerPosition();

        // Act
        playerPosition.setPosition(1.5, -2.5, 3);

        // Assert
        expect([playerPosition.lat, playerPosition.lng, playerPosition.floor_id]).toEqual([1.5, -2.5, 3]);
        expect(playerPosition.visual.setLatLng).toHaveBeenCalledWith(1.5, -2.5);
        expect(playerPosition.visual.refresh).toHaveBeenCalledTimes(1);
    });

    it('setInterpolatedPosition_givenAPosition_movesTheMarkerWithoutRedrawingIt', () => {
        // Arrange
        const playerPosition = buildPlayerPosition();

        // Act
        playerPosition.setInterpolatedPosition(1.5, -2.5);

        // Assert
        expect([playerPosition.lat, playerPosition.lng]).toEqual([1.5, -2.5]);
        expect(playerPosition.visual.setLatLng).toHaveBeenCalledWith(1.5, -2.5);
        expect(playerPosition.visual.refresh).not.toHaveBeenCalled();
    });

    it('setClassSpecialization_givenASpecialization_redrawsTheMarker', () => {
        // Arrange
        const playerPosition = buildPlayerPosition();

        // Act
        playerPosition.setClassSpecialization(1, 2, 'https://assets/spec.png');

        // Assert
        expect(playerPosition.specialization_icon_url).toBe('https://assets/spec.png');
        expect(playerPosition.visual.refresh).toHaveBeenCalledTimes(1);
    });
});
