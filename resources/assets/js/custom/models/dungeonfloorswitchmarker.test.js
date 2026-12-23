import {c, MAP_FACADE_STYLE_FACADE} from '../constants.ts';
import {DungeonMap} from '../dungeonmap.ts';
import {DungeonFloorSwitchMarkerVisual} from '../iconvisuals/dungeonfloorswitchmarkervisual.ts';
import {MapContextMappingVersionEdit} from '../mapcontext/mapcontextmappingversionedit.ts';
import {DungeonFloorSwitchMarker} from './dungeonfloorswitchmarker.ts';
import {Icon} from './icon.ts';
import {MapObject} from './mapobject.ts';

// ---------------------------------------------------------------------------
// Regression coverage for the linked floor switch tooltip. The markers are built through their real Icon
// constructor chain on a bare DungeonMap and fake states.
//
// Attributes are assigned in the order MapObject#loadRemoteMapObject() walks
// _getAttributes(), and Icon's map_icon_type_id setter eagerly calls
// bindTooltip() as soon as it runs - before DungeonFloorSwitchMarker's own
// target_floor_id attribute (appended after the inherited Icon attributes) has
// been copied onto the instance. getDisplayText() then can't resolve the
// target floor, falls back to the 'unknown floor' label, and Leaflet's
// bindTooltip() caches that text on the layer - nothing rebinds it afterward,
// so the tooltip is stuck showing "Unknown" even though the marker does have a
// valid target floor.
//
// The fix (mirroring Enemy's #3670 fix) rebinds the tooltip once more when the
// object:initialized signal fires, i.e. once loadRemoteMapObject() has finished
// walking every attribute.
// ---------------------------------------------------------------------------

let originalGetState;
/** @type {import('vitest').MockInstance} */
let refreshVisualSpy;

beforeEach(() => {
    originalGetState = global.getState;
    vi.spyOn(c.map, 'sanitizeText').mockImplementation((text) => text);
    // A redraw needs a real Leaflet marker; these tests count the redraws instead
    refreshVisualSpy = vi.spyOn(Icon.prototype, '_refreshVisual').mockImplementation(() => {});
    // MapObject's own visibility rules (floor, teeming, faction) are not what these tests are about
    vi.spyOn(MapObject.prototype, 'shouldBeVisible').mockReturnValue(true);
    vi.spyOn(MapObject.prototype, 'rebindTooltip');
});

afterEach(() => {
    global.getState = originalGetState;
});

/**
 * @param {DungeonFloorSwitchMarker} marker
 * @returns {Number} How often the visual of this marker was asked to redraw
 */
function refreshVisualCountOf(marker) {
    return refreshVisualSpy.mock.contexts.filter((context) => context === marker).length;
}

/**
 * @param {DungeonFloorSwitchMarker} marker
 * @returns {Number} How often the tooltip of this marker was rebound
 */
function rebindTooltipCountOf(marker) {
    return MapObject.prototype.rebindTooltip.mock.contexts.filter((context) => context === marker).length;
}

/**
 * What the real Icon constructor chain asks of the map context on top of what a test needs.
 *
 * @param {Object} mapContext
 * @returns {Object}
 */
function withConstructorNeeds(mapContext) {
    return Object.assign(mapContext, {
        getMappingVersion: () => ({id: 1}),
        getUnknownMapIconType: () => ({id: 1, key: 'unknown', name: 'Floor switch'}),
        getStaticMapIconTypes: () => [],
    });
}

/**
 * A fake Leaflet layer mirroring Leaflet's own tooltip semantics: getTooltip() is undefined before
 * the first bind and null after unbindTooltip(). Records how often bindTooltip() was called.
 */
function makeFakeLayer() {
    return {
        _tooltip: undefined,
        bindCount: 0,
        getTooltip() {
            return this._tooltip;
        },
        bindTooltip(text) {
            this._tooltip = {text};
            this.bindCount++;
        },
        unbindTooltip() {
            this._tooltip = null;
        },
    };
}

/**
 * A bare DungeonMap exposing only what DungeonFloorSwitchMarker and its base classes touch.
 */
function makeFakeMap(dungeonFloorSwitchMarkersById = {}) {
    return Object.assign(Object.create(DungeonMap.prototype), {
        options: {edit: false, factions: [], teemingOptions: []},
        register: () => {},
        unregister: () => {},
        getMapState: () => null,
        mapObjectGroupManager: {
            getDungeonFloorSwitchMarkerMapObjectGroup: () => ({
                findMapObjectById: (id) => dungeonFloorSwitchMarkersById[id] ?? null,
            }),
        },
    });
}

