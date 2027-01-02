import {MAP_OBJECT_GROUP_ENEMY, c} from '../constants.ts';
import {AdminEnemy as RealAdminEnemy} from '../admin/adminenemy.ts';
import {DungeonMap} from '../dungeonmap.ts';
import {MapContextDungeonRoute} from '../mapcontext/mapcontextdungeonroute.ts';
import {Enemy} from './enemy.ts';

const {fakeMapObjectGroupManager} = require('#test/fixtures/mapObjectGroupManager');

// ---------------------------------------------------------------------------
// Regression coverage for Enemy's tooltip, popup and raid marker hint. The real Enemy runs on a fake
// DungeonMap and a fake state.
//
// Enemy#bindTooltip() only rebinds when the rendered text changed. That guard
// checked the text but not whether a tooltip was actually bound, so any code
// path that unbinds without also resetting `tooltipText` (a layer swap in
// MapObjectGroup#setLayerToMapObject) left the enemy without a tooltip
// permanently - the recomputed text is identical, so the guard short-circuited
// and nothing was ever rebound.
// ---------------------------------------------------------------------------

/**
 * The map states enemy.js reaches as bare globals. The fake maps below never return an instance of
 * either unless a test sets one, so the tooltip is always considered enabled.
 */
class MapState {
}

class EnemySelection extends MapState {
}

/**
 * Only ever used through `instanceof` (raid markers are not available on the admin mapping page).
 */
class AdminEnemy extends Enemy {
}

/**
 * A fake state whose map context carries what the Enemy constructor and its attributes read.
 *
 * @param {Object} mapContext Members added to (or replacing those of) the map context.
 * @returns {Object}
 */
function makeFakeState(mapContext = {}) {
    const fakeMapContext = {
        register: () => {},
        getMappingVersion: () => ({id: 1}),
        ...mapContext,
    };

    return {
        isMapAdmin: () => false,
        getCurrentFloor: () => ({id: 1}),
        getMapContext: () => fakeMapContext,
    };
}

beforeEach(() => {
    vi.stubGlobal('MapState', MapState);
    vi.stubGlobal('EnemySelection', EnemySelection);
    vi.stubGlobal('AdminEnemy', AdminEnemy);
    // The Handlebars template that renders the tooltip body echoes the name so a test can change the rendered text
    // by changing the npc, and renders the click hint and the raid marker shortcut hint the same way the real template
    // does - conditionally on click_hint and show_raid_marker_shortcut.
    vi.stubGlobal('Handlebars', {
        templates: {
            enemy_tooltip_template: (data) =>
                `<div>${data.name}</div>${data.click_hint ? `<div>${data.click_hint}</div>` : ''}${data.show_raid_marker_shortcut ? '<div>shift+right-click</div>' : ''}`,
        },
    });
    // getHandlebarsDefaultVariables() reads these sitescripts globals.
    vi.stubGlobal('isUserAdmin', false);
    vi.stubGlobal('csrfToken', 'csrf');
    vi.stubGlobal('getState', () => makeFakeState());
});

afterEach(() => {
    vi.unstubAllGlobals();
    vi.restoreAllMocks();
});

/**
 * A fake Leaflet layer mirroring Leaflet's own tooltip semantics: getTooltip() is undefined before
 * the first bind and null after unbindTooltip(). Records how often bindTooltip() was called so a
 * test can assert that redundant rebinds are still avoided.
 */
function makeFakeLayer() {
    return {
        _tooltip: undefined,
        bindCount: 0,
        getTooltip() {
            return this._tooltip;
        },
        bindTooltip(text, options) {
            this._tooltip = {text, options};
            this.bindCount++;
        },
        unbindTooltip() {
            this._tooltip = null;
        },
    };
}

/**
 * The enemy map object group as Enemy sees it: canvas rendered only when there is a canvas path.
 * @param {Object|null} canvasPath
 */
function makeFakeMapObjectGroupManager(canvasPath = null) {
    return fakeMapObjectGroupManager((name) => name === MAP_OBJECT_GROUP_ENEMY ? {
        isCanvasRendered: () => canvasPath !== null,
        getCanvasPath: () => canvasPath,
    } : null);
}

/**
 * A fake DungeonMap exposing only what Enemy touches: an event bus, edit/state accessors.
 */
function makeFakeMap(canvasPath = null) {
    // Built on the real prototype: MapObject asserts `map instanceof DungeonMap`.
    return Object.assign(Object.create(DungeonMap.prototype), {
        mapObjectGroupManager: makeFakeMapObjectGroupManager(canvasPath),
        options: {edit: false},
        register: () => {},
        unregister: () => {},
        getMapState: () => null,
    });
}

