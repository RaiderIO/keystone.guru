import {AdminDungeonMap} from './admin/admindungeonmap.ts';
import {AdminEnemy} from './admin/adminenemy.ts';
import {AdminPanelControls} from './admin/adminpanelcontrols.ts';
import {EnemyCanvasSpriteCache} from './enemyvisuals/canvas/enemycanvasspritecache.ts';
import {EnemyCanvasStyleProbe} from './enemyvisuals/canvas/enemycanvasstyleprobe.ts';
import {EnemyCanvasLayerGroup, EnemyCanvasRenderer, EnemyPath} from './enemyvisuals/canvas/enemypath.ts';
import {EnemyVisual} from './enemyvisuals/enemyvisual.ts';
import {PlayerPositionPlayer} from './input/playerpositionplayer.ts';
import {UserMousePositionPlayer} from './input/usermousepositionplayer.ts';
import {AdDisplayControls} from './mapcontrols/addisplaycontrols.ts';
import {DrawControls} from './mapcontrols/drawcontrols.ts';
import {DungeonSpeedrunRequiredNpcsControls} from './mapcontrols/dungeonspeedrunrequirednpcscontrols.ts';
import {EchoControls} from './mapcontrols/echocontrols.ts';
import {EnemyForcesControls} from './mapcontrols/enemyforcescontrols.ts';
import {EnemyVisualControls} from './mapcontrols/enemyvisualcontrols.ts';
import {FactionDisplayControls} from './mapcontrols/factiondisplaycontrols.ts';
import {AddAwakenedObeliskGatewayMapState} from './mapstate/addawakenedobeliskgatewaymapstate.ts';
import {AddKillZoneMapState} from './mapstate/addkillzonemapstate.ts';
import {DeleteMapState} from './mapstate/deletemapstate.ts';
import {EditMapState} from './mapstate/editmapstate.ts';
import {DungeonRouteSearchEnemySelection} from './mapstate/enemyselection/dungeonroutesearchenemyselection.ts';
import {EditKillZoneEnemySelection} from './mapstate/enemyselection/editkillzoneenemyselection.ts';
import {EnemyForcesCheckpointEnemySelection} from './mapstate/enemyselection/enemyforcescheckpointenemyselection.ts';
import {EnemyMultiEditEnemySelection} from './mapstate/enemyselection/enemymultieditenemyselection.ts';
import {EnemyPatrolEnemySelection} from './mapstate/enemyselection/enemypatrolenemyselection.ts';
import {MDTEnemySelection} from './mapstate/enemyselection/mdtenemyselection.ts';
import {SelectKillZoneEnemySelectionOverpull} from './mapstate/enemyselection/selectkillzoneenemyselectionoverpull.ts';
import {ViewKillZoneEnemySelection} from './mapstate/enemyselection/viewkillzoneenemyselection.ts';
import {PatherMapState} from './mapstate/pathermapstate.ts';
import {RaidMarkerSelectMapState} from './mapstate/raidmarkerselectmapstate.ts';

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