/**
 * A fake global state, mirroring statemanager.ts just enough for getDisplayText()/bindTooltip() to
 * run. `floorsById` starts empty, so target_floor_id lookups fail until a test populates it -
 * matching the marker not knowing its target floor yet while attributes are still loading.
 */
function makeFakeState(floorsById = {}) {
    const mapContext = withConstructorNeeds({
        getFloorById: (id) => (Object.prototype.hasOwnProperty.call(floorsById, id) ? floorsById[id] : false),
        getMapIconTypeByKey: (key) => ({key: key, name: 'Floor switch'}),
    });

    return {
        register: () => {},
        unregister: () => {},
        isEchoEnabled: () => false,
        isCurrentDungeonFacadeEnabled: () => false,
        getCurrentFloor: () => ({id: 1}),
        getMapContext: () => mapContext,
    };
}

describe('DungeonFloorSwitchMarker tooltip (#4408)', () => {
    test('bindTooltip_givenBoundBeforeTargetFloorIdLoaded_showsUnknownLabel', () => {
        // Arrange: target_floor_id has not been assigned yet, mirroring the point mid-attribute-load
        // where Icon's map_icon_type_id setter eagerly triggers a tooltip bind.
        const state = makeFakeState();
        global.getState = () => state;
        const layer = makeFakeLayer();
        const marker = new DungeonFloorSwitchMarker(makeFakeMap(), layer);

        // Act
        marker.bindTooltip();

        // Assert: falls back to the 'unknown floor' label
        expect(layer.getTooltip().text).toBe('js.dungeonfloorswitchmarker_unknown_label');
    });

    test('bindTooltip_givenObjectInitializedFiresAfterTargetFloorIdLoaded_correctsTheTooltip', () => {
        // Arrange: same early, wrong bind as above
        const floorsById = {};
        const state = makeFakeState(floorsById);
        global.getState = () => state;
        const layer = makeFakeLayer();
        const marker = new DungeonFloorSwitchMarker(makeFakeMap(), layer);
        marker.bindTooltip();
        expect(layer.getTooltip().text).toBe('js.dungeonfloorswitchmarker_unknown_label');

        vi.spyOn(lang, 'get').mockImplementation((key, replacements) => (
            replacements === undefined ? `t(${key})` : `t(${key}, ${JSON.stringify(replacements)})`
        ));

        // Act: the rest of loadRemoteMapObject() finishes assigning attributes, then fires
        // 'object:initialized' (mirrors MapObject#_setInitialized()).
        marker.target_floor_id = 5;
        // Short enough that IconVisual does not wrap the tooltip text
        floorsById[5] = {id: 5, name: 'floor.f5'};
        marker.signal('object:initialized');

        // Assert: the tooltip was rebound with the now-resolvable target floor
        expect(layer.bindCount).toBe(2);
        expect(layer.getTooltip().text).toBe('t(t(js.dungeonfloorswitchmarker_go_to_label, {"floor":"t(floor.f5)"}))');
    });

    test('cleanup_unregistersTheObjectInitializedListener', () => {
        // Arrange
        const state = makeFakeState();
        global.getState = () => state;
        const layer = makeFakeLayer();
        const marker = new DungeonFloorSwitchMarker(makeFakeMap(), layer);

        // Act
        marker.cleanup();
        marker.target_floor_id = 5;
        marker.signal('object:initialized');

        // Assert: no rebind happened after cleanup unregistered the listener
        expect(layer.bindCount).toBe(0);
    });
});

/**
 * A fake global state for the facade checks. `facadeEnabled` is what isCurrentDungeonFacadeEnabled() reports
 * (the mapping version has a facade and the user views it), while the style cookie stays on its facade default
 * throughout. getMapIconTypeByKey() mirrors MapContext's fallback to the unknown type for a key it does not know.
 */
function makeFacadeState({facadeEnabled = true, mappingEditor = false} = {}) {
    const mapContext = withConstructorNeeds(mappingEditor ? Object.create(MapContextMappingVersionEdit.prototype) : {});
    mapContext.getFloorById = () => false;
    mapContext.getMapIconTypeByKey = (key) => ({key: key ?? 'unknown', name: 'Floor switch'});

    return {
        register: () => {},
        unregister: () => {},
        isEchoEnabled: () => false,
        isCurrentDungeonFacadeEnabled: () => facadeEnabled,
        getCurrentFloor: () => ({id: 1}),
        getMapFacadeStyle: () => MAP_FACADE_STYLE_FACADE,
        getMapContext: () => mapContext,
    };
}

