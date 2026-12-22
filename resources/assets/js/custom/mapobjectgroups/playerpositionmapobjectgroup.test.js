// Every live session state carries every player, so createOrUpdatePlayerPosition() is called for players that did
// not move.
import {PlayerPositionMapObjectGroup} from './playerpositionmapobjectgroup.ts';

/**
 * A group with the state its constructor sets up, bypassing the MapObjectGroup constructor chain (which wants a real
 * MapObjectGroupManager and map). Loading a map object hands back a spy-backed player position instead of building a
 * Leaflet marker.
 *
 * @returns {PlayerPositionMapObjectGroup}
 */
function makeGroup() {
    const group = Object.create(PlayerPositionMapObjectGroup.prototype);
    group.objects = {};
    group._playerPositionsByGuid = {};
    group._lastAppliedByGuid = {};
    group.loadMapObject = (data) => {
        const playerPosition = {
            id: data.id,
            player_guid: data.id,
            moveTo: vi.fn(),
            setClassSpecialization: vi.fn(),
            shouldBeVisible: () => true,
        };
        group.objects[data.id] = playerPosition;

        return playerPosition;
    };
    group.setMapObjectVisibility = vi.fn();

    return group;
}

describe('PlayerPositionMapObjectGroup', () => {
    test('createOrUpdatePlayerPosition_givenAPlayerThatDidNotMove_leavesItsMarkerAlone', () => {
        // Arrange
        const group = makeGroup();
        group.createOrUpdatePlayerPosition('Player-1-A', 'Herochar', -10, 20, 3, 7, 262, 'icon.png');
        const playerPosition = group.objects['Player-1-A'];

        // Act
        group.createOrUpdatePlayerPosition('Player-1-A', 'Herochar', -10, 20, 3, 7, 262, 'icon.png');

        // Assert
        expect(playerPosition.moveTo).not.toHaveBeenCalled();
        expect(playerPosition.setClassSpecialization).not.toHaveBeenCalled();
    });

    test('createOrUpdatePlayerPosition_givenAPlayerThatMoved_movesItsMarker', () => {
        // Arrange
        const group = makeGroup();
        group.createOrUpdatePlayerPosition('Player-1-A', 'Herochar', -10, 20, 3, 7, 262, 'icon.png');
        const playerPosition = group.objects['Player-1-A'];

        // Act
        group.createOrUpdatePlayerPosition('Player-1-A', 'Herochar', -11, 20, 3, 7, 262, 'icon.png');
        group.createOrUpdatePlayerPosition('Player-1-A', 'Herochar', -11, 20, 3, 7, 262, 'icon.png');

        // Assert
        expect(playerPosition.moveTo).toHaveBeenCalledTimes(1);
        expect(playerPosition.moveTo).toHaveBeenCalledWith(-11, 20, 3);
    });

    test('getRawObjects_givenAnyMapContext_leavesThePlayersToTheLiveSessionState', () => {
        // Arrange
        const group = makeGroup();

        // Act
        const rawObjects = group._getRawObjects();

        // Assert
        expect(rawObjects).toEqual([]);
    });
});
