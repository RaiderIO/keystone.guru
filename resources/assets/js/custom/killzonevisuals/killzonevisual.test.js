// ---------------------------------------------------------------------------
// KillZoneVisual draws a pull's outline and label from what its owner tells it. Leaflet, the map states and the
// Handlebars template are recording stand-ins, the outline is stubbed on the real KillZoneGeometry, and the owner and
// map are hand-rolled fakes.
// ---------------------------------------------------------------------------
import {CHAINED_PULL_PANE, c} from '../constants.ts';
import {MapContextLiveSession} from '../mapcontext/mapcontextlivesession.ts';
import {rawMapContext} from '../../test/fixtures/rawMapContext.js';
import {KillZoneGeometry} from './killzonegeometry.ts';
import {KillZoneVisual} from './killzonevisual.ts';

const {signalsOf} = require('../../test/signals');

/**
 * A layer that records what was bound to it and lets a test fire its click handler.
 */
class FakePathLayer {
    constructor(type, latLngs, options) {
        this.type = type;
        this.latLngs = latLngs;
        this.options = options;
        this.tooltip = null;
        this.unbindTooltipCalls = 0;
        this.handlers = {};
    }

    bindTooltip(content, options) {
        this.tooltip = {content: content, options: options};
    }

    unbindTooltip() {
        this.unbindTooltipCalls++;
        this.tooltip = null;
    }

    on(event, handler) {
        this.handlers[event] = handler;
    }
}

class FakeLayerGroup {
    constructor() {
        this.layers = [];
        this.zIndex = null;
    }

    addLayer(layer) {
        this.layers.push(layer);
    }

    removeLayer(layer) {
        this.layers = this.layers.filter((candidate) => candidate !== layer);
    }

    setZIndex(zIndex) {
        this.zIndex = zIndex;
    }
}

global.L = {
    LayerGroup: FakeLayerGroup,
    polygon: (latLngs, options) => new FakePathLayer('polygon', latLngs, options),
    polyline: {antPath: (latLngs, options) => new FakePathLayer('antPath', latLngs, options)},
};

class FakeMapState {
    constructor(map, mapObject = null) {
        this.map = map;
        this.mapObject = mapObject;
    }

    getMapObject() {
        return this.mapObject;
    }
}

global.EnemySelection = class EnemySelection extends FakeMapState {
    static SIGNALS = signalsOf('EnemySelection');
};
global.EditKillZoneEnemySelection = class EditKillZoneEnemySelection extends EnemySelection {
};
global.ViewKillZoneEnemySelection = class ViewKillZoneEnemySelection extends EnemySelection {
};
global.SelectKillZoneEnemySelectionOverpull = class SelectKillZoneEnemySelectionOverpull extends EnemySelection {
};
global.EditMapState = class EditMapState extends FakeMapState {
};
global.DeleteMapState = class DeleteMapState extends FakeMapState {
};
global.RaidMarkerSelectMapState = class RaidMarkerSelectMapState extends FakeMapState {
};
global.$.extend = (target, ...sources) => Object.assign(target, ...sources);
global.Handlebars = {
    templates: {
        map_killzone_tooltip: (data) => `${data.tooltipText}|${data.pull_color}|${data.spells.length}`,
        map_chip: (data) => `chip ${data.tooltipText}|${data.pull_color}`,
    },
};

let currentMapContext = {};
global.getState = () => ({getMapContext: () => currentMapContext, isMapAdmin: () => false});

beforeEach(() => {
    vi.stubGlobal('isUserAdmin', false);
    vi.stubGlobal('csrfToken', 'csrf');
    // Pushes every point out by the margin, so a test can tell the outline from its points
    vi.spyOn(KillZoneGeometry, 'getOutline').mockImplementation((latLngs, margin) =>
        latLngs.length <= 1 ? null : latLngs.map(([lat, lng]) => [lat - margin, lng + margin])
    );
});

afterEach(() => {
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
});

/**
 * @param {Object} options
 * @returns {Object}
 */
