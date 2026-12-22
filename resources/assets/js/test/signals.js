// The SIGNALS a bundle class declares, read from its real source so tests never restate event names.
//
// The sources reach signal constants as bare globals (`DungeonMap.SIGNALS.MAP_REFRESH`), but most of those classes
// cannot be required in a test without loading half the bundle, and many tests replace them with stubs. A stub
// takes the real declaration with `static SIGNALS = signalsOf('DungeonMap');`, and a test that only needs something
// to send signals from uses `fakeEmitterOf('DungeonMap')`.

const fs = require('fs');
const path = require('path');

/** Class name => source file (relative to resources/assets/js/custom) declaring its SIGNALS */
const SIGNAL_SOURCES = {
    DungeonMap: 'dungeonmap.js',
    StateManager: 'statemanager.ts',
    MapContext: 'mapcontext/mapcontext.ts',
    MapContextDungeonRoute: 'mapcontext/mapcontextdungeonroute.ts',
    RouteOverlayManager: 'routeoverlay/routeoverlaymanager.ts',
    MapObjectGroup: 'mapobjectgroups/mapobjectgroup.ts',
    PathMapObjectGroup: 'mapobjectgroups/pathmapobjectgroup.ts',
    KillZoneMapObjectGroup: 'mapobjectgroups/killzonemapobjectgroup.ts',
    UserMousePositionMapObjectGroup: 'mapobjectgroups/usermousepositionmapobjectgroup.ts',
    KillZonePathMapObjectGroup: 'mapobjectgroups/killzonepathmapobjectgroup.ts',
    EnemyMapObjectGroup: 'mapobjectgroups/enemymapobjectgroup.ts',
    MapObjectGroupManager: 'mapobjectgroups/mapobjectgroupmanager.ts',
    Hotkeys: 'hotkeys.ts',
    EnemyVisual: 'enemyvisuals/enemyvisual.ts',
    MapObject: 'models/mapobject.ts',
    KillZone: 'models/killzone.ts',
    Enemy: 'models/enemy.ts',
    EnemyPack: 'models/enemypack.ts',
    EnemySelection: 'mapstate/enemyselection/enemyselection.ts',
    EnemyForcesManager: 'enemyforces/enemyforcesmanager.ts',
    EchoHandler: 'echo/echohandler.js',
    MessageHandler: 'echo/messagehandler/messagehandler.js',
    WhisperMessageHandler: 'echo/messagehandler/whisper/whispermessagehandler.js',
};

/** Classes in between that declare nothing themselves => the nearest ancestor that does */
const SIGNAL_INHERITANCE = {
    Signalable: null,
    PolylineMapObjectGroup: 'MapObjectGroup',
    VersionableMapObject: 'MapObject',
    Polyline: 'MapObject',
    HullPolyline: 'MapObject',
    MapState: 'Signalable',
    MapObjectMapState: 'Signalable',
};

const cache = {};

/**
 * @param {string} className
 * @returns {Object<string, string>}
 */
function signalsOf(className) {
    if (cache[className] !== undefined) {
        return cache[className];
    }

    let signals;
    if (Object.prototype.hasOwnProperty.call(SIGNAL_INHERITANCE, className)) {
        let ancestor = SIGNAL_INHERITANCE[className];
        signals = ancestor === null ? Object.freeze({}) : signalsOf(ancestor);
    } else if (Object.prototype.hasOwnProperty.call(SIGNAL_SOURCES, className)) {
        signals = parseSignals(className, SIGNAL_SOURCES[className]);
    } else {
        throw new Error(`signalsOf: unknown class ${className}`);
    }

    cache[className] = signals;

    return signals;
}

/**
 * @param {string} className
 * @param {string} file
 * @returns {Object<string, string>}
 */
function parseSignals(className, file) {
    const source = fs.readFileSync(path.join(__dirname, '../custom', file), 'utf8');
    const match = new RegExp(
        `class ${className}(?:<[^{]*>)? extends \\w+(?:<[^{]*>)? \\{\\s*static SIGNALS = Object\\.freeze\\(\\{\\s*\\.\\.\\.(\\w+)\\.SIGNALS,([^}]*)\\}\\);`
    ).exec(source);
    if (match === null) {
        throw new Error(`signalsOf: no SIGNALS declaration for ${className} in ${file}`);
    }

    const own = {};
    for (const [, key, value] of match[2].matchAll(/(\w+): '([^']+)'/g)) {
        own[key] = value;
    }

    return Object.freeze({...signalsOf(match[1]), ...own});
}

/**
 * A bare Signalable that declares the signals of `className`, to stand in for an emitter a test only sends from.
 * @param {string} className
 * @returns {Signalable}
 */
function fakeEmitterOf(className) {
    // The instance setup.js put on globalThis: Signalable.register() checks listeners with instanceof against it
    const FakeEmitter = {
        [className]: class extends globalThis.Signalable {
            static SIGNALS = signalsOf(className);
        },
    }[className];

    return new FakeEmitter();
}

module.exports = {signalsOf, fakeEmitterOf, SIGNAL_SOURCES};