/**
 * Builds an Enemy with a fake map/layer and an npc, with its tooltip already bound once.
 */
function makeBoundEnemy(npcName = 'Murkbrine Shorerunner') {
    const layer = makeFakeLayer();
    const enemy = new Enemy(makeFakeMap(), layer);
    enemy.npc = {id: 1, name: npcName};
    enemy.getVisualData = () => ({info: [], custom: []});
    enemy.bindTooltip();

    return {enemy, layer};
}

describe('Enemy#bindTooltip (#3670)', () => {
    test('bindTooltip_givenTooltipWasUnboundAndTextUnchanged_rebindsTheTooltip', () => {
        // Arrange: a layer swap unbinds without resetting tooltipText
        const {enemy, layer} = makeBoundEnemy();
        const textBefore = enemy.tooltipText;
        enemy.unbindTooltip();
        expect(layer.getTooltip()).toBeNull();

        // Act
        enemy.bindTooltip();

        // Assert
        expect(layer.getTooltip()).not.toBeNull();
        expect(layer.getTooltip().text).toBe(textBefore);
    });

    test('bindTooltip_givenTooltipStillBoundAndTextUnchanged_doesNotRebind', () => {
        // Arrange
        const {enemy, layer} = makeBoundEnemy();
        expect(layer.bindCount).toBe(1);

        // Act
        enemy.bindTooltip();

        // Assert: the guard still short-circuits redundant work
        expect(layer.bindCount).toBe(1);
    });

    test('bindTooltip_givenTheTextChanged_rebindsWithTheNewText', () => {
        // Arrange
        const {enemy, layer} = makeBoundEnemy();
        enemy.npc = {id: 2, name: 'Deathwhisper Necrolyte'};

        // Act
        enemy.bindTooltip();

        // Assert
        expect(layer.bindCount).toBe(2);
        expect(layer.getTooltip().text).toContain('Deathwhisper Necrolyte');
    });

    test('bindTooltip_givenAClickHint_showsItInTheTooltip', () => {
        // Arrange
        const {enemy, layer} = makeBoundEnemy();
        enemy.getClickHint = () => 'Click to keep';

        // Act
        enemy.bindTooltip();

        // Assert
        expect(layer.getTooltip().text).toContain('<div>Click to keep</div>');
    });

    test('bindTooltip_givenNoLayer_doesNothing', () => {
        // Arrange
        const enemy = new Enemy(makeFakeMap(), null);
        enemy.npc = {id: 1, name: 'Murkbrine Shorerunner'};
        enemy.getVisualData = () => ({info: [], custom: []});

        // Act + Assert: no layer to bind to, so this must not throw
        expect(() => enemy.bindTooltip()).not.toThrow();
        expect(enemy.tooltipText).toBe('');
    });
});

// ---------------------------------------------------------------------------
// Enemy#_assignPopup: an enemy's edit popup must stay unbound for as long as a map state is active.
//
// setPopupEnabled() unbinds it when a map state starts, but save()/setSynced() call _assignPopup()
// straight through and bypass that gate. During an EnemySelection that survives more than one click -
// the enemy forces checkpoint flow, which deliberately never stops itself - every click saves the
// clicked enemy AND each of its pack buddies, so their popups came back mid-selection. The next click
// on any of them opened the edit popup, which the closePopup() in that click's own save-success shut
// again: a popup flashing up on nearly every assignment.
// ---------------------------------------------------------------------------

/**
 * Extends the fake layer with Leaflet's popup surface: getPopup() is undefined before the first bind
 * and null after unbindPopup(), and event handlers are recorded so the popupopen cleanup is visible.
 */
function makeFakePopupLayer() {
    return Object.assign(makeFakeLayer(), {
        _popup: undefined,
        handlers: {},
        getPopup() {
            return this._popup;
        },
        bindPopup(html) {
            this._popup = {html};
        },
        unbindPopup() {
            this._popup = null;
        },
        on(event, fn) {
            (this.handlers[event] = this.handlers[event] || []).push(fn);
        },
        off(event) {
            delete this.handlers[event];
        },
    });
}

/**
 * A fake DungeonMap in edit mode that drives the real `map:mapstatechanged` chain: setMapState()
 * flips what getMapState() returns and then calls the handler Enemy registered in its constructor,
 * exactly as DungeonMap does.
 */
function makeFakeEditMap(canvasPath = null) {
    return Object.assign(Object.create(DungeonMap.prototype), {
        mapObjectGroupManager: makeFakeMapObjectGroupManager(canvasPath),
        options: {edit: true},
        _mapState: null,
        _handlers: [],
        register(event, context, fn) {
            if (event === 'map:mapstatechanged') {
                this._handlers.push(fn);
            }
        },
        unregister() {
        },
        getMapState() {
            return this._mapState;
        },
        setMapState(mapState) {
            this._mapState = mapState;
            for (const fn of this._handlers) {
                fn({data: {newMapState: mapState}});
            }
        },
    });
}