function makeFakeMap(options = {}) {
    const panes = {};

    return {
        leafletMap: {
            getPane: (name) => panes[name],
            createPane: (name) => (panes[name] = {style: {}}),
        },
        options: {edit: false, noUI: false, ...options},
        mapState: null,
        getMapState() {
            return this.mapState;
        },
        setMapState: vi.fn(function (mapState) {
            this.mapState = mapState;
        }),
    };
}

/**
 * @param {Object} overrides
 * @returns {KillZoneVisualOwner}
 */
function makeFakeOwner(overrides = {}) {
    return {
        id: 5,
        parentLayerGroup: new FakeLayerGroup(),
        getVisualLayerGroup() {
            return this.parentLayerGroup;
        },
        getVisualPoints: () => ({latLngs: [[-10, 10], [-20, 20], [-10, 30]], labelDirection: 'center'}),
        getVisualMargin: () => 2,
        getVisualPolygonOptions: () => ({color: '#ff0000', fillColor: '#ff0000', weight: 2}),
        getVisualLabel: () => ({text: '3', color: '#ff0000', spells: [{id: 1}]}),
        ...overrides,
    };
}

describe('KillZoneVisual.redraw', () => {
    it('redraw_givenPoints_addsTheOutlineWithTheOwnersStyleToTheOwnersLayerGroup', () => {
        // Arrange
        const owner = makeFakeOwner();
        const visual = new KillZoneVisual(makeFakeMap(), owner);

        // Act
        visual.redraw();

        // Assert
        expect(owner.parentLayerGroup.layers).toEqual([visual.enemyConnectionsLayerGroup]);
        expect(visual.enemyConnectionsLayerGroup.layers).toEqual([visual.enemiesLayer]);
        expect(visual.enemyConnectionsLayerGroup.zIndex).toBe(-1000);
        expect(visual.enemiesLayer.type).toBe('polygon');
        expect(visual.enemiesLayer.latLngs).toEqual([[-12, 12], [-22, 22], [-12, 32]]);
        expect(visual.enemiesLayer.options).toEqual({color: '#ff0000', fillColor: '#ff0000', weight: 2});
    });

    it('redraw_givenPoints_bindsTheOwnersLabelInTheLabelDirection', () => {
        // Arrange
        const owner = makeFakeOwner({
            getVisualPoints: () => ({latLngs: [[-10, 10], [-9.9, 10.1]], labelDirection: 'right'}),
        });
        const visual = new KillZoneVisual(makeFakeMap(), owner);

        // Act
        visual.redraw();

        // Assert
        expect(visual.enemiesLayer.tooltip).toEqual({
            content: '3|#ff0000|1',
            options: {direction: 'right', className: 'leaflet-tooltip-killzone-index', permanent: true},
        });
    });

    it('redraw_givenTooFewPoints_drawsNoOutline', () => {
        // Arrange
        const owner = makeFakeOwner({getVisualPoints: () => ({latLngs: [], labelDirection: 'center'})});
        const visual = new KillZoneVisual(makeFakeMap(), owner);

        // Act
        visual.redraw();

        // Assert
        expect(visual.enemiesLayer).toBeNull();
        expect(visual.enemyConnectionsLayerGroup.layers).toEqual([]);
    });

    it('redraw_givenAlreadyDrawn_replacesThePreviousOutline', () => {
        // Arrange
        const owner = makeFakeOwner();
        const visual = new KillZoneVisual(makeFakeMap(), owner);
        visual.redraw();
        const previousLayerGroup = visual.enemyConnectionsLayerGroup;

        // Act
        visual.redraw();

        // Assert
        expect(visual.enemyConnectionsLayerGroup).not.toBe(previousLayerGroup);
        expect(owner.parentLayerGroup.layers).toEqual([visual.enemyConnectionsLayerGroup]);
        expect(previousLayerGroup.layers).toEqual([]);
    });

    it('redraw_givenThePullIsSelected_drawsAnAntPathWithoutLabel', () => {
        // Arrange
        const owner = makeFakeOwner({
            getVisualPolygonOptions: () => ({color: '#000000', fillColor: '#000000'}),
        });
        const map = makeFakeMap();
        map.mapState = new EditKillZoneEnemySelection(map, {id: owner.id});
        const visual = new KillZoneVisual(map, owner);

        // Act
        visual.redraw();

        // Assert
        expect(visual.enemiesLayer.type).toBe('antPath');
        expect(visual.enemiesLayer.options).toEqual({
            color: '#000000',
            fillColor: '#000000',
            ...c.map.killzone.polygonOptionsSelected,
            pulseColor: c.map.killzone.polygonOptionsSelected.pulseColorLight,
        });
        expect(visual.enemiesLayer.tooltip).toBeNull();
    });

    it('redraw_givenAnotherPullIsSelected_drawsAPolygonWithLabel', () => {
        // Arrange
        const owner = makeFakeOwner();
        const map = makeFakeMap();
        map.mapState = new EditKillZoneEnemySelection(map, {id: owner.id + 1});
        const visual = new KillZoneVisual(map, owner);

        // Act
        visual.redraw();

        // Assert
        expect(visual.enemiesLayer.type).toBe('polygon');
        expect(visual.enemiesLayer.tooltip).not.toBeNull();
    });
});

