import {c} from '../constants.ts';
import {DungeonMap} from '../dungeonmap.js';
import {DungeonTransportVisual} from '../iconvisuals/dungeontransportvisual.js';
import {DungeonTransport} from './dungeontransport.ts';
import {Icon} from './icon.ts';
import {MapObject} from './mapobject.ts';

// DungeonTransport is built through its real Icon constructor chain on a bare DungeonMap and a fake state. Leaflet
// is real; the leaflet-polylinedecorator plugin is a recording stand-in.

let originalGetState;
let originalPolylineDecorator;
let originalSymbol;
let originalDungeonTransportConfig;
/** @type {import('vitest').MockInstance} */
let rebuildDecoratorSpy;

beforeEach(() => {
    originalGetState = global.getState;
    originalPolylineDecorator = L.polylineDecorator;
    originalSymbol = L.Symbol;
    originalDungeonTransportConfig = c.map.dungeontransport;

    L.polylineDecorator = (polyline, options) => Object.assign(new L.Layer(), {type: 'decorator', polyline, options});
    L.Symbol = {arrowHead: (options) => ({type: 'arrowHead', options})};
    c.map.dungeontransport = {
        connectionPolylineOptions: {opacity: 0.4},
        connectionPolylineMouseoverOptions: {opacity: 1},
        factionColors: {any: '#ffff00', horde: '#ff0000', alliance: '#0000ff'},
    };
    // Drawing a decorator needs a real Leaflet map; these tests count the rebuilds instead
    rebuildDecoratorSpy = vi.spyOn(MapObject.prototype, '_rebuildDecorator').mockImplementation(() => {});
});

afterEach(() => {
    global.getState = originalGetState;
    L.polylineDecorator = originalPolylineDecorator;
    L.Symbol = originalSymbol;
    c.map.dungeontransport = originalDungeonTransportConfig;
});

/**
 * @param {DungeonTransport} transport
 * @returns {Number} How often the line decorator of this transport was rebuilt
 */
function rebuildDecoratorCountOf(transport) {
    return rebuildDecoratorSpy.mock.contexts.filter((context) => context === transport).length;
}

/**
 * @param {L.Layer} layer
 * @returns {String} 'polyline' for a real Leaflet polyline, else the type of the decorator stand-in
 */
function layerType(layer) {
    return layer instanceof L.Polyline ? 'polyline' : layer.type;
}

/**
 * @param {L.Polyline} polyline
 * @returns {Array<Array<Number>>}
 */
function latLngPairsOf(polyline) {
    return polyline.getLatLngs().map((latLng) => [latLng.lat, latLng.lng]);
}

/**
 * A fake layer with a fixed position.
 */
function makeFakeLayer(lat, lng) {
    return {
        getLatLng: () => ({lat, lng}),
        on() {
            return this;
        },
    };
}

/**
 * A fake global state viewing the given floor, recording floor switches.
 */
function makeFakeState(currentFloorId, facade = false, faction = 'any', navigationById = {}) {
    return {
        floorSwitches: [],
        register() {
        },
        unregister() {
        },
        getCurrentFloor: () => ({id: currentFloorId, facade}),
        getMapContext: () => ({
            getMappingVersion: () => ({id: 1}),
            getUnknownMapIconType: () => ({id: 1, key: 'unknown', name: 'Portal'}),
            getStaticMapIconTypes: () => [],
            getFloorById: (id) => ({id, name: `floor_${id}`}),
            getMapIconTypeByKey: (key) => ({id: 60, key, name: 'Portal'}),
            getFaction: () => faction,
            getDungeonTransportNavigation: (id) => navigationById[id] ?? null,
        }),
        setFloorId(floorId, center) {
            this.floorSwitches.push({floorId, center});
        },
    };
}

/**
 * Builds transports on one fake map. Each spec is {id, floorId, linkedId, lat, lng, pathVertices}.
 */
