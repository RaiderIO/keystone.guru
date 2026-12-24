// ---------------------------------------------------------------------------
// RouteOverlay draws one route from its map context JSON. Leaflet's layers are recording stand-ins apart from the
// real RouteOverlayPolyline, the pull visual's redraw and remove are recorded on the real KillZoneVisual, and the
// state hands out a floor the test can switch.
// ---------------------------------------------------------------------------
import {KillZoneVisual} from '../killzonevisuals/killzonevisual.ts';
import {RouteOverlay} from './routeoverlay.ts';
import {RouteOverlayPolyline} from './routeoverlaypolyline.ts';

const {fakeEmitterOf} = require('../../test/signals');

class FakeLayerGroup {
    constructor() {
        this.layers = [];
    }

    addLayer(layer) {
        this.layers.push(layer);
    }

    removeLayer(layer) {
        this.layers = this.layers.filter(candidate => candidate !== layer);
    }
}

class FakeLayer {
    constructor(type, latLngs, options) {
        this.type = type;
        this.latLngs = latLngs;
        this.options = options;
        this.tooltip = null;
    }

    bindTooltip(content, options) {
        this.tooltip = {content: content, options: options};
    }
}

// Replace these members of the real Leaflet for each test; RouteOverlayPolyline needs the rest of it
const fakeLeaflet = {
    LayerGroup: FakeLayerGroup,
    polygon: (latLngs, options) => new FakeLayer('polygon', latLngs, options),
    polylineDecorator: (line, options) => new FakeLayer('decorator', line, options),
    Symbol: {arrowHead: (options) => ({arrowHead: options})},
    circleMarker: (latLng, options) => new FakeLayer('circleMarker', latLng, options),
    marker: (latLng, options) => new FakeLayer('marker', latLng, options),
    divIcon: (options) => ({options}),
};

let originalLeaflet = {};
/** @type {KillZoneVisual[]} Every pull visual drawn, in the order it was first drawn */
let madeVisuals = [];
global.getLeafletIcon = (mapIconType) => ({icon: mapIconType});

const stateSignals = fakeEmitterOf('StateManager');
let currentFloorId = 1;
global.getState = () => ({
    getCurrentFloor: () => ({id: currentFloorId}),
    getMapContext: () => ({getMapIconType: (id) => ({id: id})}),
    register: stateSignals.register.bind(stateSignals),
    unregister: stateSignals.unregister.bind(stateSignals),
});


/**
 * @returns {Object}
 */
function makeFakeMap() {
    const leafletMap = {
        on() {},
        whenReady() {},
        layers: [],
        panes: {},
        addLayer(layer) {
            this.layers.push(layer);
        },
        removeLayer(layer) {
            this.layers = this.layers.filter(candidate => candidate !== layer);
        },
        getPane(name) {
            return this.panes[name];
        },
        createPane(name) {
            this.panes[name] = document.createElement('div');

            return this.panes[name];
        },
    };

    return {leafletMap: leafletMap};
}

/**
 * @param {Object} overrides
 * @returns {Object} A route's map context
 */
function makeDungeonRoute(overrides = {}) {
    return {
        publicKey: 'abc',
        title: 'My route',
        authorName: 'Author',
        url: 'https://keystone.guru/route/abc',
        enemyForces: 300,
        killZones: [
            {id: 10, index: 1, floor_id: 1, lat: -10, lng: 10, enemies: [1, 2]},
            {id: 11, index: 2, floor_id: null, lat: null, lng: null, enemies: [2, 3]},
        ],
        killZonePaths: [
            [{lat: -10, lng: 10, floor_id: 1}, {lat: -20, lng: 20, floor_id: 1}],
            [{lat: -20, lng: 20, floor_id: 1}, {lat: -30, lng: 30, floor_id: 2}, {lat: -40, lng: 40, floor_id: 2}],
        ],
        paths: [],
        brushlines: [],
        arrows: [],
        mapIcons: [],
        ...overrides,
    };
}

/**
 * @param {Object} dungeonRoute
 * @param {Number} slot
 * @param {Boolean} active
 * @returns {{overlay: RouteOverlay, map: Object}}
 */
function makeOverlay(dungeonRoute = makeDungeonRoute(), slot = 1, active = true) {
    const map = makeFakeMap();
    const overlay = new RouteOverlay(map, dungeonRoute, {slot: slot, color: '#56B4E9', dashArray: '10 6', chipAngle: -90}, active);

    return {overlay, map};
}

