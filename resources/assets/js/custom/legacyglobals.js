/**
 * Puts every export of the converted custom/ modules on window: the scripts still concatenated into
 * custom-{version}.js reach them as bare global names, so every converted module is listed here.
 *
 * The Vitest setup file imports this too, so tests of unconverted files see the same globals.
 */
import * as colorutil from './colorutil.js';
import * as util from './util.js';
import * as vanitykeyfield from './vanitykeyfield.js';
import * as constants from './constants.js';
import * as rafworkqueue from './rafworkqueue.js';
import * as latlng from './structs/latlng.js';
import * as ingamexy from './structs/ingamexy.js';
import * as coordinatesservice from './coordinates/coordinatesservice.js';
import * as signaldispatchmonitor from './signaldispatchmonitor.js';
import * as signalable from './signalable.js';
import * as mapplugin from './mapplugins/mapplugin.js';
import * as patherplugin from './mapplugins/patherplugin.js';
import * as heatplugin from './mapplugins/heatplugin.js';
import * as facadefloornavigationplugin from './mapplugins/facadefloornavigationplugin.js';
import * as mapobjectgroup from './mapobjectgroups/mapobjectgroup.js';
import * as polygonmapobjectgroup from './mapobjectgroups/polygonmapobjectgroup.js';
import * as polylinemapobjectgroup from './mapobjectgroups/polylinemapobjectgroup.js';
import * as brushlinemapobjectgroup from './mapobjectgroups/brushlinemapobjectgroup.js';
import * as arrowmapobjectgroup from './mapobjectgroups/arrowmapobjectgroup.js';
import * as dungeonfloorswitchmarkermapobjectgroup from './mapobjectgroups/dungeonfloorswitchmarkermapobjectgroup.js';
import * as dungeonstartmapobjectgroup from './mapobjectgroups/dungeonstartmapobjectgroup.js';
import * as dungeontransportmapobjectgroup from './mapobjectgroups/dungeontransportmapobjectgroup.js';
import * as enemymapobjectgroup from './mapobjectgroups/enemymapobjectgroup.js';
import * as enemypackmapobjectgroup from './mapobjectgroups/enemypackmapobjectgroup.js';
import * as enemypatrolmapobjectgroup from './mapobjectgroups/enemypatrolmapobjectgroup.js';
import * as killzonemapobjectgroup from './mapobjectgroups/killzonemapobjectgroup.js';
import * as killzonepathmapobjectgroup from './mapobjectgroups/killzonepathmapobjectgroup.js';
import * as pathmapobjectgroup from './mapobjectgroups/pathmapobjectgroup.js';
import * as mapiconmapobjectgroup from './mapobjectgroups/mapiconmapobjectgroup.js';
import * as usermousepositionmapobjectgroup from './mapobjectgroups/usermousepositionmapobjectgroup.js';
import * as playerpositionmapobjectgroup from './mapobjectgroups/playerpositionmapobjectgroup.js';
import * as mountableareamapobjectgroup from './mapobjectgroups/mountableareamapobjectgroup.js';
import * as enemyforcescheckpointmapobjectgroup from './mapobjectgroups/enemyforcescheckpointmapobjectgroup.js';
import * as floorunionmapobjectgroup from './mapobjectgroups/floorunionmapobjectgroup.js';
import * as floorunionareamapobjectgroup from './mapobjectgroups/floorunionareamapobjectgroup.js';
import * as walkgraphmapobjectgroup from './mapobjectgroups/walkgraphmapobjectgroup.js';
import * as mapobjectgroupmanager from './mapobjectgroups/mapobjectgroupmanager.js';
import * as enemymarkerculler from './enemyvisuals/enemymarkerculler.js';
import * as enemyvisualmanager from './enemyvisuals/enemyvisualmanager.js';
import * as enemyforcesmanager from './enemyforces/enemyforcesmanager.js';
import * as livesessionenemyforcesmanager from './enemyforces/livesessionenemyforcesmanager.js';
import * as mapcontext from './mapcontext/mapcontext.js';
import * as mapcontextdungeonroute from './mapcontext/mapcontextdungeonroute.js';
import * as livesessionstate from './mapcontext/livesessionstate.js';
import * as mapcontextlivesession from './mapcontext/mapcontextlivesession.js';
import * as livesessionstatemanager from './mapcontext/livesessionstatemanager.js';
import * as mapcontextmappingversion from './mapcontext/mapcontextmappingversion.js';
import * as mapcontextmappingversionedit from './mapcontext/mapcontextmappingversionedit.js';
import * as mapcontextdungeonexplore from './mapcontext/mapcontextdungeonexplore.js';
import * as mapcontextdungeonroutesearch from './mapcontext/mapcontextdungeonroutesearch.js';
import * as mapcontextdungeonroutecompare from './mapcontext/mapcontextdungeonroutecompare.js';
import * as statemanager from './statemanager.js';
import * as dungeonmap from './dungeonmap.js';
import * as echoEchouser from './echo/echouser.js';
import * as echoEchohandler from './echo/echohandler.js';
import * as echoMessageMessage from './echo/message/message.js';
import * as echoMessageModelmessage from './echo/message/modelmessage.js';
import * as echoMessageLivesessionInvite from './echo/message/listen/livesession/invite.js';
import * as echoMessageLivesessionRoutereplaced from './echo/message/listen/livesession/routereplaced.js';
import * as echoMessageLivesessionState from './echo/message/listen/livesession/state.js';
import * as echoMessageLivesessionStop from './echo/message/listen/livesession/stop.js';
import * as echoMessageBrushlineChanged from './echo/message/listen/models/brushline/changed.js';
import * as echoMessageBrushlineDeleted from './echo/message/listen/models/brushline/deleted.js';
import * as echoMessageArrowChanged from './echo/message/listen/models/arrow/changed.js';
import * as echoMessageArrowDeleted from './echo/message/listen/models/arrow/deleted.js';
import * as echoMessageKillzoneChanged from './echo/message/listen/models/killzone/changed.js';
import * as echoMessageKillzoneDeleted from './echo/message/listen/models/killzone/deleted.js';
import * as echoMessageMapiconChanged from './echo/message/listen/models/mapicon/changed.js';
import * as echoMessageMapiconDeleted from './echo/message/listen/models/mapicon/deleted.js';
import * as echoMessageNpcChanged from './echo/message/listen/models/npc/changed.js';
import * as echoMessageNpcDeleted from './echo/message/listen/models/npc/deleted.js';
import * as echoMessagePathChanged from './echo/message/listen/models/path/changed.js';
import * as echoMessagePathDeleted from './echo/message/listen/models/path/deleted.js';
import * as echoMessageUsercolorchanged from './echo/message/listen/usercolorchanged.js';
import * as echoMessageWhisperViewport from './echo/message/whisper/viewport.js';
import * as echoMessageWhisperMouseposition from './echo/message/whisper/mouseposition.js';
import * as echoMessageMessagefactory from './echo/message/messagefactory.js';
import * as echoMessagehandlerMessagehandler from './echo/messagehandler/messagehandler.js';
import * as echoMessagehandlerLivesessionInvite from './echo/messagehandler/listen/livesession/invite.js';
import * as echoMessagehandlerLivesessionRoutereplaced from './echo/messagehandler/listen/livesession/routereplaced.js';
import * as echoMessagehandlerLivesessionState from './echo/messagehandler/listen/livesession/state.js';
import * as echoMessagehandlerLivesessionStop from './echo/messagehandler/listen/livesession/stop.js';
import * as echoMessagehandlerBasemodelhandler from './echo/messagehandler/listen/models/basemodelhandler.js';
import * as echoMessagehandlerModelchangedhandler from './echo/messagehandler/listen/models/modelchangedhandler.js';
import * as echoMessagehandlerModeldeletedhandler from './echo/messagehandler/listen/models/modeldeletedhandler.js';
import * as echoMessagehandlerBrushlineChanged from './echo/messagehandler/listen/models/brushline/changed.js';
import * as echoMessagehandlerBrushlineDeleted from './echo/messagehandler/listen/models/brushline/deleted.js';
import * as echoMessagehandlerArrowChanged from './echo/messagehandler/listen/models/arrow/changed.js';
import * as echoMessagehandlerArrowDeleted from './echo/messagehandler/listen/models/arrow/deleted.js';
import * as echoMessagehandlerKillzoneChanged from './echo/messagehandler/listen/models/killzone/changed.js';
import * as echoMessagehandlerKillzoneDeleted from './echo/messagehandler/listen/models/killzone/deleted.js';
import * as echoMessagehandlerMapiconChanged from './echo/messagehandler/listen/models/mapicon/changed.js';
import * as echoMessagehandlerMapiconDeleted from './echo/messagehandler/listen/models/mapicon/deleted.js';
import * as echoMessagehandlerNpcChanged from './echo/messagehandler/listen/models/npc/changed.js';
import * as echoMessagehandlerNpcDeleted from './echo/messagehandler/listen/models/npc/deleted.js';
import * as echoMessagehandlerPathChanged from './echo/messagehandler/listen/models/path/changed.js';
import * as echoMessagehandlerPathDeleted from './echo/messagehandler/listen/models/path/deleted.js';
import * as echoMessagehandlerUsercolorchanged from './echo/messagehandler/listen/usercolorchanged.js';
import * as echoMessagehandlerWhisperWhispermessagehandler from './echo/messagehandler/whisper/whispermessagehandler.js';
import * as echoMessagehandlerWhisperViewport from './echo/messagehandler/whisper/viewport.js';
import * as echoMessagehandlerWhisperMouseposition from './echo/messagehandler/whisper/mouseposition.js';
import * as maptilelayer from './maptilelayer.js';
import * as hotkeys from './hotkeys.js';
import * as modelsStaticMapicontype from './models/static/mapicontype.js';
import * as modelsStaticSpell from './models/static/spell.js';
import * as modelsAttribute from './models/attribute.js';
import * as modelsMapobject from './models/mapobject.js';
import * as modelsVersionablemapobject from './models/versionablemapobject.js';
import * as polylinevisualsPolylinevisual from './polylinevisuals/polylinevisual.js';
import * as polylinevisualsHullpolylinevisual from './polylinevisuals/hullpolylinevisual.js';
import * as polylinevisualsEnemypackvisual from './polylinevisuals/enemypackvisual.js';
import * as polylinevisualsEnemypatrolvisual from './polylinevisuals/enemypatrolvisual.js';
import * as modelsPolyline from './models/polyline.js';
import * as modelsHullpolyline from './models/hullpolyline.js';
import * as modelsEnemy from './models/enemy.js';
import * as modelsLivesessionenemy from './models/livesessionenemy.js';
import * as modelsSearchenemy from './models/searchenemy.js';
import * as modelsEnemypatrol from './models/enemypatrol.js';
import * as modelsEnemypack from './models/enemypack.js';
import * as modelsPath from './models/path.js';
import * as killzonevisualsKillzonegeometry from './killzonevisuals/killzonegeometry.js';
import * as killzonevisualsKillzonevisual from './killzonevisuals/killzonevisual.js';
import * as killzonevisualsLivesessionkillzonevisual from './killzonevisuals/livesessionkillzonevisual.js';
import * as modelsKillzone from './models/killzone.js';
import * as modelsLivesessionkillzone from './models/livesessionkillzone.js';
import * as routeoverlayRouteoverlayring from './routeoverlay/routeoverlayring.js';
import * as routeoverlayRouteoverlaypolyline from './routeoverlay/routeoverlaypolyline.js';
import * as routeoverlayRouteoverlaypull from './routeoverlay/routeoverlaypull.js';
import * as routeoverlayRouteoverlay from './routeoverlay/routeoverlay.js';
import * as routeoverlayRouteoverlaymanager from './routeoverlay/routeoverlaymanager.js';
import * as modelsKillzonepath from './models/killzonepath.js';
import * as iconvisualsIconvisual from './iconvisuals/iconvisual.js';
import * as iconvisualsMapiconawakenedobeliskvisual from './iconvisuals/mapiconawakenedobeliskvisual.js';
import * as iconvisualsDungeonfloorswitchmarkervisual from './iconvisuals/dungeonfloorswitchmarkervisual.js';
import * as iconvisualsDungeontransportvisual from './iconvisuals/dungeontransportvisual.js';
import * as iconvisualsDungeonstartvisual from './iconvisuals/dungeonstartvisual.js';
import * as iconvisualsUsermousepositionvisual from './iconvisuals/usermousepositionvisual.js';
import * as iconvisualsPlayerpositionvisual from './iconvisuals/playerpositionvisual.js';
import * as modelsIcon from './models/icon.js';
import * as modelsMapicon from './models/mapicon.js';
import * as modelsMapiconawakenedobelisk from './models/mapiconawakenedobelisk.js';
import * as modelsDungeonfloorswitchmarker from './models/dungeonfloorswitchmarker.js';
import * as modelsDungeonstart from './models/dungeonstart.js';
import * as modelsDungeontransport from './models/dungeontransport.js';
import * as modelsBrushline from './models/brushline.js';
import * as modelsArrow from './models/arrow.js';
import * as modelsUsermouseposition from './models/usermouseposition.js';
import * as modelsPlayerposition from './models/playerposition.js';
import * as modelsMountablearea from './models/mountablearea.js';
import * as enemyvisualsEnemyforcescheckpointvisual from './enemyvisuals/enemyforcescheckpointvisual.js';
import * as modelsEnemyforcescheckpoint from './models/enemyforcescheckpoint.js';
import * as inputUsermousepositionplayer from './input/usermousepositionplayer.js';
import * as inputPlayerpositionplayer from './input/playerpositionplayer.js';
import * as mapstateMapstate from './mapstate/mapstate.js';
import * as mapstateEditmapstate from './mapstate/editmapstate.js';
import * as mapstateDeletemapstate from './mapstate/deletemapstate.js';
import * as mapstatePathermapstate from './mapstate/pathermapstate.js';
import * as mapstateMapobjectmapstate from './mapstate/mapobjectmapstate.js';
import * as mapstateAddkillzonemapstate from './mapstate/addkillzonemapstate.js';
import * as mapstateAddawakenedobeliskgatewaymapstate from './mapstate/addawakenedobeliskgatewaymapstate.js';
import * as mapstateRaidmarkerselectmapstate from './mapstate/raidmarkerselectmapstate.js';
import * as mapstateEnemyselectionEnemyselection from './mapstate/enemyselection/enemyselection.js';
import * as mapstateEnemyselectionDungeonroutesearchenemyselection from './mapstate/enemyselection/dungeonroutesearchenemyselection.js';
import * as mapstateEnemyselectionEditkillzoneenemyselection from './mapstate/enemyselection/editkillzoneenemyselection.js';
import * as mapstateEnemyselectionEnemyforcescheckpointenemyselection from './mapstate/enemyselection/enemyforcescheckpointenemyselection.js';
import * as mapstateEnemyselectionEnemypatrolenemyselection from './mapstate/enemyselection/enemypatrolenemyselection.js';
import * as mapstateEnemyselectionEnemymultieditenemyselection from './mapstate/enemyselection/enemymultieditenemyselection.js';
import * as mapstateEnemyselectionMdtenemyselection from './mapstate/enemyselection/mdtenemyselection.js';
import * as mapstateEnemyselectionSelectkillzoneenemyselectionoverpull from './mapstate/enemyselection/selectkillzoneenemyselectionoverpull.js';
import * as mapstateEnemyselectionViewkillzoneenemyselection from './mapstate/enemyselection/viewkillzoneenemyselection.js';
import * as enemyvisualsCanvasEnemycanvasstyleprobe from './enemyvisuals/canvas/enemycanvasstyleprobe.js';
import * as enemyvisualsCanvasEnemycanvasspritecache from './enemyvisuals/canvas/enemycanvasspritecache.js';
import * as enemyvisualsCanvasEnemypath from './enemyvisuals/canvas/enemypath.js';
import * as enemyvisualsEnemyvisual from './enemyvisuals/enemyvisual.js';
import * as enemyvisualsEnemyvisualicon from './enemyvisuals/enemyvisualicon.js';
import * as enemyvisualsEnemyvisualmain from './enemyvisuals/enemyvisualmain.js';
import * as enemyvisualsEnemyvisualmainenemyclass from './enemyvisuals/enemyvisualmainenemyclass.js';
import * as enemyvisualsEnemyvisualmainenemyforces from './enemyvisuals/enemyvisualmainenemyforces.js';
import * as enemyvisualsEnemyvisualmainenemygroup from './enemyvisuals/enemyvisualmainenemygroup.js';
import * as enemyvisualsEnemyvisualmainenemyportrait from './enemyvisuals/enemyvisualmainenemyportrait.js';
import * as enemyvisualsEnemyvisualmainenemyskippable from './enemyvisuals/enemyvisualmainenemyskippable.js';
import * as enemyvisualsEnemyvisualmainmdt from './enemyvisuals/enemyvisualmainmdt.js';
import * as enemyvisualsEnemyvisualmainnpctype from './enemyvisuals/enemyvisualmainnpctype.js';
import * as enemyvisualsModifiersModifier from './enemyvisuals/modifiers/modifier.js';
import * as enemyvisualsModifiersModifierraidmarker from './enemyvisuals/modifiers/modifierraidmarker.js';
import * as enemyvisualsModifiersModifierteeming from './enemyvisuals/modifiers/modifierteeming.js';
import * as enemyvisualsModifiersModifiertruesight from './enemyvisuals/modifiers/modifiertruesight.js';
import * as mapcontrolsMapcontrol from './mapcontrols/mapcontrol.js';
import * as mapcontrolsAddisplaycontrols from './mapcontrols/addisplaycontrols.js';
import * as mapcontrolsDrawcontrols from './mapcontrols/drawcontrols.js';
import * as mapcontrolsDungeonspeedrunrequirednpcscontrols from './mapcontrols/dungeonspeedrunrequirednpcscontrols.js';
import * as mapcontrolsEchocontrols from './mapcontrols/echocontrols.js';
import * as mapcontrolsEnemyforcescontrols from './mapcontrols/enemyforcescontrols.js';
import * as mapcontrolsEnemyvisualcontrols from './mapcontrols/enemyvisualcontrols.js';
import * as mapcontrolsFactiondisplaycontrols from './mapcontrols/factiondisplaycontrols.js';
import * as adminEnemyattaching from './admin/enemyattaching.js';
import * as adminAdminenemyconnections from './admin/adminenemyconnections.js';
import * as adminAdmindungeonmap from './admin/admindungeonmap.js';
import * as adminAdminenemy from './admin/adminenemy.js';
import * as adminAdminenemymultiedit from './admin/adminenemymultiedit.js';
import * as adminAdminenemypack from './admin/adminenemypack.js';
import * as adminAdminenemypatrol from './admin/adminenemypatrol.js';
import * as adminAdminfloorunion from './admin/adminfloorunion.js';
import * as adminAdminfloorunionarea from './admin/adminfloorunionarea.js';
import * as adminAdmindrawcontrols from './admin/admindrawcontrols.js';
import * as adminAdminpanelcontrols from './admin/adminpanelcontrols.js';
import * as adminAdmindungeonfloorswitchmarker from './admin/admindungeonfloorswitchmarker.js';
import * as adminAdmindungeonstart from './admin/admindungeonstart.js';
import * as adminAdmindungeontransport from './admin/admindungeontransport.js';
import * as adminAdminmapicon from './admin/adminmapicon.js';
import * as adminAdminmountablearea from './admin/adminmountablearea.js';
import * as adminAdminenemyforcescheckpoint from './admin/adminenemyforcescheckpoint.js';

