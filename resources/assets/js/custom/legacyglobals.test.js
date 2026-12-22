import {AdminDungeonMap} from './admin/admindungeonmap.js';
import {AdminEnemy} from './admin/adminenemy.js';
import {AdminPanelControls} from './admin/adminpanelcontrols.js';
import {EnemyCanvasSpriteCache} from './enemyvisuals/canvas/enemycanvasspritecache.ts';
import {EnemyCanvasStyleProbe} from './enemyvisuals/canvas/enemycanvasstyleprobe.ts';
import {EnemyCanvasLayerGroup, EnemyCanvasRenderer, EnemyPath} from './enemyvisuals/canvas/enemypath.ts';
import {EnemyVisual} from './enemyvisuals/enemyvisual.ts';
import {PlayerPositionPlayer} from './input/playerpositionplayer.ts';
import {UserMousePositionPlayer} from './input/usermousepositionplayer.ts';
import {AdDisplayControls} from './mapcontrols/addisplaycontrols.js';
import {DrawControls} from './mapcontrols/drawcontrols.js';
import {DungeonSpeedrunRequiredNpcsControls} from './mapcontrols/dungeonspeedrunrequirednpcscontrols.js';
import {EchoControls} from './mapcontrols/echocontrols.js';
import {EnemyForcesControls} from './mapcontrols/enemyforcescontrols.js';
import {EnemyVisualControls} from './mapcontrols/enemyvisualcontrols.js';
import {FactionDisplayControls} from './mapcontrols/factiondisplaycontrols.js';
import {AddAwakenedObeliskGatewayMapState} from './mapstate/addawakenedobeliskgatewaymapstate.js';
import {AddKillZoneMapState} from './mapstate/addkillzonemapstate.js';
import {DeleteMapState} from './mapstate/deletemapstate.js';
import {EditMapState} from './mapstate/editmapstate.js';
import {DungeonRouteSearchEnemySelection} from './mapstate/enemyselection/dungeonroutesearchenemyselection.js';
import {EditKillZoneEnemySelection} from './mapstate/enemyselection/editkillzoneenemyselection.js';
import {EnemyForcesCheckpointEnemySelection} from './mapstate/enemyselection/enemyforcescheckpointenemyselection.js';
import {EnemyMultiEditEnemySelection} from './mapstate/enemyselection/enemymultieditenemyselection.js';
import {EnemyPatrolEnemySelection} from './mapstate/enemyselection/enemypatrolenemyselection.js';
import {MDTEnemySelection} from './mapstate/enemyselection/mdtenemyselection.js';
import {SelectKillZoneEnemySelectionOverpull} from './mapstate/enemyselection/selectkillzoneenemyselectionoverpull.js';
import {ViewKillZoneEnemySelection} from './mapstate/enemyselection/viewkillzoneenemyselection.js';
import {PatherMapState} from './mapstate/pathermapstate.js';
import {RaidMarkerSelectMapState} from './mapstate/raidmarkerselectmapstate.js';

// ---------------------------------------------------------------------------
// The map states, enemy selections, map controls, input players, canvas enemy renderer and the admin map, enemy and
// panel controls are constructed or type-checked by their bare global name - by dungeonmap.js, the models, the map
// object groups, the admin classes and the inline code - which the browser resolves on window when that code runs.
// Each name must reach the class its module exports.
// ---------------------------------------------------------------------------

test.each(Object.entries({
    UserMousePositionPlayer,
    PlayerPositionPlayer,
    EditMapState,
    DeleteMapState,
    PatherMapState,
    AddKillZoneMapState,
    AddAwakenedObeliskGatewayMapState,
    RaidMarkerSelectMapState,
    DungeonRouteSearchEnemySelection,
    EditKillZoneEnemySelection,
    EnemyForcesCheckpointEnemySelection,
    EnemyPatrolEnemySelection,
    EnemyMultiEditEnemySelection,
    MDTEnemySelection,
    SelectKillZoneEnemySelectionOverpull,
    ViewKillZoneEnemySelection,
    EnemyCanvasStyleProbe,
    EnemyCanvasSpriteCache,
    EnemyPath,
    EnemyCanvasRenderer,
    EnemyCanvasLayerGroup,
    EnemyVisual,
    AdDisplayControls,
    DrawControls,
    DungeonSpeedrunRequiredNpcsControls,
    EchoControls,
    EnemyForcesControls,
    EnemyVisualControls,
    FactionDisplayControls,
    AdminDungeonMap,
    AdminEnemy,
    AdminPanelControls,
}))('globalThis_given%s_isTheClassItsModuleExports', (name, exportedClass) => {
    // Arrange / Act
    const resolved = globalThis[name];

    // Assert
    expect(resolved).toBe(exportedClass);
});