/**
 * An enemy on an editable map that wants a popup - i.e. what an AdminEnemy is on the admin mapping
 * page (a base Enemy, not an AdminEnemy, returns false from isEditable(), so it never gets one at
 * all).
 */
function makeEditableEnemy() {
    const map = makeFakeEditMap();
    const layer = makeFakePopupLayer();
    const enemy = new Enemy(map, layer);
    enemy.npc = {id: 1, name: 'Murkbrine Shorerunner'};
    enemy.getVisualData = () => ({info: [], custom: []});
    enemy.isEditable = () => true;
    // The edit form's markup is irrelevant to whether a popup gets bound.
    enemy._getPopupHtml = () => '<div>popup</div>';

    return {enemy, layer, map};
}

describe('Enemy#_assignPopup during a map state', () => {
    test('_assignPopup_givenNoMapState_bindsThePopup', () => {
        // Arrange
        const {enemy, layer} = makeEditableEnemy();

        // Act
        enemy._assignPopup();

        // Assert: the guard must not break the ordinary case it wraps
        expect(layer.getPopup()).not.toBeNull();
    });

    test('_assignPopup_givenAnActiveMapState_leavesThePopupUnbound', () => {
        // Arrange: the enemy was saved while an enemy selection is running (setSynced -> _assignPopup)
        const {enemy, layer, map} = makeEditableEnemy();
        map.setMapState(new MapState());

        // Act
        enemy._assignPopup();

        // Assert
        expect(layer.getPopup()).toBeNull();
        expect(layer.handlers['popupopen']).toBeUndefined();
    });

    test('_assignPopup_givenAnActiveMapStateAndAPreviouslyBoundPopup_unbindsIt', () => {
        // Arrange
        const {enemy, layer, map} = makeEditableEnemy();
        enemy._assignPopup();
        expect(layer.getPopup()).not.toBeNull();

        // Act
        map.setMapState(new MapState());
        enemy._assignPopup();

        // Assert
        expect(layer.getPopup()).toBeNull();
    });

    test('setPopupEnabled_givenAPopupBoundOutsideTheFlag_stillUnbindsWhenAMapStateStarts', () => {
        // Arrange: exactly the page-load situation - setSynced(true) bound the popup through
        // _assignPopup(), which never touches isPopupEnabled, so the flag still reads false.
        const {enemy, layer, map} = makeEditableEnemy();
        enemy._assignPopup();
        expect(layer.getPopup()).not.toBeNull();
        expect(enemy.isPopupEnabled).toBe(false);

        // Act: the mapper hits "Select enemies"
        map.setMapState(new MapState());

        // Assert: the old `!enabled && this.isPopupEnabled` guard short-circuited here, leaving the
        // popup bound - so the first enemy click of the selection opened it.
        expect(layer.getPopup()).toBeNull();
    });

    test('_assignPopup_givenTheMapStateEnded_bindsThePopupAgain', () => {
        // Arrange: a save during the selection must not leave the popup dead afterwards
        const {enemy, layer, map} = makeEditableEnemy();
        map.setMapState(new MapState());
        enemy._assignPopup();
        expect(layer.getPopup()).toBeNull();

        // Act: DungeonMap clears the state, which runs setPopupEnabled(true) via mapstatechanged
        map.setMapState(null);

        // Assert
        expect(layer.getPopup()).not.toBeNull();
        expect(enemy.isPopupEnabled).toBe(true);
    });
});

// ---------------------------------------------------------------------------
// The tooltip's "shift + right-click to assign a raid marker" hint (#3703).
//
// bindTooltip() caches the rendered text and only rebinds when it changes, so anything baked into it
// that depends on the current map state sticks. canOpenRaidMarkerMenu() is exactly that (it requires
// no active map state), and plenty of rebinds happen while a map state is running: EnemyVisual used
// to bindTooltip() straight from the circle menu's select callback, and MapObjectGroup#
// setLayerToMapObject() unbinds + rebinds on every floor switch, which does not clear the map state.
// Either dropped the hint from the tooltip for good, until something else happened to change the text.
// ---------------------------------------------------------------------------

/**
 * An enemy on an editable map, i.e. the route editor where raid markers can be assigned.
 */
function makeRaidMarkerEnemy() {
    const map = makeFakeEditMap();
    // The popup surface is needed too: starting/stopping a map state runs setPopupEnabled().
    const layer = makeFakePopupLayer();
    const enemy = new Enemy(map, layer);
    enemy.npc = {id: 1, name: 'Murkbrine Shorerunner'};
    enemy.getVisualData = () => ({info: [], custom: []});

    return {enemy, layer, map};
}