/**
 * @param {RouteOverlay} overlay
 * @param {String} type
 * @returns {Object[]}
 */
function layersOfType(overlay, type) {
    if (type === 'polyline') {
        return overlay.layerGroup.layers.filter(layer => layer instanceof RouteOverlayPolyline);
    }

    return overlay.layerGroup.layers.filter(layer => layer.type === type);
}

/**
 * @param {RouteOverlayPolyline} line
 * @returns {Array} [lat, lng] pairs
 */
function latLngsOf(line) {
    return line.getLatLngs().map(latLng => [latLng.lat, latLng.lng]);
}

beforeEach(() => {
    madeVisuals = [];
    currentFloorId = 1;
    stateSignals._signals = new Map();
    originalLeaflet = {};
    for (const key of Object.keys(fakeLeaflet)) {
        originalLeaflet[key] = L[key];
        L[key] = fakeLeaflet[key];
    }
    vi.spyOn(KillZoneVisual.prototype, 'redraw').mockImplementation(function () {
        this.redrawCount = (this.redrawCount ?? 0) + 1;
        if (!madeVisuals.includes(this)) {
            madeVisuals.push(this);
        }
    });
    vi.spyOn(KillZoneVisual.prototype, 'remove').mockImplementation(function () {
        this.removed = true;
    });
});

afterEach(() => {
    vi.restoreAllMocks();
    for (const [key, original] of Object.entries(originalLeaflet)) {
        if (original === undefined) {
            delete L[key];
        } else {
            L[key] = original;
        }
    }
});