describe('KillZoneVisual.setChained', () => {
    const bordersOf = (visual) => visual.enemyConnectionsLayerGroup.layers.filter(layer => layer.options.pane === CHAINED_PULL_PANE);

    it('setChained_givenADrawnPull_addsABorderAroundTheOutlineAndKeepsTheOutline', () => {
        // Arrange
        const visual = new KillZoneVisual(makeFakeMap(), makeFakeOwner());
        visual.redraw();
        const outline = visual.enemiesLayer;

        // Act
        visual.setChained(true);

        // Assert
        expect(visual.enemiesLayer).toBe(outline);
        expect(outline.options.color).toBe('#ff0000');
        expect(bordersOf(visual)).toHaveLength(1);
        expect(bordersOf(visual)[0].latLngs).toEqual(outline.latLngs);
        expect(bordersOf(visual)[0].options.weight).toBeGreaterThan(outline.options.weight);
    });

    it('setChained_givenNoLongerChained_removesTheBorderOnly', () => {
        // Arrange
        const visual = new KillZoneVisual(makeFakeMap(), makeFakeOwner());
        visual.redraw();
        visual.setChained(true);
        const bordersBefore = bordersOf(visual).length;

        // Act
        visual.setChained(false);

        // Assert
        expect(bordersBefore).toBe(1);
        expect(visual.enemyConnectionsLayerGroup.layers).toEqual([visual.enemiesLayer]);
    });

    it('redraw_givenAChainedPullWithOtherEnemies_movesTheBorderAlong', () => {
        // Arrange
        let latLngs = [[-10, 10], [-20, 20], [-10, 30]];
        const visual = new KillZoneVisual(makeFakeMap(), makeFakeOwner({getVisualPoints: () => ({latLngs, labelDirection: 'center'})}));
        visual.redraw();
        visual.setChained(true);
        const previousLayerGroup = visual.enemyConnectionsLayerGroup;

        // Act
        latLngs = [[-50, 50], [-60, 60], [-50, 70]];
        visual.redraw();

        // Assert
        expect(previousLayerGroup.layers).toEqual([]);
        expect(bordersOf(visual).map(layer => layer.latLngs)).toEqual([[[-52, 52], [-62, 62], [-52, 72]]]);
    });

    it('setChained_givenAPullThatLeftTheFloor_drawsNoBorderUntilItIsBack', () => {
        // Arrange
        const onThisFloor = [[-10, 10], [-20, 20], [-10, 30]];
        let latLngs = onThisFloor;
        const visual = new KillZoneVisual(makeFakeMap(), makeFakeOwner({getVisualPoints: () => ({latLngs, labelDirection: 'center'})}));
        visual.redraw();
        latLngs = [];
        visual.redraw();

        // Act
        visual.setChained(true);
        const onOtherFloor = bordersOf(visual).length;
        latLngs = onThisFloor;
        visual.redraw();

        // Assert
        expect(onOtherFloor).toBe(0);
        expect(bordersOf(visual)).toHaveLength(1);
    });

    it('redraw_givenASelectedChainedPull_keepsTheAntPathOnTopOfTheBorder', () => {
        // Arrange
        const owner = makeFakeOwner();
        const map = makeFakeMap();
        map.mapState = new EditKillZoneEnemySelection(map, {id: owner.id});
        const visual = new KillZoneVisual(map, owner);
        visual.setChained(true);

        // Act
        visual.redraw();

        // Assert
        expect(visual.enemiesLayer.type).toBe('antPath');
        expect(bordersOf(visual)).toHaveLength(1);
        expect(Number(map.leafletMap.getPane(CHAINED_PULL_PANE).style.zIndex)).toBeLessThan(400);
    });

    it('redraw_givenAPullThatIsNotChained_createsNoPane', () => {
        // Arrange
        const map = makeFakeMap();
        const visual = new KillZoneVisual(map, makeFakeOwner());

        // Act
        visual.redraw();

        // Assert
        expect(visual.enemiesLayer).not.toBeNull();
        expect(map.leafletMap.getPane(CHAINED_PULL_PANE)).toBeUndefined();
    });
});