/**
 * Builds a linked pair of markers on one map, the way the facade map context delivers a zone-to-zone link: the
 * first is shown, the second carries hidden_in_facade. Neither has signalled object:initialized yet.
 */
function makeLinkedPair({
    direction = null,
    floorCouplingDirection = 'right',
    linkedHiddenInFacade = true,
    linked = true,
} = {}) {
    const markersById = {};
    const map = makeFakeMap(markersById);

    const marker = new DungeonFloorSwitchMarker(map, makeFakeLayer());
    marker.id = 1;
    marker.linked_dungeon_floor_switch_marker_id = linked ? 2 : null;
    marker.floorCouplingDirection = floorCouplingDirection;
    marker.direction = direction;
    marker.hidden_in_facade = false;

    const linkedMarker = new DungeonFloorSwitchMarker(map, makeFakeLayer());
    linkedMarker.id = 2;
    linkedMarker.linked_dungeon_floor_switch_marker_id = linked ? 1 : null;
    linkedMarker.floorCouplingDirection = null;
    linkedMarker.direction = null;
    linkedMarker.hidden_in_facade = linkedHiddenInFacade;

    markersById[1] = marker;
    markersById[2] = linkedMarker;

    return {marker, linkedMarker};
}

describe('DungeonFloorSwitchMarker shouldBeVisible on the facade', () => {
    test('shouldBeVisible_givenHiddenInFacadeOnFacade_returnsFalse', () => {
        // Arrange
        global.getState = () => makeFacadeState();
        const {linkedMarker} = makeLinkedPair();

        // Act
        const visible = linkedMarker.shouldBeVisible();

        // Assert
        expect(visible).toBe(false);
    });

    test('shouldBeVisible_givenHiddenInFacadeOnDungeonWithoutFacade_returnsTrue', () => {
        // Arrange: the style cookie is on its facade default, but this mapping version has no facade
        global.getState = () => makeFacadeState({facadeEnabled: false});
        const {linkedMarker} = makeLinkedPair();

        // Act
        const visible = linkedMarker.shouldBeVisible();

        // Assert
        expect(visible).toBe(true);
    });

    test('shouldBeVisible_givenNotHiddenInFacadeOnFacade_returnsTrue', () => {
        // Arrange
        global.getState = () => makeFacadeState();
        const {marker} = makeLinkedPair();

        // Act
        const visible = marker.shouldBeVisible();

        // Assert
        expect(visible).toBe(true);
    });

    test('shouldBeVisible_givenHiddenInFacadeInMappingEditor_returnsTrue', () => {
        // Arrange
        global.getState = () => makeFacadeState({mappingEditor: true});
        const {linkedMarker} = makeLinkedPair();

        // Act
        const visible = linkedMarker.shouldBeVisible();

        // Assert
        expect(visible).toBe(true);
    });
});