describe('RouteOverlay drawing', () => {
    it('constructor_givenActive_putsTheLayerGroupOnTheMapAndDrawsEveryPullUnselectable', () => {
        // Arrange
        const dungeonRoute = makeDungeonRoute();

        // Act
        const {overlay, map} = makeOverlay(dungeonRoute);

        // Assert
        expect(map.leafletMap.layers).toEqual([overlay.layerGroup]);
        expect(Object.keys(map.leafletMap.panes)).toEqual(['routeoverlay1', 'routeoverlaylabel1']);
        expect(map.leafletMap.panes.routeoverlay1.classList.contains('route_overlay_pane')).toBe(true);
        expect(map.leafletMap.panes.routeoverlaylabel1.classList.contains('route_overlay_label_pane')).toBe(true);
        expect(overlay.isShown()).toBe(true);
        expect(madeVisuals.map(visual => visual.owner.killZone)).toEqual(dungeonRoute.killZones);
        madeVisuals.forEach(visual => {
            expect(visual.redrawCount).toBe(1);
            expect(visual._selectable).toBe(false);
            expect(visual._labelTemplate).toBe('map_route_overlay_pull_chip');
            expect(visual._labelTooltipOptions).toEqual(visual.owner.getLabelTooltipOptions());
        });
    });

    it('constructor_givenInactive_drawsNothing', () => {
        // Act
        const {overlay, map} = makeOverlay(makeDungeonRoute(), 1, false);

        // Assert
        expect(map.leafletMap.layers).toEqual([]);
        expect(overlay.isShown()).toBe(false);
        expect(madeVisuals).toEqual([]);
    });

    it('draw_givenPathSegmentsOnSeveralFloors_drawsOnlyTheCurrentFloorsPartOffsetForTheSlot', () => {
        // Act
        const {overlay} = makeOverlay(makeDungeonRoute(), 0);

        // Assert
        const lines = layersOfType(overlay, 'polyline');
        expect(lines.map(latLngsOf)).toEqual([[[-10, 10], [-20, 20]]]);
        expect(lines[0].options).toMatchObject({
            color: '#56B4E9',
            dashArray: '10 6',
            weight: 3,
            offset: -8,
            interactive: false,
            pane: 'routeoverlay0',
        });
    });

    it('draw_givenATransportSegmentThatLeavesTheFloorAndReturns_drawsEachRunOnTheFloorAsItsOwnLine', () => {
        // Arrange
        const dungeonRoute = makeDungeonRoute({
            killZonePaths: [
                {
                    points: [
                        {lat: -1, lng: 1, floor_id: 1},
                        {lat: -2, lng: 2, floor_id: 1},
                        {lat: -3, lng: 3, floor_id: 2},
                        {lat: -4, lng: 4, floor_id: 1},
                        {lat: -5, lng: 5, floor_id: 1},
                    ],
                    transport: true,
                },
            ],
        });

        // Act
        const {overlay} = makeOverlay(dungeonRoute, 0);

        // Assert
        expect(layersOfType(overlay, 'polyline').map(latLngsOf)).toEqual([
            [[-1, 1], [-2, 2]],
            [[-4, 4], [-5, 5]],
        ]);
    });

    it('draw_givenPathsBrushlinesAndArrows_drawsThoseOnTheFloorInTheRoutesColour', () => {
        // Arrange
        const polyline = (weight) => ({weight: weight, color: '#ff0000', vertices_json: '[{"lat":-1,"lng":1},{"lat":-2,"lng":2}]'});
        const dungeonRoute = makeDungeonRoute({
            killZonePaths: [],
            paths: [{floor_id: 1, polyline: polyline(5)}, {floor_id: 2, polyline: polyline(5)}],
            brushlines: [{floor_id: 1, polyline: polyline(2)}],
            arrows: [{floor_id: 1, polyline: polyline(4)}],
        });

        // Act
        const {overlay} = makeOverlay(dungeonRoute, 0);

        // Assert: only the path is offset; brushlines and arrows are drawn where they were drawn
        const lines = layersOfType(overlay, 'polyline');
        expect(lines.map(line => [line.options.weight, line.options.offset, line.options.color])).toEqual([
            [5, -8, '#56B4E9'],
            [2, 0, '#56B4E9'],
            [4, 0, '#56B4E9'],
        ]);
        const decorators = layersOfType(overlay, 'decorator');
        expect(decorators).toHaveLength(1);
        expect(decorators[0].latLngs).toBe(lines[2]);
        expect(decorators[0].options.patterns[0].symbol.arrowHead.pathOptions.color).toBe('#56B4E9');
        expect(decorators[0].options.patterns[0].symbol.arrowHead.pathOptions.pane).toBe('routeoverlay0');
        expect(lines.map(line => line.options.pane)).toEqual(['routeoverlay0', 'routeoverlay0', 'routeoverlay0']);
    });

    it('draw_givenPolygons_drawsThoseOnTheFloorInTheRoutesColourWithTheirOwnFill', () => {
        // Arrange
        const polyline = {weight: 2, color: '#ff0000', vertices_json: '[{"lat":-1,"lng":1},{"lat":-2,"lng":2},{"lat":-3,"lng":1}]'};
        const dungeonRoute = makeDungeonRoute({
            killZones: [],
            killZonePaths: [],
            polygons: [{floor_id: 1, fill_opacity: 30, polyline: polyline}, {floor_id: 2, fill_opacity: 30, polyline: polyline}],
        });

        // Act
        const {overlay} = makeOverlay(dungeonRoute, 0);

        // Assert
        const polygons = layersOfType(overlay, 'polygon');
        expect(polygons).toHaveLength(1);
        expect(polygons[0].latLngs).toEqual([[-1, 1], [-2, 2], [-3, 1]]);
        expect(polygons[0].options).toMatchObject({color: '#56B4E9', weight: 2, fillOpacity: 0.3, pane: 'routeoverlay0'});
    });

    it('draw_givenMapTexts_drawsThoseOnTheFloorInTheRoutesColour', () => {
        // Arrange
        const style = {text: 'Wait <b>here</b>', color: '#ff0000', font_size: 16, align: 'left', background: false, rotation: null};
        const dungeonRoute = makeDungeonRoute({
            killZones: [],
            killZonePaths: [],
            mapIcons: [],
            mapTexts: [{...style, floor_id: 1, lat: -1, lng: 2}, {...style, floor_id: 2, lat: -3, lng: 4}],
        });

        // Act
        const {overlay} = makeOverlay(dungeonRoute, 0);

        // Assert
        const markers = layersOfType(overlay, 'marker');
        expect(markers).toHaveLength(1);
        expect(markers[0].latLngs).toEqual([-1, 2]);
        expect(markers[0].options).toMatchObject({interactive: false, pane: overlay.getLabelPane()});
        const label = markers[0].options.icon.options.html.querySelector('.map_text_label');
        expect(label.textContent).toBe('Wait <b>here</b>');
        expect(label.style.color).toBe('rgb(86, 180, 233)');
    });

    it('draw_givenPathsOfAnotherSlot_offsetsThemLikeThePullPaths', () => {
        // Arrange
        const dungeonRoute = makeDungeonRoute({
            killZonePaths: [],
            paths: [{floor_id: 1, polyline: {weight: 5, vertices_json: '[{"lat":-1,"lng":1},{"lat":-2,"lng":2}]'}}],
        });

        // Act
        const {overlay} = makeOverlay(dungeonRoute, 4);

        // Assert
        expect(layersOfType(overlay, 'polyline')[0].options.offset).toBe(8);
    });

    it('draw_givenAMapIconWithAComment_ringsItAndShowsTheCommentAsText', () => {
        // Arrange
        const dungeonRoute = makeDungeonRoute({
            killZonePaths: [],
            mapIcons: [
                {floor_id: 1, map_icon_type_id: 7, lat: -5, lng: 5, comment: '<b>Lust</b> here'},
                {floor_id: 2, map_icon_type_id: 7, lat: -6, lng: 6, comment: ''},
            ],
        });

        // Act
        const {overlay} = makeOverlay(dungeonRoute);

        // Assert
        const markers = layersOfType(overlay, 'marker');
        expect(markers).toHaveLength(1);
        expect(markers[0].options.icon).toEqual({icon: {id: 7}});
        expect(markers[0].tooltip.content).toBeInstanceOf(Text);
        expect(markers[0].tooltip.content.textContent).toBe('<b>Lust</b> here');
        expect(layersOfType(overlay, 'circleMarker')[0].options.color).toBe('#56B4E9');
        expect(markers[0].options.pane).toBe('routeoverlaylabel1');
        expect(layersOfType(overlay, 'circleMarker')[0].options.pane).toBe('routeoverlay1');
    });

    it('draw_givenAMapIconWithoutAComment_drawsItUninteractive', () => {
        // Arrange
        const dungeonRoute = makeDungeonRoute({
            killZonePaths: [],
            mapIcons: [{floor_id: 1, map_icon_type_id: 7, lat: -5, lng: 5, comment: '  '}],
        });

        // Act
        const {overlay} = makeOverlay(dungeonRoute);

        // Assert
        const marker = layersOfType(overlay, 'marker')[0];
        expect(marker.options.interactive).toBe(false);
        expect(marker.tooltip).toBeNull();
    });
});