function makeTransports(specs) {
    const transportsById = {};
    const pans = [];
    const mapLayers = [];
    const mapObjectGroup = {
        shown: true,
        // MapObjectGroup keys its objects by a string key, not by array index
        get objects() {
            return Object.fromEntries(Object.entries(transportsById).map(([id, transport]) => [`id-${id}`, transport]));
        },
        findMapObjectById: (id) => transportsById[id] ?? null,
        isShown() {
            return this.shown;
        },
        register() {
        },
        unregister() {
        },
    };
    const map = Object.assign(Object.create(DungeonMap.prototype), {
        options: {factions: [], teemingOptions: []},
        register() {
        },
        unregister() {
        },
        leafletMap: {
            panTo: (latLng) => pans.push(latLng),
            addLayer: (layer) => mapLayers.push(layer),
            removeLayer: (layer) => mapLayers.splice(mapLayers.indexOf(layer), 1),
        },
        mapObjectGroupManager: {
            getDungeonTransportMapObjectGroup: () => mapObjectGroup,
        },
    });

    for (const spec of specs) {
        const transport = new DungeonTransport(map, makeFakeLayer(spec.lat ?? 0, spec.lng ?? 0));
        transport.id = spec.id;
        transport.floor_id = spec.floorId ?? 1;
        transport.linked_dungeon_transport_id = spec.linkedId ?? null;
        transport.path_vertices_json = spec.pathVertices ? JSON.stringify(spec.pathVertices) : null;
        transport.facade_path_vertices_json = spec.facadePathVertices ? JSON.stringify(spec.facadePathVertices) : null;
        transport.faction = spec.faction ?? 'any';
        // Shown on the map, without signalling it
        transport._visible = true;
        transportsById[spec.id] = transport;
    }

    return {transportsById, pans, mapLayers, mapObjectGroup};
}

/**
 * @returns {{lat: Number, lng: Number, floor_id: Number}}
 */
function vertex(lat, floorId) {
    return {lat, lng: -lat, floor_id: floorId};
}