describe('KillZoneVisual options', () => {
    it('redraw_givenALabelTemplateAndTooltipOptions_bindsTheLabelThroughThem', () => {
        // Arrange
        const owner = makeFakeOwner();
        const visual = new KillZoneVisual(makeFakeMap(), owner, {
            labelTemplate: 'map_chip',
            labelTooltipOptions: {direction: 'center', offset: [0, -16], className: 'chip'},
        });

        // Act
        visual.redraw();

        // Assert
        expect(visual.enemiesLayer.tooltip).toEqual({
            content: 'chip 3|#ff0000',
            options: {direction: 'center', offset: [0, -16], className: 'chip', permanent: true},
        });
    });

    it('redraw_givenNotSelectable_installsNoClickHandler', () => {
        // Arrange
        const visual = new KillZoneVisual(makeFakeMap(), makeFakeOwner(), {selectable: false});

        // Act
        visual.redraw();

        // Assert
        expect(visual.enemiesLayer.handlers).toEqual({});
    });

    it('redraw_givenNotSelectableAndAMapObjectWithTheSameIdSelected_drawsAPolygonWithLabel', () => {
        // Arrange
        const owner = makeFakeOwner();
        const map = makeFakeMap();
        map.mapState = new EditKillZoneEnemySelection(map, {id: owner.id});
        const visual = new KillZoneVisual(map, owner, {selectable: false});

        // Act
        visual.redraw();

        // Assert
        expect(visual.isSelected()).toBe(false);
        expect(visual.enemiesLayer.type).toBe('polygon');
        expect(visual.enemiesLayer.tooltip).not.toBeNull();
    });
});

describe('KillZoneVisual.remove', () => {
    it('remove_givenDrawn_takesTheOutlineOffTheOwnersLayerGroup', () => {
        // Arrange
        const owner = makeFakeOwner();
        const visual = new KillZoneVisual(makeFakeMap(), owner);
        visual.redraw();
        const layerGroup = visual.enemyConnectionsLayerGroup;

        // Act
        visual.remove();

        // Assert
        expect(owner.parentLayerGroup.layers).toEqual([]);
        expect(layerGroup.layers).toEqual([]);
        expect(visual.enemyConnectionsLayerGroup).toBeNull();
        expect(visual.enemiesLayer).toBeNull();
    });

    it('remove_givenNeverDrawn_doesNothing', () => {
        // Arrange
        const visual = new KillZoneVisual(makeFakeMap(), makeFakeOwner());

        // Act
        const act = () => visual.remove();

        // Assert
        expect(act).not.toThrow();
    });
});

