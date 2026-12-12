const {signalsOf} = require('../../test/signals');
// Follows the global-script recipe from killzone.test.js: stub the collaborators the class body
// touches at LOAD time, then require the source.

global.Polyline = class Polyline {
    static SIGNALS = signalsOf('Polyline');

    _onMapStateChanged() {
        this.polylineMapStateChangedCount = (this.polylineMapStateChangedCount ?? 0) + 1;
    }
};
global.EditMapState = class EditMapState {
};
global.EnemyPatrolVisual = class EnemyPatrolVisual {
    constructor(map, owner) {
        this.map = map;
        this.owner = owner;
    }
};
global.L = {
    Draw: {
        Polyline: {extend: (o) => o},
        Feature: {prototype: {initialize: () => {}}},
    },
};

const {EnemyPatrol} = require('./enemypatrol');

/**
 * Builds an enemy patrol on a bare prototype (Object.create), so none of the constructor's signal wiring has to run.
 *
 * @returns {EnemyPatrol}
 */
function createEnemyPatrol() {
    const enemyPatrol = Object.create(EnemyPatrol.prototype);
    enemyPatrol.polyline = {color: '#abcdef'};
    enemyPatrol.highlighted = false;
    enemyPatrol.visual = {updateOffsetLayer: vi.fn(() => true), setHighlighted: vi.fn()};
    enemyPatrol.getVertices = () => [{lat: 1, lng: 1}, {lat: 2, lng: 2}];
    enemyPatrol.rebindTooltip = vi.fn();
    enemyPatrol.signal = vi.fn();

    return enemyPatrol;
}

describe('EnemyPatrol._createVisual', () => {
    it('createVisual_givenAMap_returnsAnEnemyPatrolVisualOwnedByThePatrol', () => {
        // Arrange
        const enemyPatrol = createEnemyPatrol();
        const map = {};

        // Act
        const visual = enemyPatrol._createVisual(map);

        // Assert
        expect(visual).toBeInstanceOf(EnemyPatrolVisual);
        expect(visual.owner).toBe(enemyPatrol);
    });
});

describe('EnemyPatrol._updateOffsetLayer', () => {
    it('updateOffsetLayer_givenTheVisualSmoothedTheRoute_rebindsTheTooltip', () => {
        // Arrange
        const enemyPatrol = createEnemyPatrol();

        // Act
        enemyPatrol._updateOffsetLayer();

        // Assert
        expect(enemyPatrol.visual.updateOffsetLayer).toHaveBeenCalledWith([{lat: 1, lng: 1}, {lat: 2, lng: 2}]);
        expect(enemyPatrol.rebindTooltip).toHaveBeenCalledTimes(1);
    });

    it('updateOffsetLayer_givenTheVisualLeftTheRouteAlone_keepsTheTooltip', () => {
        // Arrange
        const enemyPatrol = createEnemyPatrol();
        enemyPatrol.visual.updateOffsetLayer.mockReturnValueOnce(false);

        // Act
        enemyPatrol._updateOffsetLayer();

        // Assert
        expect(enemyPatrol.rebindTooltip).not.toHaveBeenCalled();
    });
});

describe('EnemyPatrol attached enemy focus', () => {
    it('onAttachedEnemyMouseOver_givenAPatrol_highlightsItInItsColor', () => {
        // Arrange
        const enemyPatrol = createEnemyPatrol();

        // Act
        enemyPatrol._onAttachedEnemyMouseOver();

        // Assert
        expect(enemyPatrol.highlighted).toBe(true);
        expect(enemyPatrol.visual.setHighlighted).toHaveBeenCalledWith(true, '#abcdef');
        expect(enemyPatrol.signal).toHaveBeenCalledWith('object:changed');
    });

    it('onAttachedEnemyMouseOut_givenAHighlightedPatrol_dropsTheHighlight', () => {
        // Arrange
        const enemyPatrol = createEnemyPatrol();
        enemyPatrol.highlighted = true;

        // Act
        enemyPatrol._onAttachedEnemyMouseOut();

        // Assert
        expect(enemyPatrol.highlighted).toBe(false);
        expect(enemyPatrol.visual.setHighlighted).toHaveBeenCalledWith(false, '#abcdef');
        expect(enemyPatrol.signal).toHaveBeenCalledWith('object:changed');
    });
});

describe('EnemyPatrol._onMapStateChanged', () => {
    it('onMapStateChanged_givenEditingStartsWhileHighlighted_runsThePolylineHandlerAndDropsTheHighlight', () => {
        // Arrange
        const enemyPatrol = createEnemyPatrol();
        enemyPatrol.highlighted = true;
        enemyPatrol._onAttachedEnemyMouseOut = vi.fn();

        // Act
        enemyPatrol._onMapStateChanged({data: {previousMapState: null, newMapState: new EditMapState()}});

        // Assert
        expect(enemyPatrol.polylineMapStateChangedCount).toBe(1);
        expect(enemyPatrol._onAttachedEnemyMouseOut).toHaveBeenCalledOnce();
    });
});
