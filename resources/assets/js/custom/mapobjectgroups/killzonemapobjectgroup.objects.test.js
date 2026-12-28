import {KillZoneMapObjectGroup} from './killzonemapobjectgroup.ts';

globalThis._ = require('lodash');

/**
 * @param {Number} id
 * @param {Number} index
 * @returns {Object}
 */
function buildKillZone(id, index) {
    return {
        id: id,
        index: index,
        color: '#000000',
        layer: null,
        getIndex() {
            return this.index;
        },
        setIndex(newIndex) {
            this.index = newIndex;
        },
        register: vi.fn(),
        unregister: vi.fn(),
        onLayerInit: vi.fn(),
    };
}

/**
 * A group that bypasses the MapObjectGroup constructor chain, which wants a real map manager.
 *
 * @param {Object[]} killZones
 * @returns {KillZoneMapObjectGroup}
 */
function buildGroup(killZones) {
    const group = Object.create(KillZoneMapObjectGroup.prototype);
    group.names = ['killzone'];
    group.objects = Object.fromEntries(killZones.map(killZone => [`killzone-${killZone.id}`, killZone]));
    group.signal = vi.fn();
    group.massSave = vi.fn();
    group.manager = {map: {options: {edit: true}}};

    return group;
}

describe('KillZoneMapObjectGroup objects', () => {
    let originalGetState;

    beforeEach(() => {
        originalGetState = globalThis.getState;
        globalThis.getState = () => ({
            getPullGradientHandlers: () => [[0, '#ff0000'], [100, '#0000ff']],
        });
    });

    afterEach(() => {
        globalThis.getState = originalGetState;
    });

    it('applyPullGradient_givenAPullWasDeleted_recolorsTheRemainingPulls', () => {
        // Arrange
        const first = buildKillZone(1, 1);
        const deleted = buildKillZone(2, 2);
        const last = buildKillZone(3, 3);
        const group = buildGroup([first, deleted, last]);
        group._onObjectDeleted({context: deleted, data: {}});

        // Act
        group.applyPullGradient();

        // Assert
        expect(first.color).toBe('#ff0000');
        expect(last.color).toBe('#800080');
        expect(deleted.color).toBe('#000000');
    });

    it.each([
        {name: 'lowest id first', keyOrder: [1, 2, 3, 4]},
        {name: 'highest id first', keyOrder: [4, 3, 2, 1]},
    ])('applyPullGradient_givenPullsThatShareAnIndex_colorsAllInRouteOrder ($name)', ({keyOrder}) => {
        // Arrange
        const indexes = {1: 1, 2: 2, 3: 2, 4: 3};
        const group = buildGroup(keyOrder.map(id => buildKillZone(id, indexes[id])));

        // Act
        group.applyPullGradient();

        // Assert
        expect([1, 2, 3, 4].map(id => group.objects[`killzone-${id}`].color)).toEqual(['#ff0000', '#bf0040', '#800080', '#4000bf']);
    });

    it('createNewMapObject_givenOptions_passesThemToCreateMapObject', () => {
        // Arrange
        const group = buildGroup([]);
        const layer = {};
        const options = {marker: 1};
        group._createMapObject = vi.fn(() => buildKillZone(-1, 1));

        // Act
        group._createNewMapObject(-1, layer, options);

        // Assert
        expect(group._createMapObject).toHaveBeenCalledWith(layer, options);
    });
});
