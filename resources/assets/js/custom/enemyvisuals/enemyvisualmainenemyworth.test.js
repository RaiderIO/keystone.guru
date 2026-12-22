import {MapContext} from '../mapcontext/mapcontext.ts';
import {MapContextDungeonRoute} from '../mapcontext/mapcontextdungeonroute.ts';
import {Signalable} from '../signalable.ts';
import {EnemyVisual} from './enemyvisual.ts';
import {EnemyVisualMain} from './enemyvisualmain.ts';
import {EnemyVisualMainEnemyWorth} from './enemyvisualmainenemyworth.ts';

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
 * @param {Boolean} isBoss
 * @returns {EnemyVisualMainEnemyWorth}
 */
function makeWorthVisual(mapContext, isBoss = false) {
    globalThis.getState = () => ({getMapContext: () => mapContext, isMapAdmin: () => false});

    const enemyVisual = Object.create(EnemyVisual.prototype);
    enemyVisual.buildVisual = vi.fn();
    enemyVisual.map = {options: {assetsBaseUrl: 'https://assets.example'}};
    enemyVisual.enemy = {
        id: 1,
        npc: {id: NPC_ID, enemy_portrait_url: 'images/enemyportraits/42.png'},
        enemy_patrol_id: null,
        register: () => {
        },
        getStateOverlay: () => null,
        isBossNpc: () => isBoss,
    };

    return new EnemyVisualMainEnemyWorth(enemyVisual);
}

/**
 * @param {EnemyVisualMainEnemyWorth} visual
 * @param {Number} width In pixels
 */
function setMarkerWidth(visual, width) {
    visual.getSize = () => ({iconSize: [width, width]});
    visual.enemyvisual.mainVisual = visual;
}

afterEach(() => {
    globalThis.getState = () => false;
    vi.unstubAllGlobals();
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
        setMarkerWidth(visual, 40);

        // Act
        const content = visual.getCanvasContent();

        // Assert
        expect(content).toEqual({
            classes: 'enemy_icon_npc_enemy_worth_inner',
            imageUrl: null,
            text: {value: '+1.5', classes: 'my-auto w-100', fontSize: 18},
        });
    });

    test('getCanvasContent_givenNoScore_drawsNoText', () => {
        // Arrange
        const mapContext = makeMapContext(MapContextDungeonRoute, {levelMin: 4, npcWorthScores: {}});
        const visual = makeWorthVisual(mapContext);
        setMarkerWidth(visual, 40);

        // Act
        const content = visual.getCanvasContent();

        // Assert
        expect(content.text).toBeNull();
    });

    test('getCanvasContent_givenBoss_drawsThePortraitInsteadOfAScore', () => {
        // Arrange
        const visual = makeWorthVisual(makeMapContext(MapContextDungeonRoute, {levelMin: 4}), true);
        setMarkerWidth(visual, 40);

        // Act
        const content = visual.getCanvasContent();

        // Assert
        expect(content).toEqual({
            classes: 'enemy_icon_npc_enemy_portrait_inner',
            imageUrl: 'https://assets.example/images/enemyportraits/42.png',
            text: null,
        });
    });

    test.each([
        [true, 'enemy_icon_npc_enemy_portrait', 'portrait https://assets.example/images/enemyportraits/42.png'],
        [false, 'enemy_icon_npc_enemy_worth', 'score +1.5'],
    ])('_getTemplateData_givenBoss%s_fillsTheDomMarkerWith%s', (isBoss, expectedClass, expectedHtml) => {
        // Arrange
        globalThis.$ = globalThis.jQuery = require('jquery');
        const visual = makeWorthVisual(makeMapContext(MapContextDungeonRoute, {levelMin: 4}), isBoss);
        setMarkerWidth(visual, 40);
        vi.spyOn(EnemyVisualMain.prototype, '_getTemplateData').mockReturnValue({id: 1, main_visual_outer_classes: 'aggressive'});
        vi.stubGlobal('isUserAdmin', false);
        vi.stubGlobal('csrfToken', '');
        vi.stubGlobal('Handlebars', {
            templates: {
                map_enemy_visual_enemy_portrait_template: (data) => `portrait ${data.enemy_portrait_url}`,
                map_enemy_visual_enemy_worth_template: (data) => `score ${data.display_text}`,
            },
        });

        // Act
        const data = visual._getTemplateData();

        // Assert
        expect(data.main_visual_outer_classes.split(' ')).toContain(expectedClass);
        expect(data.main_visual_html).toBe(expectedHtml);
    });

    test.each([
        [17, 8],
        [16, null],
        [12, null],
    ])('getCanvasContent_givenMarkerOf%spx_drawsAReadableScoreOrNone', (markerWidth, expectedFontSize) => {
        // Arrange
        const visual = makeWorthVisual(makeMapContext(MapContextDungeonRoute, {levelMin: 4}));
        setMarkerWidth(visual, markerWidth);

        // Act
        const content = visual.getCanvasContent();

        // Assert
        expect(content.text?.fontSize ?? null).toBe(expectedFontSize);
    });

    test.each([
        [40, '18px'],
        [12, '0px'],
    ])('refreshSize_givenMarkerOf%spx_sizesTheDomScoreTo%s', (markerWidth, expectedFontSize) => {
        // Arrange
        globalThis.$ = globalThis.jQuery = require('jquery');
        document.body.innerHTML = '<div id="map_enemy_visual_1_enemy_worth" style="font-size: 30px;"></div>';
        const visual = makeWorthVisual(makeMapContext(MapContextDungeonRoute, {levelMin: 4}));
        setMarkerWidth(visual, markerWidth);

        // Act
        visual.refreshSize();

        // Assert
        expect(document.getElementById('map_enemy_visual_1_enemy_worth').style.fontSize).toBe(expectedFontSize);
        document.body.innerHTML = '';
    });
});