describe('DungeonFloorSwitchMarker icon on the facade', () => {
    test.each([
        ['left', 'door_left_right'],
        ['right', 'door_left_right'],
        ['up', 'door_up_down'],
        ['down', 'door_up_down'],
    ])('objectInitialized_givenLinkedMarkerHiddenAndFloorCouplingDirection%s_showsTwoWayDoor', (floorCouplingDirection, expectedKey) => {
        // Arrange
        global.getState = () => makeFacadeState();
        const {marker, linkedMarker} = makeLinkedPair({floorCouplingDirection});
        linkedMarker.signal('object:initialized');

        // Act
        marker.signal('object:initialized');

        // Assert
        expect(marker.map_icon_type.key).toBe(expectedKey);
    });

    test('objectInitialized_givenLinkedMarkerHiddenAndDirectionOverride_usesTheOverrideAxis', () => {
        // Arrange
        global.getState = () => makeFacadeState();
        const {marker, linkedMarker} = makeLinkedPair({direction: 'up', floorCouplingDirection: 'right'});
        linkedMarker.signal('object:initialized');

        // Act
        marker.signal('object:initialized');

        // Assert
        expect(marker.map_icon_type.key).toBe('door_up_down');
    });

    test('objectInitialized_givenLinkedMarkerLoadsAfterwards_switchesToTwoWayDoor', () => {
        // Arrange: the shown marker initialises while its partner has not loaded hidden_in_facade yet
        global.getState = () => makeFacadeState();
        const {marker, linkedMarker} = makeLinkedPair();
        linkedMarker.hidden_in_facade = undefined;
        marker.signal('object:initialized');
        expect(marker.map_icon_type.key).toBe('door_right');

        // Act
        linkedMarker.hidden_in_facade = true;
        linkedMarker.signal('object:initialized');

        // Assert
        expect(marker.map_icon_type.key).toBe('door_left_right');
    });

    test('objectInitialized_givenLinkedMarkerShownOnFacade_showsOneWayDoor', () => {
        // Arrange
        global.getState = () => makeFacadeState();
        const {marker, linkedMarker} = makeLinkedPair({linkedHiddenInFacade: false});
        linkedMarker.signal('object:initialized');

        // Act
        marker.signal('object:initialized');

        // Assert
        expect(marker.map_icon_type.key).toBe('door_right');
    });

    test('objectInitialized_givenNoLinkedMarker_showsOneWayDoor', () => {
        // Arrange
        global.getState = () => makeFacadeState();
        const {marker} = makeLinkedPair({linked: false});

        // Act
        marker.signal('object:initialized');

        // Assert
        expect(marker.map_icon_type.key).toBe('door_right');
    });

    test('objectInitialized_givenDungeonWithoutFacade_showsOneWayDoor', () => {
        // Arrange
        global.getState = () => makeFacadeState({facadeEnabled: false});
        const {marker, linkedMarker} = makeLinkedPair();
        linkedMarker.signal('object:initialized');

        // Act
        marker.signal('object:initialized');

        // Assert
        expect(marker.map_icon_type.key).toBe('door_right');
    });

    test('objectInitialized_givenMappingEditor_showsOneWayDoor', () => {
        // Arrange
        global.getState = () => makeFacadeState({mappingEditor: true});
        const {marker, linkedMarker} = makeLinkedPair();
        linkedMarker.signal('object:initialized');

        // Act
        marker.signal('object:initialized');

        // Assert
        expect(marker.map_icon_type.key).toBe('door_right');
    });

    test('shown_givenMarkerBecomesVisible_redrawsItsIcon', () => {
        // Arrange: the icon type is decided while the markers are still hidden, which Icon does not redraw
        global.getState = () => makeFacadeState();
        const {marker} = makeLinkedPair();

        // Act
        marker.signal('shown');

        // Assert
        expect(refreshVisualCountOf(marker)).toBe(1);
    });

    test('cleanup_unregistersTheShownListener', () => {
        // Arrange
        global.getState = () => makeFacadeState();
        const {marker} = makeLinkedPair();

        // Act
        marker.cleanup();
        marker.signal('shown');

        // Assert
        expect(refreshVisualCountOf(marker)).toBe(0);
    });

    test('objectInitialized_givenNoDirection_doesNotShowTwoWayDoor', () => {
        // Arrange
        global.getState = () => makeFacadeState();
        const {marker, linkedMarker} = makeLinkedPair({floorCouplingDirection: null});
        linkedMarker.signal('object:initialized');

        // Act
        marker.signal('object:initialized');

        // Assert: the same unknown-type fallback a marker without a direction gets off the facade
        expect(marker.map_icon_type.key).toBe('unknown');
    });
});

/**
 * A fake state for the floor switching and live session checks: `echoUsers` are the users the echo handler knows,
 * by public key, and `facadeEnabled` is what isCurrentDungeonFacadeEnabled() reports.
 */
function makeLiveState({facadeEnabled = false, echoUsers = {}} = {}) {
    const mapContext = withConstructorNeeds({
        getFloorById: () => false,
        getMapIconTypeByKey: (key) => ({key: key, name: 'Floor switch'}),
    });
    const echoHandler = {
        handlers: {},
        register(name, listener, fn) {
            this.handlers[name] = fn;
        },
        unregister: vi.fn(),
        getUserByPublicKey: (publicKey) => echoUsers[publicKey] ?? null,
    };

    return {
        register: () => {},
        unregister: () => {},
        setFloorId: vi.fn(),
        isEchoEnabled: () => true,
        getEchoHandler: () => echoHandler,
        isCurrentDungeonFacadeEnabled: () => facadeEnabled,
        getCurrentFloor: () => ({id: 1}),
        getMapContext: () => mapContext,
    };
}