describe('RouteOverlay emphasis', () => {
    /**
     * @param {Object} map
     * @param {Number} slot
     * @returns {String[][]} The emphasis classes of the slot's line and label pane
     */
    function emphasisClasses(map, slot) {
        return [`routeoverlay${slot}`, `routeoverlaylabel${slot}`].map(name => [...map.leafletMap.panes[name].classList]
            .filter(className => className.startsWith('route_overlay_pane_')));
    }

    it('setEmphasis_givenEachState_marksBothPanesOfTheSlot', () => {
        // Arrange
        const {overlay, map} = makeOverlay();

        // Act
        overlay.setEmphasis('emphasised');
        const emphasised = emphasisClasses(map, 1);
        overlay.setEmphasis('dimmed');
        const dimmed = emphasisClasses(map, 1);
        overlay.setEmphasis(null);
        const neither = emphasisClasses(map, 1);

        // Assert
        expect(emphasised).toEqual([['route_overlay_pane_emphasised'], ['route_overlay_pane_emphasised']]);
        expect(dimmed).toEqual([['route_overlay_pane_dimmed'], ['route_overlay_pane_dimmed']]);
        expect(neither).toEqual([[], []]);
        expect(overlay.getEmphasis()).toBeNull();
    });

    it('constructor_givenAPaneTheSlotsEarlierRouteLeftDimmed_clearsIt', () => {
        // Arrange
        const {overlay, map} = makeOverlay();
        overlay.setEmphasis('dimmed');

        // Act
        new RouteOverlay(map, makeDungeonRoute({publicKey: 'def'}), overlay.getStyle(), true);

        // Assert
        expect(emphasisClasses(map, 1)).toEqual([[], []]);
    });

    it('cleanup_givenAnEmphasisedRoute_clearsItsPanes', () => {
        // Arrange
        const {overlay, map} = makeOverlay();
        overlay.setEmphasis('emphasised');

        // Act
        overlay.cleanup();

        // Assert
        expect(emphasisClasses(map, 1)).toEqual([[], []]);
    });
});

