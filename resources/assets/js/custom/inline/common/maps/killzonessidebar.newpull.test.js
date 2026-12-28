// The map and the pull group are stubs; the pull selection is the real map state.
import {CommonMapsKillZonesSidebar} from './killzonessidebar.js';
import {RowElementKillZone} from './killzonessidebar/rowelementkillzone.js';
import {KillZone} from '../../../models/killzone.ts';
import {Signalable} from '../../../signalable.ts';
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

describe('CommonMapsKillZonesSidebar._addKillZone', () => {
    const {getState: previousGetState, $: previousJQuery} = globalThis;

    beforeEach(() => {
        vi.spyOn(console, 'assert').mockImplementation(() => {});
        vi.spyOn(RowElementKillZone.prototype, 'render').mockImplementation(() => {});
        vi.spyOn(RowElementKillZone.prototype, 'refresh').mockImplementation(() => {});
        vi.spyOn(RowElementKillZone.prototype, 'select').mockImplementation(() => {});
        globalThis.$ = () => ({hide: () => {}});
        globalThis.getState = () => ({getPullsSidebarFloorSwitchVisibility: () => false});
    });

    afterEach(() => {
        vi.restoreAllMocks();
        Object.assign(globalThis, {getState: previousGetState, $: previousJQuery});
    });

    test.each([
        ['nothing', () => null, 1],
        ['the new pull', (newPull) => newPull, 1],
        ['another pull', (newPull, otherPull) => otherPull, 0],
    ])('_addKillZone_givenTheUserEdits_selectsTheRowOfTheNewPullUnlessItIsAnother (%s)', (name, pickEdited, selections) => {
        // Arrange
        const [newPull, otherPull] = [5, 6].map(id => Object.assign(Object.create(KillZone.prototype), new Signalable(), {id, index: id}));
        const {sidebar, map, killZoneMapObjectGroup} = arrangeSidebar(null);
        const edited                                 = pickEdited(newPull, otherPull);
        killZoneMapObjectGroup.findKillZoneByIndex   = () => null;
        map.getMapState = () => edited === null ? null : new EditKillZoneEnemySelection(map, edited);
        Object.assign(sidebar, {options: {}, rowElements: [], _newPullKillZone: newPull});

        // Act
        sidebar._addKillZone(newPull);

        // Assert
        expect(sidebar.rowElements).toHaveLength(1);
        expect(RowElementKillZone.prototype.select).toHaveBeenCalledTimes(selections);
    });
});
