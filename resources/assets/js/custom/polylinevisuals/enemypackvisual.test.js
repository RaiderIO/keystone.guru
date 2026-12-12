// ---------------------------------------------------------------------------
// EnemyPackVisual draws a pack's hull and tells the pack when the hull is clicked. Follows the global-script recipe
// from killzone.test.js: stub the base class, require the source.
// ---------------------------------------------------------------------------

let baseHullLayer = null;
global.HullPolylineVisual = class HullPolylineVisual {
    constructor(map, owner) {
        this.map = map;
        this.owner = owner;
    }

    createHullLayer() {
        return baseHullLayer;
    }
};

const {EnemyPackVisual} = require('./enemypackvisual');

describe('EnemyPackVisual.createHullLayer', () => {
    it('createHullLayer_givenAHull_signalsEnemyPackClickedWhenItIsClicked', () => {
        // Arrange
        const handlers = {};
        baseHullLayer = {on: vi.fn((event, handler) => (handlers[event] = handler))};
        const owner = {signal: vi.fn()};
        const visual = new EnemyPackVisual(null, owner);
        const clickEvent = {latlng: {lat: 1, lng: 1}};

        // Act
        const result = visual.createHullLayer([[1, 1], [2, 2]], 2, () => 5, {});
        handlers.click(clickEvent);

        // Assert
        expect(result).toBe(baseHullLayer);
        expect(owner.signal).toHaveBeenCalledWith('enemypack:clicked', {clickEvent: clickEvent});
    });

    it('createHullLayer_givenNoHull_returnsNull', () => {
        // Arrange
        baseHullLayer = null;
        const visual = new EnemyPackVisual(null, {signal: vi.fn()});

        let result;

        // Act + Assert
        expect(() => (result = visual.createHullLayer([[1, 1]], 2, () => 5, {}))).not.toThrow();
        expect(result).toBeNull();
    });
});