describe('Enemy raid marker shortcut hint (#3703)', () => {
    test('supportsRaidMarkerMenu_givenAnActiveMapState_staysTrue', () => {
        // Arrange
        const {enemy, map} = makeRaidMarkerEnemy();
        expect(enemy.supportsRaidMarkerMenu()).toBe(true);

        // Act
        map.setMapState(new MapState());

        // Assert: the tooltip hint is built from this, so it must not follow the map state
        expect(enemy.supportsRaidMarkerMenu()).toBe(true);
    });

    test('canOpenRaidMarkerMenu_givenAnActiveMapState_returnsFalse', () => {
        // Arrange
        const {enemy, map} = makeRaidMarkerEnemy();

        // Act
        map.setMapState(new MapState());

        // Assert: opening a second circle menu on top of the current one stays blocked
        expect(enemy.canOpenRaidMarkerMenu()).toBe(false);
    });

    test('bindTooltip_givenARebindWhileAMapStateIsActive_keepsTheShortcutHint', () => {
        // Arrange: the tooltip as it renders before the raid marker menu is opened
        const {enemy, layer, map} = makeRaidMarkerEnemy();
        enemy.bindTooltip();
        expect(layer.getTooltip().text).toContain('shift+right-click');

        // Act: something rebinds the tooltip while a map state is still active - a floor switch
        // during a selection, or the circle menu's own select callback before #3703 removed it
        map.setMapState(new MapState());
        enemy.npc = {id: 2, name: 'Deathwhisper Necrolyte'};
        enemy.bindTooltip();
        map.setMapState(null);

        // Assert
        expect(layer.getTooltip().text).toContain('shift+right-click');
    });

    test('supportsRaidMarkerMenu_givenANonEditableMap_returnsFalse', () => {
        // Arrange
        const enemy = new Enemy(makeFakeMap(), makeFakeLayer());

        // Act / Assert: no hint when the route cannot be edited at all
        expect(enemy.supportsRaidMarkerMenu()).toBe(false);
    });

    test('supportsRaidMarkerMenu_givenAnAdminEnemy_returnsFalse', () => {
        // Arrange
        const adminEnemy = new AdminEnemy(makeFakeEditMap(), makeFakePopupLayer());

        // Act / Assert: raid markers do not exist on the admin mapping page
        expect(adminEnemy.supportsRaidMarkerMenu()).toBe(false);
    });
});

// ---------------------------------------------------------------------------
// Enemy#getWowheadLinkForGameVersion: the map's spell links open Wowhead in the visitor's language.
// ---------------------------------------------------------------------------

describe('Enemy#getWowheadLinkForGameVersion', () => {
    const originalGetLocale = globalThis.lang.getLocale;

    afterEach(() => {
        globalThis.lang.getLocale = originalGetLocale;
    });

    test.each([
        ['en_US', 'retail', 'https://www.wowhead.com/spell=123/frost-nova'],
        ['de_DE_ai', 'retail', 'https://www.wowhead.com/de/spell=123/frost-nova'],
        ['de_DE', 'classic', 'https://www.wowhead.com/classic/de/spell=123/frost-nova'],
        ['es_MX_ai', 'wotlk', 'https://www.wowhead.com/wrath/mx/spell=123/frost-nova'],
        ['en_US', 'tbc', 'https://www.wowhead.com/tbc/spell=123/frost-nova'],
        ['de_DE', 'sod', 'https://www.wowhead.com/classic/de/spell=123/frost-nova'],
        ['uk_UA', 'retail', 'https://www.wowhead.com/spell=123/frost-nova'],
    ])('getWowheadLinkForGameVersion_givenLocale %s on %s_returnsThatLocalesWowheadPage', (locale, gameVersionKey, expected) => {
        // Arrange
        globalThis.lang.getLocale = () => locale;
        const enemy = new Enemy(makeFakeMap(), null);

        // Act
        const result = enemy.getWowheadLinkForGameVersion({key: gameVersionKey}, {id: 123, name: 'Frost Nova'});

        // Assert
        expect(result).toBe(expected);
    });

    test('getWowheadLinkForGameVersion_givenNameWithoutLatinCharacters_omitsTheSlug', () => {
        // Arrange
        globalThis.lang.getLocale = () => 'zh_CN_ai';
        const enemy = new Enemy(makeFakeMap(), null);

        // Act
        const result = enemy.getWowheadLinkForGameVersion({key: 'retail'}, {id: 123, name: '冰霜新星'});

        // Assert
        expect(result).toBe('https://www.wowhead.com/cn/spell=123');
    });
});