/**
 * A fake layer that records the handlers onLayerInit() chains onto it.
 */
function makeFakeClickableLayer() {
    return Object.assign(makeFakeLayer(), {
        handlers: {},
        on(event, fn) {
            this.handlers[event] = fn;

            return this;
        },
    });
}

describe('DungeonFloorSwitchMarker click', () => {
    test.each([
        ['switchesToTheTargetFloor', false, 5, [[5]]],
        ['onTheFacadeStaysOnTheFacade', true, 5, []],
        ['withoutATargetFloorDoesNothing', false, null, []],
    ])('onLayerInit_givenAClick_%s', (label, facadeEnabled, targetFloorId, expectedCalls) => {
        // Arrange
        const state = makeLiveState({facadeEnabled});
        global.getState = () => state;
        const marker = new DungeonFloorSwitchMarker(makeFakeMap(), makeFakeClickableLayer());
        marker.target_floor_id = targetFloorId;
        marker.onLayerInit();

        // Act
        marker.layer.handlers.click();

        // Assert
        expect(state.setFloorId.mock.calls).toEqual(expectedCalls);
    });
});

describe('DungeonFloorSwitchMarker visual', () => {
    test('constructor_givenAMap_drawsThroughAFloorSwitchMarkerVisualOwnedByTheMarker', () => {
        // Arrange
        global.getState = () => makeLiveState();

        // Act
        const marker = new DungeonFloorSwitchMarker(makeFakeMap(), makeFakeClickableLayer());

        // Assert
        expect(marker.visual).toBeInstanceOf(DungeonFloorSwitchMarkerVisual);
        expect(marker.visual.owner).toBe(marker);
    });

    test('onLayerInit_givenALayer_hasTheVisualBindTheInteractions', () => {
        // Arrange
        global.getState = () => makeLiveState();
        const marker = new DungeonFloorSwitchMarker(makeFakeMap(), makeFakeClickableLayer());
        marker.visual.bindInteractions = vi.fn();

        // Act
        marker.onLayerInit();

        // Assert
        expect(marker.visual.bindInteractions).toHaveBeenCalledTimes(1);
    });
});

describe('DungeonFloorSwitchMarker hover', () => {
    test.each([
        ['Mouseover', 'mouseover', true],
        ['Mouseout', 'mouseout', false],
    ])('onLayerInit_given%s_setsMouseOverAndRebuildsTheConnection', (label, event, expectedMouseOver) => {
        // Arrange
        global.getState = () => makeLiveState();
        const marker = new DungeonFloorSwitchMarker(makeFakeMap(), makeFakeClickableLayer());
        marker.mouseOver = !expectedMouseOver;
        marker._rebuildDecorator = vi.fn();
        marker.onLayerInit();

        // Act
        marker.layer.handlers[event]();

        // Assert
        expect(marker.mouseOver).toBe(expectedMouseOver);
        expect(marker._rebuildDecorator).toHaveBeenCalledTimes(1);
    });
});

describe('DungeonFloorSwitchMarker._getDecorator', () => {
    test('getDecorator_givenAVisibleLinkedMarkerOnTheFacade_connectsBothMarkersThroughTheVisual', () => {
        // Arrange
        global.getState = () => makeLiveState({facadeEnabled: true});
        const linked = {isVisible: () => true, layer: {getLatLng: () => ({lat: 3, lng: 4})}};
        const marker = new DungeonFloorSwitchMarker(makeFakeMap({8: linked}), {getLatLng: () => ({lat: 1, lng: 2})});
        marker.linked_dungeon_floor_switch_marker_id = 8;
        marker.mouseOver = true;
        marker.visual.createConnectionLayer = vi.fn(() => 'connection');

        // Act
        const result = marker._getDecorator();

        // Assert
        expect(result).toBe('connection');
        expect(marker.visual.createConnectionLayer).toHaveBeenCalledWith({lat: 1, lng: 2}, {lat: 3, lng: 4}, true);
    });
});

