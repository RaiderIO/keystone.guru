// ---------------------------------------------------------------------------
// EnemyPackVisual draws a pack's hull and tells the pack when the hull is clicked. The hull the base class builds is
// stubbed on its prototype.
// ---------------------------------------------------------------------------

import {EnemyPackVisual} from './enemypackvisual.ts';
import {HullPolylineVisual} from './hullpolylinevisual.ts';

describe('EnemyPackVisual.createHullLayer', () => {
    let baseHullLayer = null;

    beforeEach(() => {
        vi.spyOn(HullPolylineVisual.prototype, 'createHullLayer').mockImplementation(() => baseHullLayer);
    });

    afterEach(() => {
        vi.restoreAllMocks();
    });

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