describe('Enemy#assignRaidMarker', () => {
    const originalGetState = global.getState;
    const originalAjax = global.$.ajax;

    afterEach(() => {
        global.getState = originalGetState;
        global.$.ajax = originalAjax;
    });

    test('assignRaidMarker_givenRaidMarkerKey_postsRaidMarkerKeyAndAppliesItOnSuccess', () => {
        // Arrange
        global.getState = () => ({
            getMapContext: () => ({getPublicKey: () => 'abc123'}),
        });
        global.$.ajax = vi.fn(options => options.success());
        const enemy = Object.create(Enemy.prototype);
        enemy.id = 42;
        enemy.map = {leafletMap: {closePopup: vi.fn()}};
        enemy.signal = vi.fn();

        // Act
        enemy.assignRaidMarker('skull');

        // Assert
        expect(global.$.ajax).toHaveBeenCalledTimes(1);
        const ajaxOptions = global.$.ajax.mock.calls[0][0];
        expect(ajaxOptions.url).toBe('/ajax/abc123/raidmarker/42');
        expect(ajaxOptions.data).toEqual({raid_marker_key: 'skull'});
        expect(enemy.raid_marker_key).toBe('skull');
        expect(enemy.signal).toHaveBeenCalledWith('enemy:set_raid_marker', {key: 'skull'});
        expect(enemy.map.leafletMap.closePopup).toHaveBeenCalledTimes(1);
    });

    test('assignRaidMarker_givenTheRequestHasNotSucceeded_leavesTheRaidMarkerAlone', () => {
        // Arrange
        global.getState = () => ({
            getMapContext: () => ({getPublicKey: () => 'abc123'}),
        });
        global.$.ajax = vi.fn();
        const enemy = Object.create(Enemy.prototype);
        enemy.id = 42;
        enemy.raid_marker_key = 'cross';
        enemy.map = {leafletMap: {closePopup: vi.fn()}};
        enemy.signal = vi.fn();

        // Act
        enemy.assignRaidMarker('');

        // Assert
        expect(global.$.ajax.mock.calls[0][0].data).toEqual({raid_marker_key: ''});
        expect(enemy.raid_marker_key).toBe('cross');
        expect(enemy.signal).not.toHaveBeenCalled();
        expect(enemy.map.leafletMap.closePopup).not.toHaveBeenCalled();
    });
});

/**
 * An enemy on a read-only map whose enemies are drawn on the enemy canvas, with the marker and the
 * canvas path both recording their tooltip and their handlers.
 */
function makeCanvasEnemy() {
    const layer = makeFakePopupLayer();
    const canvasPath = makeFakePopupLayer();
    const map = makeFakeMap(canvasPath);
    map._mapState = null;
    map.getMapState = () => map._mapState;
    const enemy = new Enemy(map, layer);
    enemy.npc = {id: 1, name: 'Murkbrine Shorerunner'};
    enemy.getVisualData = () => ({info: [], custom: []});
    const signals = [];
    enemy.signal = (name, data) => signals.push([name, data]);

    return {enemy, layer, canvasPath, map, signals};
}

/**
 * Calls every handler a fake layer recorded for the event, and returns the signals they sent.
 */
function fireOn(target, event, data, signals) {
    signals.length = 0;
    for (const fn of target.handlers[event] ?? []) {
        fn(data);
    }

    return signals.map(([name]) => name);
}