describe('DungeonFloorSwitchMarker.getDisplayText', () => {
    test('getDisplayText_givenTheFacade_returnsNothing', () => {
        // Arrange
        global.getState = () => makeLiveState({facadeEnabled: true, echoUsers: {abc: {getName: () => 'Wotuu'}}});
        const marker = new DungeonFloorSwitchMarker(makeFakeMap(), makeFakeLayer());
        marker.usersOnThisFloor = ['abc'];

        // Act
        const text = marker.getDisplayText();

        // Assert
        expect(text).toBe('');
    });

    test('getDisplayText_givenUsersOnTheTargetFloor_listsTheKnownUsersNames', () => {
        // Arrange
        global.getState = () => makeLiveState({
            echoUsers: {abc: {getName: () => 'Wotuu'}, def: {getName: () => 'Kerbal'}},
        });
        const marker = new DungeonFloorSwitchMarker(makeFakeMap(), makeFakeLayer());
        marker.usersOnThisFloor = ['abc', 'gone', 'def'];
        let text = null;

        // Act + Assert
        expect(() => (text = marker.getDisplayText())).not.toThrow();
        expect(text).toBe('Wotuu, Kerbal');
        expect(marker.getTooltipOptions()).toEqual({permanent: true});
    });

    test('getTooltipOptions_givenNoUsersOnTheTargetFloor_isNotPermanent', () => {
        // Arrange
        global.getState = () => makeLiveState();
        const marker = new DungeonFloorSwitchMarker(makeFakeMap(), makeFakeLayer());

        // Act
        const options = marker.getTooltipOptions();

        // Assert
        expect(options).toEqual({permanent: false});
    });
});

describe('DungeonFloorSwitchMarker mouse positions', () => {
    /**
     * @returns {{marker: DungeonFloorSwitchMarker, receive: function(Number, String): void, state: Object}}
     */
    function createListeningMarker() {
        const state = makeLiveState();
        global.getState = () => state;
        const marker = new DungeonFloorSwitchMarker(makeFakeMap(), makeFakeLayer());
        marker.target_floor_id = 5;

        const receive = (floorId, publicKey) => state.getEchoHandler().handlers['mouseposition:received']?.({
            data: {floor_id: floorId, user: {public_key: publicKey}},
        });

        return {marker, receive, state};
    }

    test('mousePositionReceived_givenAUserOnTheTargetFloor_addsThemOnceAndRebindsTheTooltip', () => {
        // Arrange
        const {marker, receive} = createListeningMarker();

        // Act
        receive(5, 'abc');
        receive(5, 'abc');

        // Assert
        expect(marker.usersOnThisFloor).toEqual(['abc']);
        expect(rebindTooltipCountOf(marker)).toBe(1);
    });

    test('mousePositionReceived_givenAUserLeavingTheTargetFloor_removesThemAndRebindsTheTooltip', () => {
        // Arrange
        const {marker, receive} = createListeningMarker();
        receive(5, 'abc');
        receive(5, 'def');

        // Act
        receive(6, 'abc');

        // Assert
        expect(marker.usersOnThisFloor).toEqual(['def']);
        expect(rebindTooltipCountOf(marker)).toBe(3);
    });

    test('mousePositionReceived_givenAnUntrackedUserOnAnotherFloor_leavesTheTooltipAlone', () => {
        // Arrange
        const {marker, receive} = createListeningMarker();
        receive(5, 'abc');

        // Act
        receive(6, 'def');

        // Assert
        expect(marker.usersOnThisFloor).toEqual(['abc']);
        expect(rebindTooltipCountOf(marker)).toBe(1);
    });

    test('cleanup_givenEchoEnabled_stopsListeningToMousePositions', () => {
        // Arrange
        const {marker, state} = createListeningMarker();

        // Act
        marker.cleanup();

        // Assert
        expect(state.getEchoHandler().unregister).toHaveBeenCalledWith('mouseposition:received', marker);
    });
});

describe('DungeonFloorSwitchMarker._onFloorIdChanged', () => {
    it('onFloorIdChanged_givenAFloorChange_refreshesTheIconAndRebuildsThePopupFromFreshAttributes', () => {
        // Arrange
        const iconOnFloorIdChanged = vi.spyOn(Icon.prototype, '_onFloorIdChanged');
        const marker = Object.create(DungeonFloorSwitchMarker.prototype);
        marker._cachedAttributes = ['stale'];
        marker._assignPopup = vi.fn();
        const floorIdChangedEvent = {data: {floorId: 2}};

        // Act
        marker._onFloorIdChanged(floorIdChangedEvent);

        // Assert
        expect(iconOnFloorIdChanged).toHaveBeenCalledExactlyOnceWith(floorIdChangedEvent);
        expect(refreshVisualCountOf(marker)).toBe(1);
        expect(marker._cachedAttributes).toBeNull();
        expect(marker._assignPopup).toHaveBeenCalledOnce();
    });
});
