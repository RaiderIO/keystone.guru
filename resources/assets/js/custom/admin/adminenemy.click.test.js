import {DungeonMap} from '../dungeonmap.js';
import {EditMapState} from '../mapstate/editmapstate.ts';
import {MapObjectMapState} from '../mapstate/mapobjectmapstate.ts';
import {Enemy} from '../models/enemy.ts';
import {AdminEnemy} from './adminenemy.ts';

// A click on an MDT enemy in the mapping editor, through the real AdminEnemy#onLayerInit() click handler. Enemy's own
// layer setup is stubbed out; the map and the layer only record what the handler touches.

/**
 * @param {Object|null} mapState
 * @returns {Object} A DungeonMap whose map state is fixed, recording setMapState() calls.
 */
function makeFakeMap(mapState) {
    return Object.assign(Object.create(DungeonMap.prototype), {
        leafletMap: {on: vi.fn()},
        getMapState: () => mapState,
        setMapState: vi.fn(),
    });
}

/**
 * @param {Object} map
 * @returns {{enemy: AdminEnemy, click: Function}} An MDT enemy with its layer initialised, and its layer's click handler.
 */
function makeInitialisedMdtEnemy(map) {
    const layerHandlers = {};
    const enemy = Object.create(AdminEnemy.prototype);
    Object.assign(enemy, {
        map: map,
        is_mdt: true,
        currentPatrolPolyline: null,
        layer: {on: (name, handler) => layerHandlers[name] = handler},
    });
    vi.spyOn(Enemy.prototype, 'onLayerInit').mockImplementation(() => {});

    enemy.onLayerInit();

    return {enemy, click: layerHandlers.click};
}

describe('AdminEnemy layer click', () => {
    test('click_givenAMapStateWithoutAMapObject_leavesTheMapStateAlone', () => {
        // Arrange
        const map = makeFakeMap(null);
        const editMapState = new EditMapState(map);
        map.getMapState = () => editMapState;
        const {click} = makeInitialisedMdtEnemy(map);

        // Act
        const act = () => click();

        // Assert
        expect(act).not.toThrow();
        expect(map.setMapState).not.toHaveBeenCalled();
    });

    test('click_givenTheSelectionThisEnemyStarted_stopsTheSelection', () => {
        // Arrange
        const map = makeFakeMap(null);
        const {enemy, click} = makeInitialisedMdtEnemy(map);
        const mapState = new MapObjectMapState(map, enemy);
        map.getMapState = () => mapState;

        // Act
        click();

        // Assert
        expect(map.setMapState).toHaveBeenCalledWith(null);
    });

    test('click_givenASelectionAnotherEnemyStarted_leavesTheMapStateAlone', () => {
        // Arrange
        const map = makeFakeMap(null);
        const {click} = makeInitialisedMdtEnemy(map);
        const otherEnemy = Object.create(AdminEnemy.prototype);
        const mapState = new MapObjectMapState(map, otherEnemy);
        map.getMapState = () => mapState;

        // Act
        click();

        // Assert
        expect(map.setMapState).not.toHaveBeenCalled();
    });
});