describe('DungeonTransport', () => {
    test('travel_givenPartnerOnTheCurrentFloor_pansToThePartner', () => {
        // Arrange
        const state = makeFakeState(1);
        global.getState = () => state;
        const {transportsById, pans} = makeTransports([
            {id: 1, floorId: 1, linkedId: 2},
            {id: 2, floorId: 1, lat: -50, lng: 70},
        ]);

        // Act
        transportsById[1].travel();

        // Assert
        expect(pans).toEqual([{lat: -50, lng: 70}]);
        expect(state.floorSwitches).toEqual([]);
    });

    test('travel_givenPartnerOnAnotherFloor_switchesToThatFloorCenteredOnThePartner', () => {
        // Arrange
        const state = makeFakeState(1);
        global.getState = () => state;
        const {transportsById, pans} = makeTransports([
            {id: 1, floorId: 1, linkedId: 2},
            {id: 2, floorId: 3, lat: -50, lng: 70},
        ]);

        // Act
        transportsById[1].travel();

        // Assert
        expect(state.floorSwitches).toEqual([{floorId: 3, center: [-50, 70]}]);
        expect(pans).toEqual([]);
    });

    describe('cross-dungeon travel', () => {
        const originalLocation = window.location;
        let assignedHref;

        afterEach(() => {
            delete window.location;
            window.location = originalLocation;
        });

        beforeEach(() => {
            // jsdom refuses a real navigation, so stand in for it
            assignedHref = null;

            delete window.location;
            window.location = {
                set href(url) {
                    assignedHref = url;
                },
                get href() {
                    return assignedHref;
                },
            };
        });

        test('travel_givenNavigationAndNoLinkedTransport_navigatesToUrl', () => {
            // Arrange
            const state = makeFakeState(1, false, 'any', {1: {dungeonName: 'Eastern Kingdoms', url: 'https://example.test/transport/1'}});
            global.getState = () => state;
            const {transportsById, pans} = makeTransports([
                {id: 1, floorId: 1, linkedId: null},
            ]);

            // Act
            transportsById[1].travel();

            // Assert
            expect(assignedHref).toBe('https://example.test/transport/1');
            expect(pans).toEqual([]);
            expect(state.floorSwitches).toEqual([]);
        });

        test('travel_givenLinkedTransport_pansInsteadOfNavigating', () => {
            // Arrange
            const state = makeFakeState(1, false, 'any', {1: {dungeonName: 'Eastern Kingdoms', url: 'https://example.test/transport/1'}});
            global.getState = () => state;
            const {transportsById, pans} = makeTransports([
                {id: 1, floorId: 1, linkedId: 2},
                {id: 2, floorId: 1, lat: -50, lng: 70},
            ]);

            // Act
            transportsById[1].travel();

            // Assert
            expect(pans).toEqual([{lat: -50, lng: 70}]);
            expect(assignedHref).toBeNull();
        });
    });

    test('getDecorator_givenTwoWayPair_onlyTheLowerIdDrawsAPlainLine', () => {
        // Arrange
        global.getState = () => makeFakeState(1);
        const {transportsById} = makeTransports([
            {id: 1, linkedId: 2, lat: -10, lng: 20},
            {id: 2, linkedId: 1, lat: -30, lng: 40},
        ]);

        // Act
        const lowerDecorator = transportsById[1]._getDecorator();
        const higherDecorator = transportsById[2]._getDecorator();

        // Assert
        expect(higherDecorator).toBeNull();
        expect(lowerDecorator.getLayers()).toHaveLength(1);
        expect(lowerDecorator.getLayers()[0].getLatLngs()).toEqual([{lat: -10, lng: 20}, {lat: -30, lng: 40}]);
    });

    test.each([
        ['horde', '#ff0000'],
        ['alliance', '#0000ff'],
        ['any', '#ffff00'],
    ])('getDecorator_givenFaction%s_drawsTheLineInItsColour', (faction, expectedColor) => {
        // Arrange
        global.getState = () => makeFakeState(1);
        const {transportsById} = makeTransports([
            {id: 1, linkedId: 2, faction},
            {id: 2, linkedId: null},
        ]);

        // Act
        const decorator = transportsById[1]._getDecorator();

        // Assert
        expect(decorator.getLayers()[0].options.color).toBe(expectedColor);
        expect(decorator.getLayers()[1].options.patterns[0].symbol.options.pathOptions.color).toBe(expectedColor);
    });

    test('getDecorator_givenTwoWayPairOfDifferentFactions_drawsTheLineInTheColourOfTheEndThatDrawsIt', () => {
        // Arrange
        global.getState = () => makeFakeState(1);
        const {transportsById} = makeTransports([
            {id: 1, linkedId: 2, faction: 'alliance'},
            {id: 2, linkedId: 1, faction: 'horde'},
        ]);

        // Act
        const decorator = transportsById[1]._getDecorator();

        // Assert
        expect(decorator.getLayers()[0].options.color).toBe('#0000ff');
    });

    test('rebuildPathLayer_givenAllianceTransport_drawsThePathInTheAllianceColour', () => {
        // Arrange
        global.getState = () => makeFakeState(1);
        const {transportsById, mapLayers} = makeTransports([
            {id: 1, faction: 'alliance', pathVertices: [vertex(1, 1), vertex(2, 1)]},
        ]);

        // Act
        transportsById[1]._rebuildPathLayer();

        // Assert
        expect(mapLayers[0].getLayers()[0].options.color).toBe('#0000ff');
    });

    test.each([
        ['horde', 'alliance', 0],
        ['horde', 'horde', 1],
        ['any', 'alliance', 1],
        ['horde', 'any', 1],
    ])('rebuildPathLayer_givenTransportFaction%sOnAMapForFaction%s_drawsTheExpectedNumberOfPaths', (faction, mapFaction, expectedPathCount) => {
        // Arrange
        global.getState = () => makeFakeState(1, false, mapFaction);
        const {transportsById, mapLayers} = makeTransports([
            {id: 1, faction, pathVertices: [vertex(1, 1), vertex(2, 1)]},
        ]);

        // Act
        transportsById[1]._rebuildPathLayer();

        // Assert
        expect(mapLayers).toHaveLength(expectedPathCount);
    });

    test('getDecorator_givenOneWayLink_drawsALineWithAnArrowheadFromTheHigherId', () => {
        // Arrange
        global.getState = () => makeFakeState(1);
        const {transportsById} = makeTransports([
            {id: 1, linkedId: null},
            {id: 2, linkedId: 1, lat: -30, lng: 40},
        ]);

        // Act
        const decorator = transportsById[2]._getDecorator();

        // Assert
        expect(decorator.getLayers().map(layerType)).toEqual(['polyline', 'decorator']);
        expect(decorator.getLayers()[0].getLatLngs()).toEqual([{lat: -30, lng: 40}, {lat: 0, lng: 0}]);
    });

    test('getDecorator_givenPartnerNotVisible_drawsNothing', () => {
        // Arrange
        global.getState = () => makeFakeState(1);
        const {transportsById} = makeTransports([
            {id: 1, linkedId: 2},
            {id: 2, linkedId: 1},
        ]);
        transportsById[2]._visible = false;

        // Act
        const decorator = transportsById[1]._getDecorator();

        // Assert
        expect(decorator).toBeNull();
    });

    test('shown_givenTheHigherIdOfATwoWayPairShownLast_rebuildsTheLowerIdsLine', () => {
        // Arrange - the lower id was shown first, while its partner was still hidden
        global.getState = () => makeFakeState(1);
        const {transportsById} = makeTransports([
            {id: 1, linkedId: 2},
            {id: 2, linkedId: 1},
        ]);
        const rebuildsBefore = rebuildDecoratorCountOf(transportsById[1]);

        // Act
        transportsById[2].signal('shown');

        // Assert
        expect(rebuildDecoratorCountOf(transportsById[1])).toBe(rebuildsBefore + 1);
    });

    test('hidden_givenTheHigherIdOfATwoWayPairHidden_rebuildsTheLowerIdsLine', () => {
        // Arrange - the mapping editor's facade shows both ends, the floor switched to shows only the lower id
        global.getState = () => makeFakeState(1);
        const {transportsById} = makeTransports([
            {id: 1, linkedId: 2},
            {id: 2, linkedId: 1},
        ]);
        const rebuildsBefore = rebuildDecoratorCountOf(transportsById[1]);
        transportsById[2]._visible = false;

        // Act
        transportsById[2].signal('hidden');

        // Assert
        expect(rebuildDecoratorCountOf(transportsById[1])).toBe(rebuildsBefore + 1);
    });

    test('deleted_givenTheEndThatDoesNotDrawThePairsPath_removesThePathAndTheLine', () => {
        // Arrange
        global.getState = () => makeFakeState(1);
        const {transportsById, mapLayers} = makeTransports([
            {id: 1, linkedId: 2, pathVertices: [vertex(1, 1), vertex(2, 1)]},
            {id: 2, linkedId: 1},
        ]);
        transportsById[1]._rebuildPathLayer();
        const layerCountBefore = mapLayers.length;

        // Act
        transportsById[2]._deleted = true;
        transportsById[2].signal('object:deleted');

        // Assert
        expect(layerCountBefore).toBe(1);
        expect(mapLayers).toHaveLength(0);
        expect(transportsById[1].visual.pathLayer).toBeNull();
        expect(transportsById[1]._getDecorator()).toBeNull();
    });

    test('getDisplayText_givenPartnerOnAnotherFloor_namesThatFloor', () => {
        // Arrange
        global.getState = () => makeFakeState(1);
        const {transportsById} = makeTransports([
            {id: 1, floorId: 1, linkedId: 2},
            {id: 2, floorId: 3},
        ]);

        // Act
        const text = transportsById[1].getDisplayText();

        // Assert
        expect(text).toBe('js.dungeontransport_to_floor_label');
    });

    test('getDisplayText_givenNavigation_returnsGoToDungeon', () => {
        // Arrange
        global.getState = () => makeFakeState(1, false, 'any', {1: {dungeonName: 'dungeons.classic.eastern_kingdoms.name', url: 'https://example.test/transport/1'}});
        const originalLang = global.lang;
        const calls = [];
        global.lang = {get: (key, params = {}) => calls.push({key, params}) && key};
        const {transportsById} = makeTransports([
            {id: 1, floorId: 1, linkedId: null},
        ]);

        try {
            // Act
            const text = transportsById[1].getDisplayText();

            // Assert
            expect(text).toBe('js.dungeontransport_go_to_dungeon_label');
            expect(calls).toContainEqual({key: 'js.dungeontransport_go_to_dungeon_label', params: {dungeon: 'dungeons.classic.eastern_kingdoms.name'}});
        } finally {
            global.lang = originalLang;
        }
    });

    test('getDisplayText_givenNavigationToPartner_namesItsFloorAndDungeon', () => {
        // Arrange
        global.getState = () => makeFakeState(1, false, 'any', {1: {dungeonName: 'dungeons.classic.kalimdor.name', floorName: 'floors.tanaris', url: 'https://example.test/transport/1'}});
        const originalLang = global.lang;
        const calls = [];
        global.lang = {get: (key, params = {}) => calls.push({key, params}) && key};
        const {transportsById} = makeTransports([
            {id: 1, floorId: 1, linkedId: null},
        ]);

        try {
            // Act
            const text = transportsById[1].getDisplayText();

            // Assert
            expect(text).toBe('js.dungeontransport_to_dungeon_floor_label');
            expect(calls).toContainEqual({
                key: 'js.dungeontransport_to_dungeon_floor_label',
                params: {text: transportsById[1].getName(), floor: 'floors.tanaris', dungeon: 'dungeons.classic.kalimdor.name'},
            });
        } finally {
            global.lang = originalLang;
        }
    });

    test('getLinkedDungeonTransportSelectValues_givenOtherTransports_listsEveryOtherSavedTransport', () => {
        // Arrange
        global.getState = () => makeFakeState(1);
        const {transportsById} = makeTransports([
            {id: 1, floorId: 1},
            {id: 2, floorId: 3},
            {id: 3, floorId: 1},
        ]);

        // Act
        const values = transportsById[1]._getLinkedDungeonTransportSelectValues();

        // Assert
        expect(values.map((value) => value.id)).toEqual([2, 3]);
    });

    test('getPathLatLngRuns_givenFacadeAndAVertexOnAFloorTheFacadeDoesNotHold_splitsTheRunsAroundIt', () => {
        // Arrange - the conversion onto the facade left vertex 3 on its own floor
        global.getState = () => makeFakeState(9, true);
        const {transportsById} = makeTransports([
            {
                id: 1, linkedId: 2,
                pathVertices: [vertex(1, 1), vertex(2, 1), vertex(3, 3), vertex(4, 1), vertex(5, 1)],
                facadePathVertices: [vertex(11, 9), vertex(12, 9), vertex(3, 3), vertex(14, 9), vertex(15, 9)],
            },
            {id: 2},
        ]);

        // Act
        const runs = transportsById[1].getPathLatLngRuns({id: 9, facade: true});

        // Assert
        expect(runs).toEqual([[[11, -11], [12, -12]], [[14, -14], [15, -15]]]);
    });

    test('getPathLatLngRuns_givenFacadeAndTheFacadePathNextToTheStoredOne_returnsTheFacadePath', () => {
        // Arrange
        global.getState = () => makeFakeState(9, true);
        const {transportsById} = makeTransports([
            {
                id: 1, linkedId: 2,
                pathVertices: [vertex(1, 1), vertex(2, 9), vertex(3, 2)],
                facadePathVertices: [vertex(11, 9), vertex(12, 9), vertex(13, 9)],
            },
            {id: 2},
        ]);

        // Act
        const runs = transportsById[1].getPathLatLngRuns({id: 9, facade: true});

        // Assert
        expect(runs).toEqual([[[11, -11], [12, -12], [13, -13]]]);
    });

    test('getPathLatLngRuns_givenRegularFloorAndAFacadePath_returnsTheStoredPathsRunsOnThatFloor', () => {
        // Arrange
        global.getState = () => makeFakeState(1);
        const {transportsById} = makeTransports([
            {
                id: 1, linkedId: 2,
                pathVertices: [vertex(1, 1), vertex(2, 1), vertex(3, 9)],
                facadePathVertices: [vertex(11, 9), vertex(12, 9), vertex(13, 9)],
            },
            {id: 2},
        ]);

        // Act
        const runs = transportsById[1].getPathLatLngRuns({id: 1, facade: false});

        // Assert
        expect(runs).toEqual([[[1, -1], [2, -2]]]);
    });

    test('getPathLatLngRuns_givenRegularFloor_returnsOnlyTheRunsOfConsecutiveVerticesOnThatFloor', () => {
        // Arrange
        global.getState = () => makeFakeState(1);
        const {transportsById} = makeTransports([
            {
                id: 1, linkedId: 2, pathVertices: [
                    vertex(1, 1), vertex(2, 1), vertex(3, 2), vertex(4, 1), vertex(5, 2), vertex(6, 1), vertex(7, 1), vertex(8, 1),
                ],
            },
            {id: 2},
        ]);

        // Act
        const runs = transportsById[1].getPathLatLngRuns({id: 1, facade: false});

        // Assert - the lone vertex 4 cannot form a line on its own
        expect(runs).toEqual([[[1, -1], [2, -2]], [[6, -6], [7, -7], [8, -8]]]);
    });

    test('getPairPathVertices_givenTwoWayPartnerHoldsThePath_returnsItReversed', () => {
        // Arrange
        global.getState = () => makeFakeState(1);
        const {transportsById} = makeTransports([
            {id: 1, linkedId: 2},
            {id: 2, linkedId: 1, pathVertices: [vertex(1, 1), vertex(2, 1)]},
        ]);

        // Act
        const pathVertices = transportsById[1].getPairPathVertices();

        // Assert
        expect(pathVertices).toEqual([vertex(2, 1), vertex(1, 1)]);
    });

    test('getPairPathVertices_givenFacadeAndTwoWayPartnerHoldsThePath_returnsItsFacadePathReversed', () => {
        // Arrange
        global.getState = () => makeFakeState(9, true);
        const {transportsById} = makeTransports([
            {id: 1, linkedId: 2},
            {id: 2, linkedId: 1, pathVertices: [vertex(1, 1), vertex(2, 2)], facadePathVertices: [vertex(11, 9), vertex(12, 9)]},
        ]);

        // Act
        const pathVertices = transportsById[1].getPairPathVertices(true);

        // Assert
        expect(pathVertices).toEqual([vertex(12, 9), vertex(11, 9)]);
    });

    test('getPairPathVertices_givenOneWayPartnerWithAPathElsewhere_returnsNoPath', () => {
        // Arrange
        global.getState = () => makeFakeState(1);
        const {transportsById} = makeTransports([
            {id: 1, linkedId: 2},
            {id: 2, linkedId: 3, pathVertices: [vertex(1, 1), vertex(2, 1)]},
            {id: 3},
        ]);

        // Act
        const pathVertices = transportsById[1].getPairPathVertices();

        // Assert
        expect(pathVertices).toEqual([]);
    });

    test('getDecorator_givenPairWithAPath_drawsNoStraightLine', () => {
        // Arrange
        global.getState = () => makeFakeState(1);
        const {transportsById} = makeTransports([
            {id: 1, linkedId: 2},
            {id: 2, linkedId: 1, pathVertices: [vertex(1, 1), vertex(2, 1)]},
        ]);

        // Act
        const decorator = transportsById[1]._getDecorator();

        // Assert
        expect(decorator).toBeNull();
    });

    test('rebuildPathLayer_givenPathCrossingAFloorNeitherEndIsOn_drawsItsRunOnThatFloor', () => {
        // Arrange
        global.getState = () => makeFakeState(2);
        const {transportsById, mapLayers} = makeTransports([
            {id: 1, floorId: 1, linkedId: 2, pathVertices: [vertex(1, 1), vertex(2, 2), vertex(3, 2), vertex(4, 3)]},
            {id: 2, floorId: 3, linkedId: 1},
        ]);
        transportsById[1]._visible = false;
        transportsById[2]._visible = false;

        // Act
        transportsById[1]._rebuildPathLayer();

        // Assert
        expect(mapLayers).toHaveLength(1);
        expect(mapLayers[0].getLayers().map(layerType)).toEqual(['polyline']);
        expect(latLngPairsOf(mapLayers[0].getLayers()[0])).toEqual([[2, -2], [3, -3]]);
    });

    test('rebuildPathLayer_givenOneWayLink_drawsAnArrowheadOnEachRun', () => {
        // Arrange
        global.getState = () => makeFakeState(1);
        const {transportsById, mapLayers} = makeTransports([
            {id: 1, linkedId: 2, pathVertices: [vertex(1, 1), vertex(2, 1), vertex(3, 2), vertex(4, 1), vertex(5, 1)]},
            {id: 2},
        ]);

        // Act
        transportsById[1]._rebuildPathLayer();

        // Assert
        expect(mapLayers[0].getLayers().map(layerType)).toEqual(['polyline', 'decorator', 'polyline', 'decorator']);
    });

    test('rebuildPathLayer_givenNoPartnerOnThisMap_drawsItsOwnPathWithoutAnArrowhead', () => {
        // Arrange - the partner is in another dungeon, linked by the link key
        global.getState = () => makeFakeState(1);
        const {transportsById, mapLayers} = makeTransports([
            {id: 1, pathVertices: [vertex(1, 1), vertex(2, 1)]},
        ]);

        // Act
        transportsById[1]._rebuildPathLayer();

        // Assert
        expect(mapLayers).toHaveLength(1);
        expect(mapLayers[0].getLayers().map(layerType)).toEqual(['polyline']);
        expect(latLngPairsOf(mapLayers[0].getLayers()[0])).toEqual([[1, -1], [2, -2]]);
    });

    test('rebuildPathLayer_givenTheHigherIdOfATwoWayPair_drawsNothing', () => {
        // Arrange
        global.getState = () => makeFakeState(1);
        const {transportsById, mapLayers} = makeTransports([
            {id: 1, linkedId: 2},
            {id: 2, linkedId: 1, pathVertices: [vertex(1, 1), vertex(2, 1)]},
        ]);

        // Act
        transportsById[2]._rebuildPathLayer();
        const higherIdLayerCount = mapLayers.length;
        transportsById[1]._rebuildPathLayer();

        // Assert
        expect(higherIdLayerCount).toBe(0);
        expect(mapLayers).toHaveLength(1);
        expect(latLngPairsOf(mapLayers[0].getLayers()[0])).toEqual([[2, -2], [1, -1]]);
    });

    test('rebuildPathLayer_givenHiddenMapObjectGroup_removesThePath', () => {
        // Arrange
        global.getState = () => makeFakeState(1);
        const {transportsById, mapLayers, mapObjectGroup} = makeTransports([
            {id: 1, linkedId: 2, pathVertices: [vertex(1, 1), vertex(2, 1)]},
            {id: 2},
        ]);
        transportsById[1]._rebuildPathLayer();
        const shownLayerCount = mapLayers.length;
        mapObjectGroup.shown = false;

        // Act
        transportsById[1]._rebuildPathLayer();

        // Assert
        expect(shownLayerCount).toBe(1);
        expect(mapLayers).toHaveLength(0);
    });

    test('constructor_givenNewTransport_defaultsToTheBluePortalIcon', () => {
        // Arrange
        global.getState = () => makeFakeState(1);

        // Act
        const {transportsById} = makeTransports([{id: 1}]);

        // Assert
        expect(transportsById[1].map_icon_type_id).toBe(60);
    });
});

