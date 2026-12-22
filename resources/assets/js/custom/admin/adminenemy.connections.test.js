import {AdminEnemy} from './adminenemy.ts';

// The connections an enemy in the mapping editor draws to its MDT counterpart and to its exclusive enemy. The map
// object group and the layers are stubs; every map object counts as visible.

let previousGetState;
let previousJquery;
let previousLeaflet;

beforeEach(() => {
    previousGetState = globalThis.getState;
    previousJquery = globalThis.$;
    previousLeaflet = globalThis.L;
    globalThis.getState = () => ({getMdtMappingModeEnabled: () => true});
    globalThis.$ = require('jquery');
    globalThis.L = {
        LayerGroup: class {
            layers = [];

            setZIndex() {}

            addLayer(layer) {
                this.layers.push(layer);
            }
        },
        polyline: (latLngs, options) => ({latLngs, options}),
    };
});

afterEach(() => {
    globalThis.getState = previousGetState;
    globalThis.$ = previousJquery;
    globalThis.L = previousLeaflet;
});

/**
 * @param {Object[]} enemiesProps
 * @returns {{enemies: AdminEnemy[], drawn: Set}} The enemies, and the layer groups that are on the map.
 */
function buildEnemies(enemiesProps) {
    const drawn = new Set();
    const group = {
        objects: {},
        isMapObjectVisible: () => true,
        layerGroup: {addLayer: (layer) => drawn.add(layer), removeLayer: (layer) => drawn.delete(layer)},
    };
    const enemies = enemiesProps.map((props) => Object.assign(Object.create(AdminEnemy.prototype), {
        map: {mapObjectGroupManager: {getEnemyMapObjectGroup: () => group}},
        layer: {getLatLng: () => ({lat: props.id, lng: props.id})},
        floor_id: 1,
        npc_id: 10,
        mdt_npc_id: null,
        mdt_id: null,
        enemy_id: -1,
        is_mdt: false,
        faction: 'any',
        teeming: null,
        enemyConnectionLayerGroup: null,
        _connectedEnemy: null,
        exclusiveEnemy: null,
        getExclusiveEnemy() {
            return this.exclusiveEnemy;
        },
        ...props,
    }));
    group.objects = Object.fromEntries(enemies.map((enemy) => [`enemy-${enemy.id}`, enemy]));

    return {enemies, drawn};
}

describe('AdminEnemy.redrawConnectionsToEnemies', () => {
    test('redrawConnectionsToEnemies_givenAnEnemyWithoutAnMdtCounterpart_drawsNothing', () => {
        // Arrange
        const {enemies: [enemy], drawn} = buildEnemies([{id: 1}]);

        // Act
        const act = () => enemy.redrawConnectionsToEnemies();

        // Assert
        expect(act).not.toThrow();
        expect(drawn.size).toBe(0);
    });

    test.each([
        ['TheSameFaction', 'any', 'mdtPolylineOptions'],
        ['AnotherFaction', 'horde', 'mdtPolylineMismatchOptions'],
    ])('redrawConnectionsToEnemies_givenAnMdtCounterpartOf%s_drawsTheLineInThatStyle', (_label, faction, expectedOptions) => {
        // Arrange
        const {enemies: [enemy], drawn} = buildEnemies([{id: 1, mdt_id: 3}, {id: 2, mdt_id: 3, is_mdt: true, enemy_id: 1, faction: faction}]);

        // Act
        enemy.redrawConnectionsToEnemies();

        // Assert
        const lines = [...drawn].flatMap((layerGroup) => layerGroup.layers);
        expect(lines).toHaveLength(1);
        expect(lines[0].options).toBe(c.map.adminenemy[expectedOptions]);
    });

    test('removeExistingConnectionToEnemy_givenAnMdtAndAnExclusiveConnection_removesBoth', () => {
        // Arrange
        const {enemies: [enemy, , exclusiveEnemy], drawn} = buildEnemies([
            {id: 1, mdt_id: 3}, {id: 2, mdt_id: 3, is_mdt: true, enemy_id: 1}, {id: 4},
        ]);
        enemy.exclusiveEnemy = exclusiveEnemy;
        enemy.redrawConnectionsToEnemies();
        const lineCount = [...drawn].flatMap((layerGroup) => layerGroup.layers).length;

        // Act
        enemy.removeExistingConnectionToEnemy();

        // Assert
        expect(lineCount).toBe(2);
        expect(drawn.size).toBe(0);
    });
});
