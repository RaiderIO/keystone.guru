// The base KillZone's connection drawing is stubbed on its prototype; the live session pull's own part runs for real.
import {LiveSessionKillZoneVisual} from '../killzonevisuals/livesessionkillzonevisual.ts';
import {KillZone} from './killzone.ts';
import {LiveSessionKillZone} from './livesessionkillzone.ts';

beforeEach(() => {
    vi.spyOn(KillZone.prototype, 'redrawConnectionsToEnemies').mockImplementation(() => {});
    vi.spyOn(KillZone.prototype, 'removeExistingConnectionsToEnemies').mockImplementation(() => {});
});

afterEach(() => {
    vi.restoreAllMocks();
});

/**
 * A live session pull on a bare prototype (Object.create), so the constructor's signal wiring does not run.
 *
 * @param {Array} overpulledLatLngs
 * @returns {LiveSessionKillZone}
 */
function buildKillZone(overpulledLatLngs) {
    const killZone = Object.create(LiveSessionKillZone.prototype);
    killZone.color = '#00ff00';
    killZone.overpulledEnemies = [7];
    killZone.visual = {drawOverpulledConnections: vi.fn(), removeOverpulledConnections: vi.fn()};
    killZone._getVisibleEntitiesLatLngs = vi.fn(() => overpulledLatLngs);
    killZone.getLayerCenteroid = () => ({lat: 1, lng: 2});

    return killZone;
}

describe('LiveSessionKillZone visual', () => {
    it('createVisual_givenAMap_returnsALiveSessionVisualOwnedByThePull', () => {
        // Arrange
        const killZone = buildKillZone([]);

        // Act
        const visual = killZone._createVisual({});

        // Assert
        expect(visual).toBeInstanceOf(LiveSessionKillZoneVisual);
        expect(visual.owner).toBe(killZone);
    });

    it('redrawConnectionsToEnemies_givenVisibleOverpulledEnemies_drawsLinesFromTheCentreInThePullsColor', () => {
        // Arrange
        const killZone = buildKillZone([{lat: 3, lng: 4}]);

        // Act
        killZone.redrawConnectionsToEnemies();

        // Assert
        expect(KillZone.prototype.redrawConnectionsToEnemies.mock.contexts).toEqual([killZone]);
        expect(killZone._getVisibleEntitiesLatLngs).toHaveBeenCalledWith([7]);
        expect(killZone.visual.drawOverpulledConnections).toHaveBeenCalledWith({lat: 1, lng: 2}, [{lat: 3, lng: 4}], '#00ff00');
    });

    it('redrawConnectionsToEnemies_givenNoVisibleOverpulledEnemies_drawsNoLines', () => {
        // Arrange
        const killZone = buildKillZone([]);

        // Act
        killZone.redrawConnectionsToEnemies();

        // Assert
        expect(KillZone.prototype.redrawConnectionsToEnemies.mock.contexts).toEqual([killZone]);
        expect(killZone.visual.drawOverpulledConnections).not.toHaveBeenCalled();
    });

    it('removeExistingConnectionsToEnemies_givenAPull_removesTheOverpulledLinesToo', () => {
        // Arrange
        const killZone = buildKillZone([]);

        // Act
        killZone.removeExistingConnectionsToEnemies();

        // Assert
        expect(killZone.visual.removeOverpulledConnections).toHaveBeenCalledTimes(1);
        expect(KillZone.prototype.removeExistingConnectionsToEnemies.mock.contexts).toEqual([killZone]);
    });
});
