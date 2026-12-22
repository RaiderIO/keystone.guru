// ---------------------------------------------------------------------------
// EnemyPatrolVisual draws an enemy patrol: its smoothed route, the dashes and arrow heads along it and its highlight.
// Leaflet's decorator is a recording stand-in, the offset comes from the real util.ts and offset-polygon, and the owner
// is a hand-rolled fake.
// ---------------------------------------------------------------------------

import offsetPolygon from 'offset-polygon';
import {c} from '../constants.ts';
import {createOffsetPolygon} from '../util.ts';
import {EnemyPatrolVisual} from './enemypatrolvisual.ts';

global.$.extend = Object.assign;

let originalL;
let originalOffsetPolygon;

beforeEach(() => {
    originalL = globalThis.L;
    originalOffsetPolygon = globalThis.offsetPolygon;
    globalThis.L = {
        polylineDecorator: vi.fn((layer, options) => ({layer, options})),
        Symbol: {
            dash: (options) => ({dash: options}),
            arrowHead: (options) => ({arrowHead: options}),
        },
    };
    globalThis.offsetPolygon = offsetPolygon;
    // The real one reads the zoom level of the map
    vi.spyOn(c.map.enemypatrol, 'arcSegments').mockImplementation((count) => count * 2);
});

afterEach(() => {
    vi.restoreAllMocks();
    globalThis.L = originalL;
    globalThis.offsetPolygon = originalOffsetPolygon;
});

/**
 * @returns {EnemyPatrolVisual}
 */
function buildVisual() {
    const layer = {setLatLngs: vi.fn(), setStyle: vi.fn(), redraw: vi.fn()};

    return new EnemyPatrolVisual(null, {getVisualLayer: () => layer});
}

describe('EnemyPatrolVisual.updateOffsetLayer', () => {
    it('updateOffsetLayer_givenARouteThatSmoothes_setsTheOffsetPointsOnTheLayer', () => {
        // Arrange
        const visual = buildVisual();
        const vertices = [{lat: -10, lng: 10}, {lat: -20, lng: 20}, {lat: -10, lng: 30}];
        const offset = createOffsetPolygon(vertices, c.map.enemypatrol.margin, 6, true);

        // Act
        const result = visual.updateOffsetLayer(vertices);

        // Assert
        expect(offset.length).toBeGreaterThan(3);
        expect(result).toBe(true);
        expect(c.map.enemypatrol.arcSegments).toHaveBeenCalledWith(3);
        expect(visual.owner.getVisualLayer().setLatLngs).toHaveBeenCalledWith(offset);
    });

    it('updateOffsetLayer_givenTooFewOffsetPoints_leavesTheLayerAlone', () => {
        // Arrange
        const visual = buildVisual();
        // A single point has nothing to offset, so it comes back on its own
        const vertices = [{lat: -10, lng: 10}];

        // Act
        const result = visual.updateOffsetLayer(vertices);

        // Assert
        expect(createOffsetPolygon(vertices, c.map.enemypatrol.margin, 2, true)).toHaveLength(1);
        expect(result).toBe(false);
        expect(visual.owner.getVisualLayer().setLatLngs).not.toHaveBeenCalled();
    });
});

describe('EnemyPatrolVisual.setHighlighted', () => {
    it('setHighlighted_givenTrue_restylesWithTheHighlightedOptions', () => {
        // Arrange
        const visual = buildVisual();
        const layer = visual.owner.getVisualLayer();

        // Act
        visual.setHighlighted(true, '#ff0000');

        // Assert
        expect(layer.setStyle).toHaveBeenCalledWith(
            {...c.map.enemypatrol.polylineOptionsHighlighted, color: '#ff0000'}
        );
        expect(layer.redraw).toHaveBeenCalledTimes(1);
    });

    it('setHighlighted_givenFalse_restylesWithTheNormalOptions', () => {
        // Arrange
        const visual = buildVisual();
        const layer = visual.owner.getVisualLayer();

        // Act
        visual.setHighlighted(false, '#00ff00');

        // Assert
        expect(layer.setStyle).toHaveBeenCalledWith({...c.map.enemypatrol.polylineOptions, color: '#00ff00'});
        expect(layer.redraw).toHaveBeenCalledTimes(1);
    });

    it('setHighlighted_givenAnything_leavesTheSharedOptionsUntouched', () => {
        // Arrange
        const visual = buildVisual();
        const highlightedOptions = structuredClone(c.map.enemypatrol.polylineOptionsHighlighted);

        // Act
        visual.setHighlighted(true, '#ff0000');

        // Assert
        expect(c.map.enemypatrol.polylineOptionsHighlighted).not.toHaveProperty('color', '#ff0000');
        expect(c.map.enemypatrol.polylineOptionsHighlighted).toEqual(highlightedOptions);
    });
});

describe('EnemyPatrolVisual.createDecorator', () => {
    it('createDecorator_givenAColor_drawsDashesAndArrowHeadsInThatColor', () => {
        // Arrange
        const visual = buildVisual();
        const decoratorOptions = c.map.enemypatrol.polylineDecoratorOptions;

        // Act
        const decorator = visual.createDecorator('#123456');

        // Assert
        expect(decorator.layer).toBe(visual.owner.getVisualLayer());
        expect(decorator.options.patterns).toEqual([
            {offset: 12, repeat: 25, symbol: {dash: {pixelSize: 10, pathOptions: {...decoratorOptions, color: '#123456'}}}},
            {offset: 25, repeat: 50, symbol: {arrowHead: {pixelSize: 12, pathOptions: {...decoratorOptions, weight: 0, color: '#123456'}}}},
        ]);
    });
});