describe('Enemy on the enemy canvas (#5185)', () => {
    test('onLayerInit_givenACanvasPathAndAClick_signalsEnemyClickedLikeTheMarker', () => {
        // Arrange
        const {enemy, layer, canvasPath, signals} = makeCanvasEnemy();
        enemy.onLayerInit();
        const clickEvent = {originalEvent: {shiftKey: false}};

        // Act
        const markerSignals = fireOn(layer, 'click', clickEvent, signals);
        const canvasSignals = fireOn(canvasPath, 'click', clickEvent, signals);

        // Assert
        expect(markerSignals).toEqual(['enemy:clicked']);
        expect(canvasSignals).toEqual(markerSignals);
        expect(signals[0][1]).toEqual({clickEvent: clickEvent});
    });

    test('onLayerInit_givenACanvasPathAndAClickDuringAnEnemySelection_signalsEnemySelected', () => {
        // Arrange
        const {enemy, canvasPath, map, signals} = makeCanvasEnemy();
        enemy.onLayerInit();
        enemy.selectable = true;
        map._mapState = new EnemySelection();

        // Act
        const canvasSignals = fireOn(canvasPath, 'click', {originalEvent: {shiftKey: false}}, signals);

        // Assert
        expect(canvasSignals).toEqual(['enemy:selected']);
    });

    test('onLayerInit_givenACanvasPathAndARightClick_signalsEnemyContextMenuLikeTheMarker', () => {
        // Arrange
        const {enemy, layer, canvasPath, signals} = makeCanvasEnemy();
        enemy.onLayerInit();
        const contextMenuEvent = {originalEvent: {shiftKey: false}};

        // Act
        const markerSignals = fireOn(layer, 'contextmenu', contextMenuEvent, signals);
        const canvasSignals = fireOn(canvasPath, 'contextmenu', contextMenuEvent, signals);

        // Assert
        expect(markerSignals).toEqual(['enemy:contextmenu']);
        expect(canvasSignals).toEqual(markerSignals);
        expect(signals[0][1]).toEqual({contextMenuEvent: contextMenuEvent});
    });

    test('onLayerInit_givenACanvasPathAndAShiftRightClick_signalsTheRaidMarkerContextMenu', () => {
        // Arrange
        const {enemy, canvasPath, signals} = makeCanvasEnemy();
        enemy.onLayerInit();
        enemy.canOpenRaidMarkerMenu = () => true;

        // Act
        const canvasSignals = fireOn(canvasPath, 'contextmenu', {originalEvent: {shiftKey: true}}, signals);

        // Assert
        expect(canvasSignals).toEqual(['enemy:raidmarker_contextmenu']);
    });

    test('onLayerInit_givenDomMarkers_bindsOnlyTheMarker', () => {
        // Arrange
        const layer = makeFakePopupLayer();
        const enemy = new Enemy(makeFakeMap(), layer);

        // Act
        enemy.onLayerInit();

        // Assert
        expect(enemy.getCanvasPath()).toBeNull();
        expect(layer.handlers.click).toHaveLength(1);
        expect(layer.handlers.contextmenu).toHaveLength(1);
    });

    test('bindTooltip_givenACanvasPath_bindsTheMarkersTooltipToIt', () => {
        // Arrange
        const {enemy, layer, canvasPath} = makeCanvasEnemy();

        // Act
        enemy.bindTooltip();

        // Assert
        expect(canvasPath.getTooltip()).toEqual(layer.getTooltip());
        expect(canvasPath.getTooltip()?.text).toContain('Murkbrine Shorerunner');
    });

    test('bindTooltip_givenTheCanvasPathLostItsTooltip_rebindsIt', () => {
        // Arrange
        const {enemy, canvasPath} = makeCanvasEnemy();
        enemy.bindTooltip();
        canvasPath.unbindTooltip();

        // Act
        enemy.bindTooltip();

        // Assert
        expect(canvasPath.getTooltip()?.text).toContain('Murkbrine Shorerunner');
    });

    test('unbindTooltip_givenACanvasPath_unbindsItsTooltipToo', () => {
        // Arrange
        const {enemy, canvasPath} = makeCanvasEnemy();
        enemy.bindTooltip();

        // Act
        enemy.unbindTooltip();

        // Assert
        expect(canvasPath.getTooltip()).toBeNull();
    });
});

/**
 * An enemy that wants a popup, with both its marker and its canvas path recording popup binds.
 */
function makeEditableCanvasEnemy() {
    const canvasPath = makeFakePopupLayer();
    const map = makeFakeEditMap(canvasPath);
    const layer = makeFakePopupLayer();
    const enemy = new Enemy(map, layer);
    enemy.npc = {id: 1, name: 'Murkbrine Shorerunner'};
    enemy.getVisualData = () => ({info: [], custom: []});
    enemy.isEditable = () => true;
    enemy._getPopupHtml = () => '<div>popup</div>';

    return {enemy, layer, canvasPath, map};
}

describe('Enemy popup on the enemy canvas (#5185)', () => {
    test('_assignPopup_givenACanvasPath_bindsThePopupToItToo', () => {
        // Arrange
        const {enemy, layer, canvasPath} = makeEditableCanvasEnemy();

        // Act
        enemy._assignPopup();

        // Assert
        expect(layer.getPopup()).not.toBeNull();
        expect(canvasPath.getPopup()).toEqual(layer.getPopup());
    });

    test('_assignPopup_givenACanvasPathDuringAMapState_unbindsItsPopup', () => {
        // Arrange
        const {enemy, canvasPath, map} = makeEditableCanvasEnemy();
        enemy._assignPopup();
        map._mapState = new MapState();

        // Act
        enemy._assignPopup();

        // Assert
        expect(canvasPath.getPopup()).toBeNull();
    });

    test('setPopupEnabled_givenFalseAndACanvasPath_unbindsItsPopup', () => {
        // Arrange
        const {enemy, canvasPath} = makeEditableCanvasEnemy();
        enemy._assignPopup();

        // Act
        enemy.setPopupEnabled(false);

        // Assert
        expect(canvasPath.getPopup()).toBeNull();
        expect(canvasPath.handlers.popupopen).toBeUndefined();
    });
});