describe('RouteOverlay visibility', () => {
    it('setVisible_givenFalse_takesEverythingOffTheMap', () => {
        // Arrange
        const {overlay, map} = makeOverlay();
        const visuals = [...madeVisuals];

        // Act
        overlay.setVisible(false);

        // Assert
        expect(map.leafletMap.layers).toEqual([]);
        expect(overlay.layerGroup.layers).toEqual([]);
        expect(visuals.every(visual => visual.removed)).toBe(true);
        expect(overlay.isVisible()).toBe(false);
        expect(overlay.isShown()).toBe(false);
    });

    it('setVisible_givenTrueAgain_drawsItAnew', () => {
        // Arrange
        const {overlay, map} = makeOverlay();
        overlay.setVisible(false);
        madeVisuals = [];

        // Act
        overlay.setVisible(true);

        // Assert
        expect(map.leafletMap.layers).toEqual([overlay.layerGroup]);
        expect(madeVisuals).toHaveLength(2);
        expect(layersOfType(overlay, 'polyline')).toHaveLength(1);
    });

    it('setActive_givenFalse_takesItOffTheMapButKeepsItVisible', () => {
        // Arrange
        const {overlay, map} = makeOverlay();

        // Act
        overlay.setActive(false);

        // Assert
        expect(map.leafletMap.layers).toEqual([]);
        expect(overlay.isVisible()).toBe(true);
        expect(overlay.isShown()).toBe(false);
    });

    it('setActive_givenTrueWhileInvisible_keepsItOffTheMap', () => {
        // Arrange
        const {overlay, map} = makeOverlay(makeDungeonRoute(), 1, false);
        overlay.setVisible(false);

        // Act
        overlay.setActive(true);

        // Assert
        expect(map.leafletMap.layers).toEqual([]);
        expect(overlay.isShown()).toBe(false);
    });
});

describe('RouteOverlay floor changes', () => {
    it('floorChange_givenShown_redrawsForTheNewFloor', () => {
        // Arrange
        const {overlay} = makeOverlay();
        const firstVisuals = [...madeVisuals];
        currentFloorId = 2;

        // Act
        stateSignals.signal('floorid:changed', {floorId: 2});

        // Assert
        expect(firstVisuals.every(visual => visual.removed)).toBe(true);
        expect(madeVisuals).toHaveLength(4);
        expect(layersOfType(overlay, 'polyline').map(latLngsOf)).toEqual([[[-30, 30], [-40, 40]]]);
    });

    it('floorChange_givenHidden_drawsNothing', () => {
        // Arrange
        const {overlay} = makeOverlay();
        overlay.setVisible(false);
        madeVisuals = [];

        // Act
        stateSignals.signal('floorid:changed', {floorId: 2});

        // Assert
        expect(madeVisuals).toEqual([]);
        expect(overlay.layerGroup.layers).toEqual([]);
    });

    it('cleanup_givenShown_takesItOffTheMapAndStopsListeningToFloorChanges', () => {
        // Arrange
        const {overlay, map} = makeOverlay();

        // Act
        overlay.cleanup();
        stateSignals.signal('floorid:changed', {floorId: 2});

        // Assert
        expect(map.leafletMap.layers).toEqual([]);
        expect(stateSignals._signals).toEqual(new Map());
        expect(overlay.layerGroup.layers).toEqual([]);
    });
});

describe('RouteOverlay route details', () => {
    it('getEnemyIds_givenPullsSharingAnEnemy_returnsEachEnemyOnce', () => {
        // Arrange
        const {overlay} = makeOverlay(makeDungeonRoute(), 1, false);

        // Act
        const enemyIds = overlay.getEnemyIds();

        // Assert
        expect(enemyIds).toEqual([1, 2, 3]);
    });

    it('getters_givenAMapContext_readTheRoutesDetails', () => {
        // Arrange
        const {overlay} = makeOverlay(makeDungeonRoute(), 3, false);

        // Act
        const details = [overlay.getPublicKey(), overlay.getSlot(), overlay.getTitle(), overlay.getAuthorName(),
            overlay.getUrl(), overlay.getPullCount(), overlay.getEnemyForces()];

        // Assert
        expect(details).toEqual(['abc', 3, 'My route', 'Author', 'https://keystone.guru/route/abc', 2, 300]);
    });
});