describe('KillZoneVisual.bindTooltip', () => {
    it('bindTooltip_givenNoUI_bindsNoLabel', () => {
        // Arrange
        const owner = makeFakeOwner({getVisualLabel: vi.fn(() => ({text: '3', color: '#ff0000', spells: []}))});
        const visual = new KillZoneVisual(makeFakeMap({noUI: true}), owner);
        visual.redraw();

        // Act
        visual.bindTooltip();

        // Assert
        expect(visual.enemiesLayer.tooltip).toBeNull();
        expect(owner.getVisualLabel).not.toHaveBeenCalled();
    });

    it('bindTooltip_givenThePullBecameSelected_removesTheLabel', () => {
        // Arrange
        const owner = makeFakeOwner();
        const map = makeFakeMap();
        const visual = new KillZoneVisual(map, owner);
        visual.redraw();
        map.mapState = new ViewKillZoneEnemySelection(map, {id: owner.id});

        // Act
        visual.bindTooltip();

        // Assert
        expect(visual.enemiesLayer.tooltip).toBeNull();
    });

    it('bindTooltip_givenTheLabelChanged_bindsTheNewLabel', () => {
        // Arrange
        let labelText = '3';
        const owner = makeFakeOwner({getVisualLabel: () => ({text: labelText, color: '#00ff00', spells: []})});
        const visual = new KillZoneVisual(makeFakeMap(), owner);
        visual.redraw();
        labelText = '3 - 25.0%';

        // Act
        visual.bindTooltip();

        // Assert
        expect(visual.enemiesLayer.tooltip.content).toBe('3 - 25.0%|#00ff00|0');
    });
});

describe('KillZoneVisual click', () => {
    /**
     * @param {Object} map
     * @param {Object} owner
     * @returns {KillZoneVisual}
     */
    function drawAndClick(map, owner) {
        const visual = new KillZoneVisual(map, owner);
        visual.redraw();
        visual.enemiesLayer.handlers.click();
        return visual;
    }

    afterEach(() => {
        currentMapContext = {};
    });

    it('click_givenAViewMap_startsViewingThePull', () => {
        // Arrange
        const owner = makeFakeOwner();
        const map = makeFakeMap();

        // Act
        drawAndClick(map, owner);

        // Assert
        expect(map.setMapState).toHaveBeenCalledOnce();
        expect(map.mapState).toBeInstanceOf(ViewKillZoneEnemySelection);
        expect(map.mapState.getMapObject()).toBe(owner);
    });

    it('click_givenAnEditMap_startsEditingThePull', () => {
        // Arrange
        const owner = makeFakeOwner();
        const map = makeFakeMap({edit: true});

        // Act
        drawAndClick(map, owner);

        // Assert
        expect(map.mapState).toBeInstanceOf(EditKillZoneEnemySelection);
        expect(map.mapState.getMapObject()).toBe(owner);
    });

    it('click_givenALiveSessionTheUserMayMarkOverpullsIn_startsSelectingOverpulls', () => {
        // Arrange
        const owner = makeFakeOwner();
        const map = makeFakeMap();
        currentMapContext = new MapContextLiveSession(rawMapContext({mayMarkOverpulls: true}));

        // Act
        drawAndClick(map, owner);

        // Assert
        expect(map.mapState).toBeInstanceOf(SelectKillZoneEnemySelectionOverpull);
    });

    it('click_givenALiveSessionTheUserMayNotMarkOverpullsIn_startsViewingThePull', () => {
        // Arrange
        const owner = makeFakeOwner();
        const map = makeFakeMap();
        currentMapContext = new MapContextLiveSession(rawMapContext({mayMarkOverpulls: false}));

        // Act
        drawAndClick(map, owner);

        // Assert
        expect(map.mapState).toBeInstanceOf(ViewKillZoneEnemySelection);
        expect(map.mapState.getMapObject()).toBe(owner);
    });

    it('click_givenThePullIsSelected_deselectsIt', () => {
        // Arrange
        const owner = makeFakeOwner();
        const map = makeFakeMap({edit: true});
        map.mapState = new EditKillZoneEnemySelection(map, owner);

        // Act
        drawAndClick(map, owner);

        // Assert
        expect(map.setMapState).toHaveBeenCalledWith(null);
    });

    it.each([
        ['EditMapState'],
        ['DeleteMapState'],
        ['RaidMarkerSelectMapState'],
    ])('click_given%s_keepsTheMapState', (mapStateClassName) => {
        // Arrange
        const owner = makeFakeOwner();
        const map = makeFakeMap({edit: true});
        map.mapState = new globalThis[mapStateClassName](map);

        // Act
        drawAndClick(map, owner);

        // Assert
        expect(map.setMapState).not.toHaveBeenCalled();
    });
});