// ---------------------------------------------------------------------------
// Enemy#_getAttributes: the mapping editor's per-enemy difficulty field offers every DungeonDifficulty.
// ---------------------------------------------------------------------------

describe('Enemy#_getAttributes dungeon_difficulty', () => {
    test('_getAttributes_givenAnyEnemy_offersEveryDungeonDifficulty', () => {
        // Arrange
        const enemy = new Enemy(makeFakeMap(), null);

        // Act
        const attribute = enemy._getAttributes(true).find((candidate) => candidate.name === 'dungeon_difficulty');

        // Assert
        expect(attribute.values).toEqual([
            {id: 1, name: 'dungeons.difficulty.1'},
            {id: 2, name: 'dungeons.difficulty.2'},
            {id: 3, name: 'dungeons.difficulty.3'},
            {id: 4, name: 'dungeons.difficulty.4'},
        ]);
    });
});

// ---------------------------------------------------------------------------
// Enemy#getVisualData: the bolstering whitelist reads the npc payload of the dungeon map context.
// ---------------------------------------------------------------------------

describe('Enemy#getVisualData bolstering whitelist', () => {
    beforeEach(() => {
        global.Handlebars.templates.map_sidebar_enemy_info_custom_template = (data) => data.html;
    });

    test('getVisualData_givenNpcWithBolsteringWhitelist_listsEveryWhitelistedNpcName', () => {
        // Arrange
        global.getState = () => makeFakeState({
            getNpcHealth: () => 1000,
            getNpcHealthPercentage: () => 100,
            getNpcWorthScore: () => null,
            getMappingVersion: () => ({id: 1, game_version: {key: 'classic'}}),
        });
        const enemy = new Enemy(makeFakeMap(), null);
        enemy.getPackGroup = () => null;
        enemy.npc = {
            id: 1,
            name: 'Bolstered npc',
            npc_bolstering_whitelists: [
                {whitelist_npc: {name: 'First whitelisted npc'}},
                {whitelist_npc: {name: 'Second whitelisted npc'}},
            ],
        };

        // Act
        const visualData = enemy.getVisualData();

        // Assert
        expect(visualData.custom).toHaveLength(1);
        expect(visualData.custom[0].html).toContain('First whitelisted npc<br>Second whitelisted npc');
    });
});

describe('Enemy#_getWorthScoreInfo', () => {
    const originalGet = globalThis.lang.get;

    beforeEach(() => {
        globalThis.lang.get = (key, params = {}) => Object.entries(params)
            .reduce((text, [name, value]) => text.replace(`:${name}`, value), key);
    });

    afterEach(() => {
        globalThis.lang.get = originalGet;
    });

    /**
     * @param {Object} worthScore
     */
    function getWorthScoreInfo(worthScore) {
        const enemy = new Enemy(makeFakeMap(), makeFakeLayer());

        return enemy._getWorthScoreInfo(Object.assign({
            key_level_min: 7,
            key_level_max: 11,
            score: null,
            kill_rate: null,
            wipe_rate: null,
        }, worthScore));
    }

    test('getWorthScoreInfo_givenAScoreAndKillRate_showsTheSignedScoreBesideTheKillRate', () => {
        // Arrange
        const worthScore = {score: 1.26, kill_rate: 0.85};

        // Act
        const info = getWorthScoreInfo(worthScore);

        // Assert
        expect(info.key).toBe('js.sidebar_enemy_worth_score_label');
        expect(info.value).toContain('text-success');
        expect(info.value).toContain('+1.3</span>');
        expect(info.value).toContain('js.sidebar_enemy_worth_score_killed_label');
    });

    test('getWorthScoreInfo_givenNoScore_showsADashBesideTheKillRate', () => {
        // Arrange
        const worthScore = {score: null, kill_rate: 0.1};

        // Act
        const info = getWorthScoreInfo(worthScore);

        // Assert
        expect(info.value).toBe('- &middot; js.sidebar_enemy_worth_score_killed_label');
    });

    test('getWorthScoreInfo_givenANegativeScore_marksItAsPoorValue', () => {
        // Arrange
        const worthScore = {score: -0.84, kill_rate: 0.5};

        // Act
        const info = getWorthScoreInfo(worthScore);

        // Assert
        expect(info.value).toContain('text-danger');
        expect(info.value).toContain('-0.8</span>');
    });

    test('getWorthScoreInfo_givenABossWipeRate_showsItInsteadOfTheKillRate', () => {
        // Arrange
        const worthScore = {kill_rate: 1, wipe_rate: 0.25};

        // Act
        const info = getWorthScoreInfo(worthScore);

        // Assert
        expect(info.value).toContain('js.sidebar_enemy_worth_score_wipes_label');
        expect(info.value).not.toContain('js.sidebar_enemy_worth_score_killed_label');
    });
});

