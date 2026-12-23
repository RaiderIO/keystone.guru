// The map and the pull group are stubs; the pull selection is the real map state.
import {CommonMapsKillZonesSidebar} from './killzonessidebar.js';
import {KillZone} from '../../../models/killzone.ts';
import {EditKillZoneEnemySelection} from '../../../mapstate/enemyselection/editkillzoneenemyselection.js';

/**
 * @param {KillZone|null} createdPull What the pull group answers to createNewPull().
 * @returns {{sidebar: CommonMapsKillZonesSidebar, map: Object, killZoneMapObjectGroup: Object}}
 */
function arrangeSidebar(createdPull) {
    const killZoneMapObjectGroup = {createNewPull: vi.fn(() => createdPull), register: vi.fn()};
    const map                    = {
        mapObjectGroupManager: {getKillZoneMapObjectGroup: () => killZoneMapObjectGroup},
        setMapState:           vi.fn(),
    };
    const sidebar = Object.assign(Object.create(CommonMapsKillZonesSidebar.prototype), {map: map});

    return {sidebar, map, killZoneMapObjectGroup};
}

describe('CommonMapsKillZonesSidebar._onNewKillZoneClicked', () => {
    beforeEach(() => {
        // The map states assert the types of the stubs they are given
        vi.spyOn(console, 'assert').mockImplementation(() => {});
    });

    test('_onNewKillZoneClicked_givenAPullIsCreated_selectsThatPull', () => {
        // Arrange
        const pull           = Object.assign(Object.create(KillZone.prototype), {id: 5, index: 1});
        const {sidebar, map} = arrangeSidebar(pull);

        // Act
        sidebar._onNewKillZoneClicked();

        // Assert
        expect(map.setMapState).toHaveBeenCalledTimes(1);
        const mapState = map.setMapState.mock.calls[0][0];
        expect(mapState).toBeInstanceOf(EditKillZoneEnemySelection);
        expect(mapState.getMapObject()).toBe(pull);
    });

    test('_onNewKillZoneClicked_givenAPullIsStillBeingSaved_keepsTheCurrentSelection', () => {
        // Arrange
        const {sidebar, map, killZoneMapObjectGroup} = arrangeSidebar(null);

        // Act
        sidebar._onNewKillZoneClicked();

        // Assert
        expect(killZoneMapObjectGroup.createNewPull).toHaveBeenCalledTimes(1);
        expect(map.setMapState).not.toHaveBeenCalled();
    });
});
