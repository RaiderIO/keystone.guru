import {MapContext} from '../mapcontext/mapcontext.js';
import {MapContextDungeonRoute} from '../mapcontext/mapcontextdungeonroute.js';
import {Signalable} from '../signalable.js';
import {EnemyVisual} from './enemyvisual.js';
import {EnemyVisualMainEnemyWorth} from './enemyvisualmainenemyworth.js';

const NPC_ID = 42;
const npcWorthScores = {
    [NPC_ID]: [
        {key_level_min: 2, key_level_max: 6, run_count: 30, score: 1.5, kill_rate: 0.9, wipe_rate: null},
        {key_level_min: 7, key_level_max: 11, run_count: 50, score: -0.6, kill_rate: 0.6, wipe_rate: null},
    ],
};

/**
 * A map context of the given class with its Signalable state, but without the options its constructor reads.
 *
 * @param {Function} mapContextClass
 * @param {Object} options
 * @returns {MapContext}
 */
function makeMapContext(mapContextClass, options) {
    const mapContext = new Signalable();
    Object.setPrototypeOf(mapContext, mapContextClass.prototype);
    mapContext._options = {npcWorthScores: npcWorthScores, ...options};

    return /** @type {MapContext} */ (mapContext);
}

/**
 * @param {MapContext} mapContext
 * @returns {EnemyVisualMainEnemyWorth}
 */
function makeWorthVisual(mapContext) {
    globalThis.getState = () => ({getMapContext: () => mapContext});

    const enemyVisual = Object.create(EnemyVisual.prototype);
    enemyVisual.buildVisual = vi.fn();
    enemyVisual.enemy = {id: 1, npc: {id: NPC_ID}, register: () => {
    }};

    return new EnemyVisualMainEnemyWorth(enemyVisual);
}

afterEach(() => {
    globalThis.getState = () => false;
});

describe('EnemyVisualMainEnemyWorth.getRating', () => {
    test.each([
        [2.3, 'great'],
        [1.5, 'great'],
        [1.4, 'good'],
        [0.5, 'good'],
        [0.4, 'average'],
        [0, 'average'],
        [-0.4, 'average'],
        [-0.5, 'poor'],
        [-1.4, 'poor'],
        [-1.5, 'bad'],
        [-3.1, 'bad'],
    ])('getRating_givenScore%s_returns%s', (score, expectedRating) => {
        // Act
        const rating = EnemyVisualMainEnemyWorth.getRating(score);

        // Assert
        expect(rating).toBe(expectedRating);
    });

    test.each([
        [null],
        [undefined],
    ])('getRating_givenNoScore%s_returnsNone', (score) => {
        // Act
        const rating = EnemyVisualMainEnemyWorth.getRating(score);

        // Assert
        expect(rating).toBe('none');
    });
});

describe('EnemyVisualMainEnemyWorth.formatScore', () => {
    test.each([
        [1.24, '+1.2'],
        [-0.25, '-0.3'],
        [-0.04, '0.0'],
        [null, ''],
    ])('formatScore_givenScore%s_returns%s', (score, expectedText) => {
        // Act
        const text = EnemyVisualMainEnemyWorth.formatScore(score);

        // Assert
        expect(text).toBe(expectedText);
    });
});

describe('EnemyVisualMainEnemyWorth', () => {
    test('constructor_givenRouteContext_ratesTheBracketOfTheRouteKeyLevel', () => {
        // Arrange
        const mapContext = makeMapContext(MapContextDungeonRoute, {levelMin: 4});

        // Act
        const visual = makeWorthVisual(mapContext);

        // Assert
        expect(visual.iconName).toBe('worth_great');
    });

    test('constructor_givenContextWithoutRoute_ratesTheBracketWithTheMostRuns', () => {
        // Arrange
        const mapContext = makeMapContext(MapContext, {levelMin: 4});

        // Act
        const visual = makeWorthVisual(mapContext);

        // Assert
        expect(visual.iconName).toBe('worth_poor');
    });

    test('constructor_givenNpcWithoutScore_ratesNone', () => {
        // Arrange
        const mapContext = makeMapContext(MapContextDungeonRoute, {levelMin: 4, npcWorthScores: {}});

        // Act
        const visual = makeWorthVisual(mapContext);

        // Assert
        expect(visual.iconName).toBe('worth_none');
    });

    test('setLevelMin_givenAKeyLevelInAnotherBracket_rebuildsTheVisualInThatBracketsRating', () => {
        // Arrange
        const mapContext = /** @type {MapContextDungeonRoute} */ (makeMapContext(MapContextDungeonRoute, {levelMin: 4}));
        const visual = makeWorthVisual(mapContext);

        // Act
        mapContext.setLevelMin(9);

        // Assert
        expect(visual.iconName).toBe('worth_poor');
        expect(visual.enemyvisual.buildVisual).toHaveBeenCalledTimes(1);
    });

    test('getCanvasContent_givenScore_drawsTheFormattedScore', () => {
        // Arrange
        const mapContext = makeMapContext(MapContextDungeonRoute, {levelMin: 4});
        const visual = makeWorthVisual(mapContext);
        visual._getTextWidth = (textLength) => 20 + textLength;

        // Act
        const content = visual.getCanvasContent();

        // Assert
        expect(content).toEqual({
            classes: 'enemy_icon_npc_enemy_worth_inner',
            imageUrl: null,
            text: {value: '+1.5', classes: 'my-auto w-100', fontSize: 24},
        });
    });

    test('getCanvasContent_givenNoScore_drawsNoText', () => {
        // Arrange
        const mapContext = makeMapContext(MapContextDungeonRoute, {levelMin: 4, npcWorthScores: {}});
        const visual = makeWorthVisual(mapContext);

        // Act
        const content = visual.getCanvasContent();

        // Assert
        expect(content.text).toBeNull();
    });
});