Object.assign(
    globalThis,
    colorutil,
    util,
    vanitykeyfield,
    constants,
    rafworkqueue,
    latlng,
    ingamexy,
    coordinatesservice,
    signaldispatchmonitor,
    signalable,
    mapplugin,
    patherplugin,
    heatplugin,
    facadefloornavigationplugin,
    mapobjectgroup,
    polygonmapobjectgroup,
    polylinemapobjectgroup,
    brushlinemapobjectgroup,
    arrowmapobjectgroup,
    dungeonfloorswitchmarkermapobjectgroup,
    dungeonstartmapobjectgroup,
    dungeontransportmapobjectgroup,
    enemymapobjectgroup,
    enemypackmapobjectgroup,
    enemypatrolmapobjectgroup,
    killzonemapobjectgroup,
    killzonepathmapobjectgroup,
    pathmapobjectgroup,
    mapiconmapobjectgroup,
    usermousepositionmapobjectgroup,
    playerpositionmapobjectgroup,
    mountableareamapobjectgroup,
    enemyforcescheckpointmapobjectgroup,
    floorunionmapobjectgroup,
    floorunionareamapobjectgroup,
    walkgraphmapobjectgroup,
    mapobjectgroupmanager,
    enemymarkerculler,
    enemyvisualmanager,
    enemyforcesmanager,
    livesessionenemyforcesmanager,
    mapcontext,
    mapcontextdungeonroute,
    livesessionstate,
    mapcontextlivesession,
    livesessionstatemanager,
    mapcontextmappingversion,
    mapcontextmappingversionedit,
    mapcontextdungeonexplore,
    mapcontextdungeonroutesearch,
    mapcontextdungeonroutecompare,
    statemanager,
    dungeonmap,
    echoEchouser,
    echoEchohandler,
    echoMessageMessage,
    echoMessageModelmessage,
    echoMessageLivesessionInvite,
    echoMessageLivesessionRoutereplaced,
    echoMessageLivesessionState,
    echoMessageLivesessionStop,
    echoMessageBrushlineChanged,
    echoMessageBrushlineDeleted,
    echoMessageArrowChanged,
    echoMessageArrowDeleted,
    echoMessageKillzoneChanged,
    echoMessageKillzoneDeleted,
    echoMessageMapiconChanged,
    echoMessageMapiconDeleted,
    echoMessageNpcChanged,
    echoMessageNpcDeleted,
    echoMessagePathChanged,
    echoMessagePathDeleted,
    echoMessageUsercolorchanged,
    echoMessageWhisperViewport,
    echoMessageWhisperMouseposition,
    echoMessageMessagefactory,
    echoMessagehandlerMessagehandler,
    echoMessagehandlerLivesessionInvite,
    echoMessagehandlerLivesessionRoutereplaced,
    echoMessagehandlerLivesessionState,
    echoMessagehandlerLivesessionStop,
    echoMessagehandlerBasemodelhandler,
    echoMessagehandlerModelchangedhandler,
    echoMessagehandlerModeldeletedhandler,
    echoMessagehandlerBrushlineChanged,
    echoMessagehandlerBrushlineDeleted,
    echoMessagehandlerArrowChanged,
    echoMessagehandlerArrowDeleted,
    echoMessagehandlerKillzoneChanged,
    echoMessagehandlerKillzoneDeleted,
    echoMessagehandlerMapiconChanged,
    echoMessagehandlerMapiconDeleted,
    echoMessagehandlerNpcChanged,
    echoMessagehandlerNpcDeleted,
    echoMessagehandlerPathChanged,
    echoMessagehandlerPathDeleted,
    echoMessagehandlerUsercolorchanged,
    echoMessagehandlerWhisperWhispermessagehandler,
    echoMessagehandlerWhisperViewport,
    echoMessagehandlerWhisperMouseposition,
    maptilelayer,
    hotkeys,
    modelsStaticMapicontype,
    modelsStaticSpell,
    modelsAttribute,
    modelsMapobject,
    modelsVersionablemapobject,
    polylinevisualsPolylinevisual,
    polylinevisualsHullpolylinevisual,
    polylinevisualsEnemypackvisual,
    polylinevisualsEnemypatrolvisual,
    modelsPolyline,
    modelsHullpolyline,
    modelsEnemy,
    modelsLivesessionenemy,
    modelsSearchenemy,
    modelsEnemypatrol,
    modelsEnemypack,
    modelsPath,
    killzonevisualsKillzonegeometry,
    killzonevisualsKillzonevisual,
    killzonevisualsLivesessionkillzonevisual,
    modelsKillzone,
    modelsLivesessionkillzone,
    routeoverlayRouteoverlayring,
    routeoverlayRouteoverlaypolyline,
    routeoverlayRouteoverlaypull,
    routeoverlayRouteoverlay,
    routeoverlayRouteoverlaymanager,
    modelsKillzonepath,
    iconvisualsIconvisual,
    iconvisualsMapiconawakenedobeliskvisual,
    iconvisualsDungeonfloorswitchmarkervisual,
    iconvisualsDungeontransportvisual,
    iconvisualsDungeonstartvisual,
    iconvisualsUsermousepositionvisual,
    iconvisualsPlayerpositionvisual,
    modelsIcon,
    modelsMapicon,
    modelsMapiconawakenedobelisk,
    modelsDungeonfloorswitchmarker,
    modelsDungeonstart,
    modelsDungeontransport,
    modelsBrushline,
    modelsArrow,
    modelsUsermouseposition,
    modelsPlayerposition,
    modelsMountablearea,
    enemyvisualsEnemyforcescheckpointvisual,
    modelsEnemyforcescheckpoint,
    inputUsermousepositionplayer,
    inputPlayerpositionplayer,
    mapstateMapstate,
    mapstateEditmapstate,
    mapstateDeletemapstate,
    mapstatePathermapstate,
    mapstateMapobjectmapstate,
    mapstateAddkillzonemapstate,
    mapstateAddawakenedobeliskgatewaymapstate,
    mapstateRaidmarkerselectmapstate,
    mapstateEnemyselectionEnemyselection,
    mapstateEnemyselectionDungeonroutesearchenemyselection,
    mapstateEnemyselectionEditkillzoneenemyselection,
    mapstateEnemyselectionEnemyforcescheckpointenemyselection,
    mapstateEnemyselectionEnemypatrolenemyselection,
    mapstateEnemyselectionEnemymultieditenemyselection,
    mapstateEnemyselectionMdtenemyselection,
    mapstateEnemyselectionSelectkillzoneenemyselectionoverpull,
    mapstateEnemyselectionViewkillzoneenemyselection,
    enemyvisualsCanvasEnemycanvasstyleprobe,
    enemyvisualsCanvasEnemycanvasspritecache,
    enemyvisualsCanvasEnemypath,
    enemyvisualsEnemyvisual,
    enemyvisualsEnemyvisualicon,
    enemyvisualsEnemyvisualmain,
    enemyvisualsEnemyvisualmainenemyclass,
    enemyvisualsEnemyvisualmainenemyforces,
    enemyvisualsEnemyvisualmainenemygroup,
    enemyvisualsEnemyvisualmainenemyportrait,
    enemyvisualsEnemyvisualmainenemyskippable,
    enemyvisualsEnemyvisualmainmdt,
    enemyvisualsEnemyvisualmainnpctype,
    enemyvisualsModifiersModifier,
    enemyvisualsModifiersModifierraidmarker,
    enemyvisualsModifiersModifierteeming,
    enemyvisualsModifiersModifiertruesight,
    mapcontrolsMapcontrol,
    mapcontrolsAddisplaycontrols,
    mapcontrolsDrawcontrols,
    mapcontrolsDungeonspeedrunrequirednpcscontrols,
    mapcontrolsEchocontrols,
    mapcontrolsEnemyforcescontrols,
    mapcontrolsEnemyvisualcontrols,
    mapcontrolsFactiondisplaycontrols,
    adminEnemyattaching,
    adminAdminenemyconnections,
    adminAdmindungeonmap,
    adminAdminenemy,
    adminAdminenemymultiedit,
    adminAdminenemypack,
    adminAdminenemypatrol,
    adminAdminfloorunion,
    adminAdminfloorunionarea,
    adminAdmindrawcontrols,
    adminAdminpanelcontrols,
    adminAdmindungeonfloorswitchmarker,
    adminAdmindungeonstart,
    adminAdmindungeontransport,
    adminAdminmapicon,
    adminAdminmountablearea,
    adminAdminenemyforcescheckpoint,
);