describe('DungeonTransport visual', () => {
    test('constructor_givenAMap_drawsThroughATransportVisualOwnedByTheTransport', () => {
        // Arrange
        global.getState = () => makeFakeState(1);

        // Act
        const {transportsById} = makeTransports([{id: 1}]);

        // Assert
        expect(transportsById[1].visual).toBeInstanceOf(DungeonTransportVisual);
        expect(transportsById[1].visual.owner).toBe(transportsById[1]);
    });

    test('onLayerInit_givenALayer_hasTheVisualBindTheInteractions', () => {
        // Arrange
        global.getState = () => makeFakeState(1);
        const {transportsById} = makeTransports([{id: 1}]);
        transportsById[1].visual.bindInteractions = vi.fn();

        // Act
        transportsById[1].onLayerInit();

        // Assert
        expect(transportsById[1].visual.bindInteractions).toHaveBeenCalledTimes(1);
    });

    test.each([
        ['MouseOver', true],
        ['MouseOut', false],
    ])('setMouseOver_given%s_rebuildsThePairsLines', (label, mouseOver) => {
        // Arrange
        global.getState = () => makeFakeState(1);
        const {transportsById} = makeTransports([{id: 1, linkedId: 2}, {id: 2, linkedId: 1}]);
        transportsById[1].mouseOver = !mouseOver;
        const rebuildsBefore = rebuildDecoratorCountOf(transportsById[2]);

        // Act
        transportsById[1].setMouseOver(mouseOver);

        // Assert
        expect(transportsById[1].mouseOver).toBe(mouseOver);
        expect(rebuildDecoratorCountOf(transportsById[2])).toBe(rebuildsBefore + 1);
    });
});

describe('DungeonTransport._onFloorIdChanged', () => {
    it('onFloorIdChanged_givenAFloorChange_refreshesTheIconAndRebuildsThePathLayer', () => {
        // Arrange
        const iconOnFloorIdChanged = vi.spyOn(Icon.prototype, '_onFloorIdChanged').mockImplementation(() => {});
        const transport = Object.create(DungeonTransport.prototype);
        transport._rebuildPathLayer = vi.fn();
        const floorIdChangedEvent = {data: {floorId: 2}};

        // Act
        transport._onFloorIdChanged(floorIdChangedEvent);

        // Assert
        expect(iconOnFloorIdChanged).toHaveBeenCalledExactlyOnceWith(floorIdChangedEvent);
        expect(transport._rebuildPathLayer).toHaveBeenCalledOnce();
    });
});