describe('Enemy#getVisualData worth score', () => {
    /**
     * @param {Object} mapContext
     */
    function getVisualDataFor(mapContext) {
        vi.stubGlobal('getState', () => ({...makeFakeState(), getMapContext: () => mapContext}));
        const enemy = new Enemy(makeFakeMap(), null);
        enemy.getPackGroup = () => null;
        enemy.npc = {id: 42, name: 'Scored npc'};

        return enemy.getVisualData();
    }

    /**
     * @param {Array} calls Receives the arguments of every getNpcWorthScore() call
     * @param {Object|null} worthScore
     * @param {Object} mapContext The object to add the members to
     */
    function makeMapContext(calls, worthScore, mapContext = {}) {
        return Object.assign(mapContext, {
            register: () => {},
            getNpcHealth: () => 1000,
            getNpcHealthPercentage: () => 100,
            getMappingVersion: () => ({id: 1, game_version: {key: 'classic'}}),
            getNpcWorthScore: (...args) => {
                calls.push(args);

                return worthScore;
            },
        });
    }

    test('getVisualData_givenAWorthScoreOutsideARoute_addsItsRowForTheBracketWithTheMostRuns', () => {
        // Arrange
        const calls = [];
        const mapContext = makeMapContext(calls, {key_level_min: 7, key_level_max: 11, run_count: 3, score: 1.2, kill_rate: 0.8, wipe_rate: null});

        // Act
        const visualData = getVisualDataFor(mapContext);

        // Assert
        expect(calls).toEqual([[42, null]]);
        expect(visualData.info.map((info) => info.key)).toContain('js.sidebar_enemy_worth_score_label');
    });

    test('getVisualData_givenARouteMapContext_asksForTheBracketOfTheRoutesKeyLevel', () => {
        // Arrange
        const calls = [];
        const mapContext = makeMapContext(calls, null, Object.create(MapContextDungeonRoute.prototype));
        Object.assign(mapContext, {
            getLevelMin: () => 12,
            hasAffix: () => false,
        });

        // Act
        const visualData = getVisualDataFor(mapContext);

        // Assert
        expect(calls).toEqual([[42, 12]]);
        expect(visualData.info.map((info) => info.key)).not.toContain('js.sidebar_enemy_worth_score_label');
    });
});

describe('AdminEnemy#bindTooltip worth score', () => {
    beforeEach(() => {
        vi.spyOn(c.map.enemy, 'calculateSize').mockReturnValue(1);
        global.Handlebars.templates.map_enemy_tooltip_template = (data) => JSON.stringify({
            worth_score_label: data.worth_score_label,
            worth_score: data.worth_score,
        });
    });

    /**
     * Runs the real AdminEnemy#bindTooltip() on a bare admin enemy and returns what it handed the template.
     * @param {Object|null} worthScore What the map context answers for the enemy's npc
     */
    function bindAdminTooltip(worthScore) {
        vi.stubGlobal('getState', () => makeFakeState({
            getNpcHealth: () => 1000,
            getNpcsMinHealth: () => 1,
            getNpcsMaxHealth: () => 2,
            getGameVersionById: () => ({name: 'retail'}),
            getNpcWorthScore: () => worthScore,
        }));
        const layer = makeFakeLayer();
        const adminEnemy = Object.create(RealAdminEnemy.prototype);
        Object.assign(adminEnemy, {
            layer: layer,
            npc: {id: 42, name: 'Scored npc', npc_healths: []},
            enemy_forces: 0,
            enemy_forces_override: null,
            enemy_pack_id: null,
            enemy_patrol_id: null,
            visual: null,
            unbindTooltip: () => {},
        });

        adminEnemy.bindTooltip();

        return JSON.parse(layer.getTooltip().text);
    }

    test('bindTooltip_givenAWorthScore_passesItsRowToTheTemplate', () => {
        // Arrange
        const worthScore = {key_level_min: 7, key_level_max: 11, score: 1.2, kill_rate: 0.8, wipe_rate: null};

        // Act
        const data = bindAdminTooltip(worthScore);

        // Assert
        expect(data.worth_score_label).toBe('js.sidebar_enemy_worth_score_label');
        expect(data.worth_score).toContain('+1.2</span>');
    });

    test('bindTooltip_givenNoWorthScore_passesNoRow', () => {
        // Act
        const data = bindAdminTooltip(null);

        // Assert
        expect(data.worth_score).toBeNull();
    });
});
