/**
 * The names resources/assets/js/custom/legacyglobals.ts puts on window, for the custom/ modules that
 * reach other modules by bare name. scripts/build/modules.test.mjs checks
 * that this file and legacyglobals.ts list the same modules and names.
 */
import type * as colorutil from '../custom/colorutil.ts';
import type * as util from '../custom/util.ts';
import type * as vanitykeyfield from '../custom/vanitykeyfield.ts';
import type * as constants from '../custom/constants.ts';
import type * as rafworkqueue from '../custom/rafworkqueue.ts';
import type * as latlng from '../custom/structs/latlng.ts';
import type * as ingamexy from '../custom/structs/ingamexy.ts';
import type * as coordinatesservice from '../custom/coordinates/coordinatesservice.ts';
import type * as signaldispatchmonitor from '../custom/signaldispatchmonitor.ts';
import type * as signalable from '../custom/signalable.ts';
import type * as mapplugin from '../custom/mapplugins/mapplugin.ts';
import type * as patherplugin from '../custom/mapplugins/patherplugin.ts';
import type * as heatplugin from '../custom/mapplugins/heatplugin.ts';
import type * as facadefloornavigationplugin from '../custom/mapplugins/facadefloornavigationplugin.ts';
import type * as mapobjectgroup from '../custom/mapobjectgroups/mapobjectgroup.ts';
import type * as polygonmapobjectgroup from '../custom/mapobjectgroups/polygonmapobjectgroup.ts';
import type * as polylinemapobjectgroup from '../custom/mapobjectgroups/polylinemapobjectgroup.ts';
import type * as brushlinemapobjectgroup from '../custom/mapobjectgroups/brushlinemapobjectgroup.ts';
import type * as arrowmapobjectgroup from '../custom/mapobjectgroups/arrowmapobjectgroup.ts';
import type * as polygonroutemapobjectgroup from '../custom/mapobjectgroups/polygonroutemapobjectgroup.ts';
import type * as maptextmapobjectgroup from '../custom/mapobjectgroups/maptextmapobjectgroup.ts';
import type * as dungeonfloorswitchmarkermapobjectgroup from '../custom/mapobjectgroups/dungeonfloorswitchmarkermapobjectgroup.ts';
import type * as dungeonstartmapobjectgroup from '../custom/mapobjectgroups/dungeonstartmapobjectgroup.ts';
import type * as dungeontransportmapobjectgroup from '../custom/mapobjectgroups/dungeontransportmapobjectgroup.ts';
import type * as enemymapobjectgroup from '../custom/mapobjectgroups/enemymapobjectgroup.ts';
import type * as enemypackmapobjectgroup from '../custom/mapobjectgroups/enemypackmapobjectgroup.ts';
import type * as enemypatrolmapobjectgroup from '../custom/mapobjectgroups/enemypatrolmapobjectgroup.ts';
import type * as killzonemapobjectgroup from '../custom/mapobjectgroups/killzonemapobjectgroup.ts';
import type * as killzonepathmapobjectgroup from '../custom/mapobjectgroups/killzonepathmapobjectgroup.ts';
import type * as pathmapobjectgroup from '../custom/mapobjectgroups/pathmapobjectgroup.ts';
import type * as mapiconmapobjectgroup from '../custom/mapobjectgroups/mapiconmapobjectgroup.ts';
import type * as usermousepositionmapobjectgroup from '../custom/mapobjectgroups/usermousepositionmapobjectgroup.ts';
import type * as playerpositionmapobjectgroup from '../custom/mapobjectgroups/playerpositionmapobjectgroup.ts';
import type * as mountableareamapobjectgroup from '../custom/mapobjectgroups/mountableareamapobjectgroup.ts';
import type * as enemyforcescheckpointmapobjectgroup from '../custom/mapobjectgroups/enemyforcescheckpointmapobjectgroup.ts';
import type * as floorunionmapobjectgroup from '../custom/mapobjectgroups/floorunionmapobjectgroup.ts';
import type * as floorunionareamapobjectgroup from '../custom/mapobjectgroups/floorunionareamapobjectgroup.ts';
import type * as walkgraphmapobjectgroup from '../custom/mapobjectgroups/walkgraphmapobjectgroup.ts';
import type * as mapobjectgroupmanager from '../custom/mapobjectgroups/mapobjectgroupmanager.ts';
import type * as enemymarkerculler from '../custom/enemyvisuals/enemymarkerculler.ts';
import type * as enemyvisualmanager from '../custom/enemyvisuals/enemyvisualmanager.ts';
import type * as enemyforcesmanager from '../custom/enemyforces/enemyforcesmanager.ts';
import type * as livesessionenemyforcesmanager from '../custom/enemyforces/livesessionenemyforcesmanager.ts';
import type * as mapcontext from '../custom/mapcontext/mapcontext.ts';
import type * as mapcontextdungeonroute from '../custom/mapcontext/mapcontextdungeonroute.ts';
import type * as livesessionstate from '../custom/mapcontext/livesessionstate.ts';
import type * as mapcontextlivesession from '../custom/mapcontext/mapcontextlivesession.ts';
import type * as livesessionstatemanager from '../custom/mapcontext/livesessionstatemanager.ts';
import type * as mapcontextmappingversion from '../custom/mapcontext/mapcontextmappingversion.ts';
import type * as mapcontextmappingversionedit from '../custom/mapcontext/mapcontextmappingversionedit.ts';
import type * as mapcontextdungeonexplore from '../custom/mapcontext/mapcontextdungeonexplore.ts';
import type * as mapcontextdungeonroutesearch from '../custom/mapcontext/mapcontextdungeonroutesearch.ts';
import type * as mapcontextdungeonroutecompare from '../custom/mapcontext/mapcontextdungeonroutecompare.ts';
import type * as statemanager from '../custom/statemanager.ts';
import type * as dungeonmap from '../custom/dungeonmap.ts';
import type * as echoEchouser from '../custom/echo/echouser.ts';
import type * as echoEchohandler from '../custom/echo/echohandler.ts';
import type * as echoMessageMessage from '../custom/echo/message/message.ts';
import type * as echoMessageModelmessage from '../custom/echo/message/modelmessage.ts';
import type * as echoMessageLivesessionInvite from '../custom/echo/message/listen/livesession/invite.ts';
import type * as echoMessageLivesessionRoutereplaced from '../custom/echo/message/listen/livesession/routereplaced.ts';
import type * as echoMessageLivesessionState from '../custom/echo/message/listen/livesession/state.ts';
import type * as echoMessageLivesessionStop from '../custom/echo/message/listen/livesession/stop.ts';
import type * as echoMessageBrushlineChanged from '../custom/echo/message/listen/models/brushline/changed.ts';
import type * as echoMessageBrushlineDeleted from '../custom/echo/message/listen/models/brushline/deleted.ts';
import type * as echoMessageArrowChanged from '../custom/echo/message/listen/models/arrow/changed.ts';
import type * as echoMessageArrowDeleted from '../custom/echo/message/listen/models/arrow/deleted.ts';
import type * as echoMessagePolygonChanged from '../custom/echo/message/listen/models/polygon/changed.ts';
import type * as echoMessagePolygonDeleted from '../custom/echo/message/listen/models/polygon/deleted.ts';
import type * as echoMessageMaptextChanged from '../custom/echo/message/listen/models/maptext/changed.ts';
import type * as echoMessageMaptextDeleted from '../custom/echo/message/listen/models/maptext/deleted.ts';
import type * as echoMessageKillzoneChanged from '../custom/echo/message/listen/models/killzone/changed.ts';
import type * as echoMessageKillzoneDeleted from '../custom/echo/message/listen/models/killzone/deleted.ts';
import type * as echoMessageMapiconChanged from '../custom/echo/message/listen/models/mapicon/changed.ts';
import type * as echoMessageMapiconDeleted from '../custom/echo/message/listen/models/mapicon/deleted.ts';
import type * as echoMessageNpcChanged from '../custom/echo/message/listen/models/npc/changed.ts';
import type * as echoMessagePathChanged from '../custom/echo/message/listen/models/path/changed.ts';
import type * as echoMessagePathDeleted from '../custom/echo/message/listen/models/path/deleted.ts';
import type * as echoMessageUsercolorchanged from '../custom/echo/message/listen/usercolorchanged.ts';
import type * as echoMessageWhisperViewport from '../custom/echo/message/whisper/viewport.ts';
import type * as echoMessageWhisperMouseposition from '../custom/echo/message/whisper/mouseposition.ts';
import type * as echoMessageMessagefactory from '../custom/echo/message/messagefactory.ts';
import type * as echoMessagehandlerMessagehandler from '../custom/echo/messagehandler/messagehandler.ts';
import type * as echoMessagehandlerLivesessionInvite from '../custom/echo/messagehandler/listen/livesession/invite.ts';
import type * as echoMessagehandlerLivesessionRoutereplaced from '../custom/echo/messagehandler/listen/livesession/routereplaced.ts';
import type * as echoMessagehandlerLivesessionState from '../custom/echo/messagehandler/listen/livesession/state.ts';
import type * as echoMessagehandlerLivesessionStop from '../custom/echo/messagehandler/listen/livesession/stop.ts';
import type * as echoMessagehandlerBasemodelhandler from '../custom/echo/messagehandler/listen/models/basemodelhandler.ts';
import type * as echoMessagehandlerModelchangedhandler from '../custom/echo/messagehandler/listen/models/modelchangedhandler.ts';
import type * as echoMessagehandlerModeldeletedhandler from '../custom/echo/messagehandler/listen/models/modeldeletedhandler.ts';
import type * as echoMessagehandlerPolylinechangedhandler from '../custom/echo/messagehandler/listen/models/polylinechangedhandler.ts';
import type * as echoMessagehandlerPolylinedeletedhandler from '../custom/echo/messagehandler/listen/models/polylinedeletedhandler.ts';
import type * as echoMessagehandlerBrushlineChanged from '../custom/echo/messagehandler/listen/models/brushline/changed.ts';
import type * as echoMessagehandlerBrushlineDeleted from '../custom/echo/messagehandler/listen/models/brushline/deleted.ts';
import type * as echoMessagehandlerArrowChanged from '../custom/echo/messagehandler/listen/models/arrow/changed.ts';
import type * as echoMessagehandlerArrowDeleted from '../custom/echo/messagehandler/listen/models/arrow/deleted.ts';
import type * as echoMessagehandlerPolygonChanged from '../custom/echo/messagehandler/listen/models/polygon/changed.ts';
import type * as echoMessagehandlerPolygonDeleted from '../custom/echo/messagehandler/listen/models/polygon/deleted.ts';
import type * as echoMessagehandlerMaptextChanged from '../custom/echo/messagehandler/listen/models/maptext/changed.ts';
import type * as echoMessagehandlerMaptextDeleted from '../custom/echo/messagehandler/listen/models/maptext/deleted.ts';
import type * as echoMessagehandlerKillzoneChanged from '../custom/echo/messagehandler/listen/models/killzone/changed.ts';
import type * as echoMessagehandlerKillzoneDeleted from '../custom/echo/messagehandler/listen/models/killzone/deleted.ts';
import type * as echoMessagehandlerMapiconChanged from '../custom/echo/messagehandler/listen/models/mapicon/changed.ts';
import type * as echoMessagehandlerMapiconDeleted from '../custom/echo/messagehandler/listen/models/mapicon/deleted.ts';
import type * as echoMessagehandlerNpcChanged from '../custom/echo/messagehandler/listen/models/npc/changed.ts';
import type * as echoMessagehandlerPathChanged from '../custom/echo/messagehandler/listen/models/path/changed.ts';
import type * as echoMessagehandlerPathDeleted from '../custom/echo/messagehandler/listen/models/path/deleted.ts';
import type * as echoMessagehandlerUsercolorchanged from '../custom/echo/messagehandler/listen/usercolorchanged.ts';
import type * as echoMessagehandlerWhisperWhispermessagehandler from '../custom/echo/messagehandler/whisper/whispermessagehandler.ts';
import type * as echoMessagehandlerWhisperViewport from '../custom/echo/messagehandler/whisper/viewport.ts';
import type * as echoMessagehandlerWhisperMouseposition from '../custom/echo/messagehandler/whisper/mouseposition.ts';
import type * as maptilelayer from '../custom/maptilelayer.ts';
import type * as hotkeys from '../custom/hotkeys.ts';
import type * as modelsStaticMapicontype from '../custom/models/static/mapicontype.ts';
import type * as modelsStaticSpell from '../custom/models/static/spell.ts';
import type * as modelsAttribute from '../custom/models/attribute.ts';
import type * as modelsMapobject from '../custom/models/mapobject.ts';
import type * as modelsVersionablemapobject from '../custom/models/versionablemapobject.ts';
import type * as polylinevisualsPolylinevisual from '../custom/polylinevisuals/polylinevisual.ts';
import type * as polylinevisualsHullpolylinevisual from '../custom/polylinevisuals/hullpolylinevisual.ts';
import type * as polylinevisualsEnemypackvisual from '../custom/polylinevisuals/enemypackvisual.ts';
import type * as polylinevisualsEnemypatrolvisual from '../custom/polylinevisuals/enemypatrolvisual.ts';
import type * as modelsPolyline from '../custom/models/polyline.ts';
import type * as modelsHullpolyline from '../custom/models/hullpolyline.ts';
import type * as modelsEnemy from '../custom/models/enemy.ts';
import type * as modelsLivesessionenemy from '../custom/models/livesessionenemy.ts';
import type * as modelsSearchenemy from '../custom/models/searchenemy.ts';
import type * as modelsEnemypatrol from '../custom/models/enemypatrol.ts';
import type * as modelsEnemypack from '../custom/models/enemypack.ts';
import type * as modelsPath from '../custom/models/path.ts';
import type * as killzonevisualsKillzonegeometry from '../custom/killzonevisuals/killzonegeometry.ts';
import type * as killzonevisualsKillzonevisual from '../custom/killzonevisuals/killzonevisual.ts';
import type * as killzonevisualsLivesessionkillzonevisual from '../custom/killzonevisuals/livesessionkillzonevisual.ts';
import type * as modelsKillzone from '../custom/models/killzone.ts';
import type * as modelsLivesessionkillzone from '../custom/models/livesessionkillzone.ts';
import type * as routeoverlayRouteoverlayring from '../custom/routeoverlay/routeoverlayring.ts';
import type * as routeoverlayRouteoverlaypolyline from '../custom/routeoverlay/routeoverlaypolyline.ts';
import type * as routeoverlayRouteoverlaypull from '../custom/routeoverlay/routeoverlaypull.ts';
import type * as routeoverlayRouteoverlay from '../custom/routeoverlay/routeoverlay.ts';
import type * as routeoverlayRouteoverlaymanager from '../custom/routeoverlay/routeoverlaymanager.ts';
import type * as modelsKillzonepath from '../custom/models/killzonepath.ts';
import type * as iconvisualsIconvisual from '../custom/iconvisuals/iconvisual.ts';
import type * as iconvisualsMapiconawakenedobeliskvisual from '../custom/iconvisuals/mapiconawakenedobeliskvisual.ts';
import type * as iconvisualsDungeonfloorswitchmarkervisual from '../custom/iconvisuals/dungeonfloorswitchmarkervisual.ts';
import type * as iconvisualsDungeontransportvisual from '../custom/iconvisuals/dungeontransportvisual.ts';
import type * as iconvisualsDungeonstartvisual from '../custom/iconvisuals/dungeonstartvisual.ts';
import type * as iconvisualsUsermousepositionvisual from '../custom/iconvisuals/usermousepositionvisual.ts';
import type * as iconvisualsPlayerpositionvisual from '../custom/iconvisuals/playerpositionvisual.ts';
import type * as modelsIcon from '../custom/models/icon.ts';
import type * as modelsMapicon from '../custom/models/mapicon.ts';
import type * as modelsMapiconawakenedobelisk from '../custom/models/mapiconawakenedobelisk.ts';
import type * as modelsDungeonfloorswitchmarker from '../custom/models/dungeonfloorswitchmarker.ts';
import type * as modelsDungeonstart from '../custom/models/dungeonstart.ts';
import type * as modelsDungeontransport from '../custom/models/dungeontransport.ts';
import type * as modelsBrushline from '../custom/models/brushline.ts';
import type * as modelsArrow from '../custom/models/arrow.ts';
import type * as modelsPolygon from '../custom/models/polygon.ts';
import type * as modelsMaptext from '../custom/models/maptext.ts';
import type * as modelsUsermouseposition from '../custom/models/usermouseposition.ts';
import type * as modelsPlayerposition from '../custom/models/playerposition.ts';
import type * as modelsMountablearea from '../custom/models/mountablearea.ts';
import type * as enemyvisualsEnemyforcescheckpointvisual from '../custom/enemyvisuals/enemyforcescheckpointvisual.ts';
import type * as modelsEnemyforcescheckpoint from '../custom/models/enemyforcescheckpoint.ts';
import type * as inputUsermousepositionplayer from '../custom/input/usermousepositionplayer.ts';
import type * as inputPlayerpositionplayer from '../custom/input/playerpositionplayer.ts';
import type * as mapstateMapstate from '../custom/mapstate/mapstate.ts';
import type * as mapstateEditmapstate from '../custom/mapstate/editmapstate.ts';
import type * as mapstateDeletemapstate from '../custom/mapstate/deletemapstate.ts';
import type * as mapstatePathermapstate from '../custom/mapstate/pathermapstate.ts';
import type * as mapstateMapobjectmapstate from '../custom/mapstate/mapobjectmapstate.ts';
import type * as mapstateAddkillzonemapstate from '../custom/mapstate/addkillzonemapstate.ts';
import type * as mapstateAddawakenedobeliskgatewaymapstate from '../custom/mapstate/addawakenedobeliskgatewaymapstate.ts';
import type * as mapstateRaidmarkerselectmapstate from '../custom/mapstate/raidmarkerselectmapstate.ts';
import type * as mapstateEnemyselectionEnemyselection from '../custom/mapstate/enemyselection/enemyselection.ts';
import type * as mapstateEnemyselectionDungeonroutesearchenemyselection from '../custom/mapstate/enemyselection/dungeonroutesearchenemyselection.ts';
import type * as mapstateEnemyselectionEditkillzoneenemyselection from '../custom/mapstate/enemyselection/editkillzoneenemyselection.ts';
import type * as mapstateEnemyselectionEnemyforcescheckpointenemyselection from '../custom/mapstate/enemyselection/enemyforcescheckpointenemyselection.ts';
import type * as mapstateEnemyselectionEnemypatrolenemyselection from '../custom/mapstate/enemyselection/enemypatrolenemyselection.ts';
import type * as mapstateEnemyselectionEnemymultieditenemyselection from '../custom/mapstate/enemyselection/enemymultieditenemyselection.ts';
import type * as mapstateEnemyselectionMdtenemyselection from '../custom/mapstate/enemyselection/mdtenemyselection.ts';
import type * as mapstateEnemyselectionSelectkillzoneenemyselectionoverpull from '../custom/mapstate/enemyselection/selectkillzoneenemyselectionoverpull.ts';
import type * as mapstateEnemyselectionViewkillzoneenemyselection from '../custom/mapstate/enemyselection/viewkillzoneenemyselection.ts';
import type * as enemyvisualsCanvasEnemycanvasstyleprobe from '../custom/enemyvisuals/canvas/enemycanvasstyleprobe.ts';
import type * as enemyvisualsCanvasEnemycanvasspritecache from '../custom/enemyvisuals/canvas/enemycanvasspritecache.ts';
import type * as enemyvisualsCanvasEnemypath from '../custom/enemyvisuals/canvas/enemypath.ts';
import type * as enemyvisualsEnemyvisual from '../custom/enemyvisuals/enemyvisual.ts';
import type * as enemyvisualsEnemyvisualicon from '../custom/enemyvisuals/enemyvisualicon.ts';
import type * as enemyvisualsEnemyvisualmain from '../custom/enemyvisuals/enemyvisualmain.ts';
import type * as enemyvisualsEnemyvisualmainenemyclass from '../custom/enemyvisuals/enemyvisualmainenemyclass.ts';
import type * as enemyvisualsEnemyvisualmainenemyforces from '../custom/enemyvisuals/enemyvisualmainenemyforces.ts';
import type * as enemyvisualsEnemyvisualmainenemygroup from '../custom/enemyvisuals/enemyvisualmainenemygroup.ts';
import type * as enemyvisualsEnemyvisualmainenemyportrait from '../custom/enemyvisuals/enemyvisualmainenemyportrait.ts';
import type * as enemyvisualsEnemyvisualmainenemyskippable from '../custom/enemyvisuals/enemyvisualmainenemyskippable.ts';
import type * as enemyvisualsEnemyvisualmainenemyworth from '../custom/enemyvisuals/enemyvisualmainenemyworth.ts';
import type * as enemyvisualsEnemyvisualmainmdt from '../custom/enemyvisuals/enemyvisualmainmdt.ts';
import type * as enemyvisualsEnemyvisualmainnpctype from '../custom/enemyvisuals/enemyvisualmainnpctype.ts';
import type * as enemyvisualsModifiersModifier from '../custom/enemyvisuals/modifiers/modifier.ts';
import type * as enemyvisualsModifiersModifierraidmarker from '../custom/enemyvisuals/modifiers/modifierraidmarker.ts';
import type * as enemyvisualsModifiersModifierteeming from '../custom/enemyvisuals/modifiers/modifierteeming.ts';
import type * as enemyvisualsModifiersModifiertruesight from '../custom/enemyvisuals/modifiers/modifiertruesight.ts';
import type * as mapcontrolsMapcontrol from '../custom/mapcontrols/mapcontrol.ts';
import type * as mapcontrolsAddisplaycontrols from '../custom/mapcontrols/addisplaycontrols.ts';
import type * as mapcontrolsDrawcontrols from '../custom/mapcontrols/drawcontrols.ts';
import type * as mapcontrolsDungeonspeedrunrequirednpcscontrols from '../custom/mapcontrols/dungeonspeedrunrequirednpcscontrols.ts';
import type * as mapcontrolsEchocontrols from '../custom/mapcontrols/echocontrols.ts';
import type * as mapcontrolsEnemyforcescontrols from '../custom/mapcontrols/enemyforcescontrols.ts';
import type * as mapcontrolsEnemyvisualcontrols from '../custom/mapcontrols/enemyvisualcontrols.ts';
import type * as mapcontrolsFactiondisplaycontrols from '../custom/mapcontrols/factiondisplaycontrols.ts';
import type * as adminEnemyattaching from '../custom/admin/enemyattaching.ts';
import type * as adminAdminenemyconnections from '../custom/admin/adminenemyconnections.ts';
import type * as adminAdmindungeonmap from '../custom/admin/admindungeonmap.ts';
import type * as adminAdminenemy from '../custom/admin/adminenemy.ts';
import type * as adminAdminenemymultiedit from '../custom/admin/adminenemymultiedit.ts';
import type * as adminAdminenemypack from '../custom/admin/adminenemypack.ts';
import type * as adminAdminenemypatrol from '../custom/admin/adminenemypatrol.ts';
import type * as adminAdminfloorunion from '../custom/admin/adminfloorunion.ts';
import type * as adminAdminfloorunionarea from '../custom/admin/adminfloorunionarea.ts';
import type * as adminAdmindrawcontrols from '../custom/admin/admindrawcontrols.ts';
import type * as adminAdminpanelcontrols from '../custom/admin/adminpanelcontrols.ts';
import type * as adminAdmindungeonfloorswitchmarker from '../custom/admin/admindungeonfloorswitchmarker.ts';
import type * as adminAdmindungeonstart from '../custom/admin/admindungeonstart.ts';
import type * as adminAdmindungeontransport from '../custom/admin/admindungeontransport.ts';
import type * as adminAdminmapicon from '../custom/admin/adminmapicon.ts';
import type * as adminAdminmountablearea from '../custom/admin/adminmountablearea.ts';
import type * as adminAdminenemyforcescheckpoint from '../custom/admin/adminenemyforcescheckpoint.ts';
import type * as inlineInlinecode from '../custom/inline/inlinecode.ts';
import type * as inlineInlinecodeajaxbatchprocessor from '../custom/inline/inlinecodeajaxbatchprocessor.ts';
import type * as inlineAdminNpcHealthEdit from '../custom/inline/admin/npchealth/edit.ts';
import type * as inlineAdminToolsCombatLogRunData from '../custom/inline/admin/tools/combatlog/rundata.ts';
import type * as inlineAdminToolsDatabaseOrphanAudit from '../custom/inline/admin/tools/database/orphanaudit.ts';
import type * as inlineAdminToolsDungeonRouteGenerateTestRoutes from '../custom/inline/admin/tools/dungeonroute/generatetestroutes.ts';
import type * as inlineAdminToolsNotificationsList from '../custom/inline/admin/tools/notifications/list.ts';
import type * as inlineAdminToolsTelemetry from '../custom/inline/admin/tools/telemetry.ts';
import type * as inlineBaseSearchinlinebase from '../custom/inline/base/searchinlinebase.ts';
import type * as inlineBaseSearchinlineheatmapbase from '../custom/inline/base/searchinlineheatmapbase.ts';
import type * as inlineCollectionView from '../custom/inline/collection/view.ts';
import type * as inlineCommonCollectionAddToCollection from '../custom/inline/common/collection/addtocollection.ts';
import type * as inlineCommonCollectionAddToCollectionrow from '../custom/inline/common/collection/addtocollectionrow.ts';
import type * as inlineCommonCollectionDetails from '../custom/inline/common/collection/details.ts';
import type * as inlineCommonCollectionPublishRoutesConfirm from '../custom/inline/common/collection/publishroutesconfirm.ts';
import type * as inlineCommonCollectionRoutes from '../custom/inline/common/collection/routes.ts';
import type * as inlineCommonDrawerDrawerdialog from '../custom/inline/common/drawer/drawerdialog.ts';
import type * as inlineCommonDungeonRouteCoverageAffixGroup from '../custom/inline/common/dungeonroute/coverage/affixgroup.ts';
import type * as inlineCommonDungeonRouteCreateDungeonDifficultySelect from '../custom/inline/common/dungeonroute/create/dungeondifficultyselect.ts';
import type * as inlineCommonDungeonRouteCreateDungeonStartSelect from '../custom/inline/common/dungeonroute/create/dungeonstartselect.ts';
import type * as inlineCommonDungeonrouteHandlersCarouselhandler from '../custom/inline/common/dungeonroute/handlers/carouselhandler.ts';
import type * as inlineCommonDungeonrouteHandlersItemlevelhandler from '../custom/inline/common/dungeonroute/handlers/itemlevelhandler.ts';
import type * as inlineCommonDungeonrouteHandlersKeylevelhandler from '../custom/inline/common/dungeonroute/handlers/keylevelhandler.ts';
import type * as inlineCommonDungeonrouteHandlersMinsamplesrequiredhandler from '../custom/inline/common/dungeonroute/handlers/minsamplesrequiredhandler.ts';
import type * as inlineCommonDungeonrouteHandlersPlayerdeathshandler from '../custom/inline/common/dungeonroute/handlers/playerdeathshandler.ts';
import type * as inlineCommonDungeonRoutePicker from '../custom/inline/common/dungeonroute/picker.ts';
import type * as inlineCommonDungeonRoutePickerdungeonroute from '../custom/inline/common/dungeonroute/pickerdungeonroute.ts';
import type * as inlineCommonDungeonRoutePublish from '../custom/inline/common/dungeonroute/publish.ts';
import type * as inlineCommonDungeonRouteReport from '../custom/inline/common/dungeonroute/report.ts';
import type * as inlineCommonDungeonRouteShare from '../custom/inline/common/dungeonroute/share.ts';
import type * as inlineCommonDungeonRouteSimulate from '../custom/inline/common/dungeonroute/simulate.ts';
import type * as inlineCommonFormsAuthForm from '../custom/inline/common/forms/authform.ts';
import type * as inlineCommonFormsCreateBase from '../custom/inline/common/forms/createbase.ts';
import type * as inlineCommonFormsCreateRoute from '../custom/inline/common/forms/createroute.ts';
import type * as inlineCommonFormsCreateRouteTemporary from '../custom/inline/common/forms/createroutetemporary.ts';
import type * as inlineCommonFormsMdtImport from '../custom/inline/common/forms/mdtimport.ts';
import type * as inlineCommonFormsModalSwap from '../custom/inline/common/forms/modalswap.ts';
import type * as inlineCommonFormsOrderedSelect from '../custom/inline/common/forms/orderedselect.ts';
import type * as inlineCommonFormsPasswordInput from '../custom/inline/common/forms/passwordinput.ts';
import type * as inlineCommonFormsSharedLevelSliderInitializer from '../custom/inline/common/forms/shared/levelSliderInitializer.ts';
import type * as inlineCommonGeneralDungeonsheet from '../custom/inline/common/general/dungeonsheet.ts';
import type * as inlineCommonGeneralDungeonstrip from '../custom/inline/common/general/dungeonstrip.ts';
import type * as inlineCommonGeneralMenuItemsAnchor from '../custom/inline/common/general/menuitemsanchor.js';
import type * as inlineCommonGeneralSiteHeader from '../custom/inline/common/general/siteheader.ts';
import type * as inlineCommonGroupAffixes from '../custom/inline/common/group/affixes.ts';
import type * as inlineCommonGroupComposition from '../custom/inline/common/group/composition.ts';
import type * as inlineCommonMapsCombatLogRouteEnemyFailures from '../custom/inline/common/maps/combatlogrouteenemyfailures.ts';
import type * as inlineCommonMapsCombatLogRouteEnemyResolutions from '../custom/inline/common/maps/combatlogrouteenemyresolutions.ts';
import type * as inlineCommonMapsCopyMdtString from '../custom/inline/common/maps/copymdtstring.ts';
import type * as inlineCommonMapsDungeonRouteCompare from '../custom/inline/common/maps/dungeonroutecompare.ts';
import type * as inlineCommonMapsDungeonRouteSearchSidebar from '../custom/inline/common/maps/dungeonroutesearchsidebar.ts';
import type * as inlineCommonMapsEditsidebarPullworkbench from '../custom/inline/common/maps/editsidebar/pullworkbench.ts';
import type * as inlineCommonMapsEditsidebarSettingstab from '../custom/inline/common/maps/editsidebar/settingstab.ts';
import type * as inlineCommonMapsEditsidebarSettingstabmap from '../custom/inline/common/maps/editsidebar/settingstabmap.ts';
import type * as inlineCommonMapsEditsidebarSettingstabpull from '../custom/inline/common/maps/editsidebar/settingstabpull.ts';
import type * as inlineCommonMapsEditsidebarSettingstabroute from '../custom/inline/common/maps/editsidebar/settingstabroute.ts';
import type * as inlineCommonMapsEmbedMessageApi from '../custom/inline/common/maps/embedmessageapi.ts';
import type * as inlineCommonMapsEmbedTopBar from '../custom/inline/common/maps/embedtopbar.ts';
import type * as inlineCommonMapsHandlersHeatoptionblurhandler from '../custom/inline/common/maps/handlers/heatoptionblurhandler.ts';
import type * as inlineCommonMapsHandlersHeatoptionmaxhandler from '../custom/inline/common/maps/handlers/heatoptionmaxhandler.ts';
import type * as inlineCommonMapsHandlersHeatoptionmaxzoomhandler from '../custom/inline/common/maps/handlers/heatoptionmaxzoomhandler.ts';
import type * as inlineCommonMapsHandlersHeatoptionminopacityhandler from '../custom/inline/common/maps/handlers/heatoptionminopacityhandler.ts';
import type * as inlineCommonMapsHandlersHeatoptionradiushandler from '../custom/inline/common/maps/handlers/heatoptionradiushandler.ts';
import type * as inlineCommonMapsHeatmapSearchSidebar from '../custom/inline/common/maps/heatmapsearchsidebar.ts';
import type * as inlineCommonMapsKillZonesSidebar from '../custom/inline/common/maps/killzonessidebar.ts';
import type * as inlineCommonMapsKillZonesSidebarRowelement from '../custom/inline/common/maps/killzonessidebar/rowelement.ts';
import type * as inlineCommonMapsKillZonesSidebarRowelementfloorswitch from '../custom/inline/common/maps/killzonessidebar/rowelementfloorswitch.ts';
import type * as inlineCommonMapsKillZonesSidebarRowelementkillzone from '../custom/inline/common/maps/killzonessidebar/rowelementkillzone.ts';
import type * as inlineCommonMapsMap from '../custom/inline/common/maps/map.ts';
import type * as inlineCommonMapsRouteLegend from '../custom/inline/common/maps/routelegend.ts';
import type * as inlineCommonMapsSidebar from '../custom/inline/common/maps/sidebar.ts';
import type * as inlineCommonMapsSidebarnavigation from '../custom/inline/common/maps/sidebarnavigation.ts';
import type * as inlineCommonModalMappingVersion from '../custom/inline/common/modal/mappingversion.ts';
import type * as inlineCommonModalMdtImportOverwrite from '../custom/inline/common/modal/mdtimportoverwrite.ts';
import type * as inlineCommonSearchFiltersFilter from '../custom/inline/common/search/filters/filter.ts';
import type * as inlineCommonSearchFiltersFilterexcludedenemies from '../custom/inline/common/search/filters/filterexcludedenemies.ts';
import type * as inlineCommonSearchFiltersFilterimageselect from '../custom/inline/common/search/filters/filterimageselect.ts';
import type * as inlineCommonSearchFiltersFilterimageselectaffixes from '../custom/inline/common/search/filters/filterimageselectaffixes.ts';
import type * as inlineCommonSearchFiltersFilterincludedenemies from '../custom/inline/common/search/filters/filterincludedenemies.ts';
import type * as inlineCommonSearchFiltersFilterinput from '../custom/inline/common/search/filters/filterinput.ts';
import type * as inlineCommonSearchFiltersFilterinputchange from '../custom/inline/common/search/filters/filterinputchange.ts';
import type * as inlineCommonSearchFiltersFilterinputduration from '../custom/inline/common/search/filters/filterinputduration.ts';
import type * as inlineCommonSearchFiltersFilterinputitemlevel from '../custom/inline/common/search/filters/filterinputitemlevel.ts';
import type * as inlineCommonSearchFiltersFilterinputkeylevel from '../custom/inline/common/search/filters/filterinputkeylevel.ts';
import type * as inlineCommonSearchFiltersFilterinputminsamplesrequired from '../custom/inline/common/search/filters/filterinputminsamplesrequired.ts';
import type * as inlineCommonSearchFiltersFilterinputmythiclevel from '../custom/inline/common/search/filters/filterinputmythiclevel.ts';
import type * as inlineCommonSearchFiltersFilterinputplayerdeaths from '../custom/inline/common/search/filters/filterinputplayerdeaths.ts';
import type * as inlineCommonSearchFiltersFilterinputtext from '../custom/inline/common/search/filters/filterinputtext.ts';
import type * as inlineCommonSearchFiltersFilterinputtexttitle from '../custom/inline/common/search/filters/filterinputtexttitle.ts';
import type * as inlineCommonSearchFiltersFilterinputtextuser from '../custom/inline/common/search/filters/filterinputtextuser.ts';
import type * as inlineCommonSearchFiltersFilterinputweeklyaffixgroups from '../custom/inline/common/search/filters/filterinputweeklyaffixgroups.ts';
import type * as inlineCommonSearchFiltersFilterpassthrough from '../custom/inline/common/search/filters/filterpassthrough.ts';
import type * as inlineCommonSearchFiltersFilterradio from '../custom/inline/common/search/filters/filterradio.ts';
import type * as inlineCommonSearchFiltersFilterradiodatatype from '../custom/inline/common/search/filters/filterradiodatatype.ts';
import type * as inlineCommonSearchFiltersFilterradioeventtype from '../custom/inline/common/search/filters/filterradioeventtype.ts';
import type * as inlineCommonSearchFiltersFilterradioregion from '../custom/inline/common/search/filters/filterradioregion.ts';
import type * as inlineCommonSearchFiltersFilterselect from '../custom/inline/common/search/filters/filterselect.ts';
import type * as inlineCommonSearchFiltersFilterselectclasses from '../custom/inline/common/search/filters/filterselectclasses.ts';
import type * as inlineCommonSearchFiltersFilterselectclassesplayerdeaths from '../custom/inline/common/search/filters/filterselectclassesplayerdeaths.ts';
import type * as inlineCommonSearchFiltersFilterselectplayerspells from '../custom/inline/common/search/filters/filterselectplayerspells.ts';
import type * as inlineCommonSearchFiltersFilterselectspecializations from '../custom/inline/common/search/filters/filterselectspecializations.ts';
import type * as inlineCommonSearchFiltersFilterselectspecializationsplayerdeaths from '../custom/inline/common/search/filters/filterselectspecializationsplayerdeaths.ts';
import type * as inlineCommonSearchFiltersHandlersDurationhandler from '../custom/inline/common/search/filters/handlers/durationhandler.ts';
import type * as inlineCommonSearchSearchhandler from '../custom/inline/common/search/searchhandler.ts';
import type * as inlineCommonSearchSearchhandlercombatlogrouteenemyfailures from '../custom/inline/common/search/searchhandlercombatlogrouteenemyfailures.ts';
import type * as inlineCommonSearchSearchhandlercombatlogrouteenemyresolutions from '../custom/inline/common/search/searchhandlercombatlogrouteenemyresolutions.ts';
import type * as inlineCommonSearchSearchhandlerdungeonroute from '../custom/inline/common/search/searchhandlerdungeonroute.ts';
import type * as inlineCommonSearchSearchhandlerdungeonroutecategory from '../custom/inline/common/search/searchhandlerdungeonroutecategory.ts';
import type * as inlineCommonSearchSearchhandlerdungeonroutepicker from '../custom/inline/common/search/searchhandlerdungeonroutepicker.ts';
import type * as inlineCommonSearchSearchhandlerdungeonroutesearch from '../custom/inline/common/search/searchhandlerdungeonroutesearch.ts';
import type * as inlineCommonSearchSearchhandlerheatmap from '../custom/inline/common/search/searchhandlerheatmap.ts';
import type * as inlineCommonSearchSearchparams from '../custom/inline/common/search/searchparams.ts';
import type * as inlineCommonTagTagManager from '../custom/inline/common/tag/tagmanager.ts';
import type * as inlineDungeonRouteDiscoverDiscover from '../custom/inline/dungeonroute/discover/discover.ts';
import type * as inlineDungeonRouteDiscoverSearchLoadMore from '../custom/inline/dungeonroute/discover/searchloadmore.ts';
import type * as inlineDungeonrouteDiscoverThumbnailrefresh from '../custom/inline/dungeonroute/discover/thumbnailrefresh.ts';
import type * as inlineDungeonRouteEdit from '../custom/inline/dungeonroute/edit.ts';
import type * as inlineDungeonRouteLiveSession from '../custom/inline/dungeonroute/livesession.ts';
import type * as inlineDungeonRouteTable from '../custom/inline/dungeonroute/table.ts';
import type * as inlineDungeonRouteTabletags from '../custom/inline/dungeonroute/tabletags.ts';
import type * as inlineDungeonRouteTableteam from '../custom/inline/dungeonroute/tableteam.ts';
import type * as inlineDungeonRouteTableview from '../custom/inline/dungeonroute/tableview.ts';
import type * as inlineHomeLayout from '../custom/inline/home/layout.ts';
import type * as inlineLayoutsApp from '../custom/inline/layouts/app.ts';
import type * as inlineLayoutsMdtStringnotices from '../custom/inline/layouts/mdt/stringnotices.ts';
import type * as inlineLayoutsMdtStringnoticeserrors from '../custom/inline/layouts/mdt/stringnoticeserrors.ts';
import type * as inlineLayoutsMdtStringnoticeswarnings from '../custom/inline/layouts/mdt/stringnoticeswarnings.ts';
import type * as inlineModalActive from '../custom/inline/modal/active.ts';
import type * as inlineModalLazy from '../custom/inline/modal/lazy.ts';
import type * as inlineProfileEdit from '../custom/inline/profile/edit.ts';
import type * as inlineProfileEditTabsCreator from '../custom/inline/profile/edittabs/creator.ts';
import type * as inlineProfileView from '../custom/inline/profile/view.ts';
import type * as inlineTeamEdit from '../custom/inline/team/edit.ts';
import type * as inlineInlineregistry from '../custom/inline/inlineregistry.ts';
import type * as inlineInlinemanager from '../custom/inline/inlinemanager.ts';

declare global {
    // colorutil.ts
    var randomColor: typeof colorutil.randomColor;
    var isHexColor: typeof colorutil.isHexColor;
    var sanitizeHexColor: typeof colorutil.sanitizeHexColor;
    var withoutAlpha: typeof colorutil.withoutAlpha;
    var isColorDark: typeof colorutil.isColorDark;
    var getLuminance: typeof colorutil.getLuminance;
    var hexToRgb: typeof colorutil.hexToRgb;
    var _componentToHex: typeof colorutil._componentToHex;
    var rgbToHex: typeof colorutil.rgbToHex;
    var parseRgba: typeof colorutil.parseRgba;
    var hsv2rgb: typeof colorutil.hsv2rgb;
    var rgb2hsv: typeof colorutil.rgb2hsv;
    var clrLkp: typeof colorutil.clrLkp;
    var hex2rgb: typeof colorutil.hex2rgb;
    var hsv2name: typeof colorutil.hsv2name;
    var hex2name: typeof colorutil.hex2name;
    var pickHexFromHandlers: typeof colorutil.pickHexFromHandlers;

    // util.ts
    var convertToSlug: typeof util.convertToSlug;
    var slugify: typeof util.slugify;
    var createOffsetPolygon: typeof util.createOffsetPolygon;
    var isPolygonClockwise: typeof util.isPolygonClockwise;
    var getDistance: typeof util.getDistance;
    var getDistanceSquared: typeof util.getDistanceSquared;
    var getLatLngDistanceSquared: typeof util.getLatLngDistanceSquared;
    var getLatLngDistance: typeof util.getLatLngDistance;
    var roundHalfAwayFromZero: typeof util.roundHalfAwayFromZero;
    var rotateLatLng: typeof util.rotateLatLng;
    var getHandlebarsDefaultVariables: typeof util.getHandlebarsDefaultVariables;
    var trimEnd: typeof util.trimEnd;
    var getFormattedPercentage: typeof util.getFormattedPercentage;
    var abbreviateNumber: typeof util.abbreviateNumber;
    var copyToClipboard: typeof util.copyToClipboard;
    var isNumeric: typeof util.isNumeric;
    var getCenteroid: typeof util.getCenteroid;
    var filterHTML: typeof util.filterHTML;
    var removeStrayTooltips: typeof util.removeStrayTooltips;
    var _getCurrentMapObjectGroupManager: typeof util._getCurrentMapObjectGroupManager;
    var getMapObjectGroup: typeof util.getMapObjectGroup;
    var getUserMousePositionMapObjectGroup: typeof util.getUserMousePositionMapObjectGroup;
    var getEnemyPatrolMapObjectGroup: typeof util.getEnemyPatrolMapObjectGroup;
    var getEnemyMapObjectGroup: typeof util.getEnemyMapObjectGroup;
    var getEnemyPackMapObjectGroup: typeof util.getEnemyPackMapObjectGroup;
    var getEnemyForcesCheckpointMapObjectGroup: typeof util.getEnemyForcesCheckpointMapObjectGroup;
    var getPathMapObjectGroup: typeof util.getPathMapObjectGroup;
    var getDungeonFloorSwitchMarkerMapObjectGroup: typeof util.getDungeonFloorSwitchMarkerMapObjectGroup;
    var getDungeonStartMapObjectGroup: typeof util.getDungeonStartMapObjectGroup;
    var getDungeonTransportMapObjectGroup: typeof util.getDungeonTransportMapObjectGroup;
    var getBrushlineMapObjectGroup: typeof util.getBrushlineMapObjectGroup;
    var getArrowMapObjectGroup: typeof util.getArrowMapObjectGroup;
    var getPolygonRouteMapObjectGroup: typeof util.getPolygonRouteMapObjectGroup;
    var getMapTextMapObjectGroup: typeof util.getMapTextMapObjectGroup;
    var getMapIconMapObjectGroup: typeof util.getMapIconMapObjectGroup;
    var getKillZoneMapObjectGroup: typeof util.getKillZoneMapObjectGroup;
    var getKillZonePathMapObjectGroup: typeof util.getKillZonePathMapObjectGroup;
    var getMountableAreaMapObjectGroup: typeof util.getMountableAreaMapObjectGroup;
    var getFloorUnionMapObjectGroup: typeof util.getFloorUnionMapObjectGroup;
    var getFloorUnionAreaMapObjectGroup: typeof util.getFloorUnionAreaMapObjectGroup;
    var getWalkGraphMapObjectGroup: typeof util.getWalkGraphMapObjectGroup;
    var getPlayerPositionMapObjectGroup: typeof util.getPlayerPositionMapObjectGroup;
    var getEnemies: typeof util.getEnemies;
    var getEnemyPacks: typeof util.getEnemyPacks;
    var getEnemyPatrols: typeof util.getEnemyPatrols;
    var getEnemyForcesCheckpoints: typeof util.getEnemyForcesCheckpoints;
    var getKillZones: typeof util.getKillZones;
    var getKillZonePaths: typeof util.getKillZonePaths;
    var getPaths: typeof util.getPaths;
    var getBrushlines: typeof util.getBrushlines;
    var getArrows: typeof util.getArrows;
    var getMapIcons: typeof util.getMapIcons;
    var getDungeonFloorSwitchMarkers: typeof util.getDungeonFloorSwitchMarkers;
    var getUserMousePositions: typeof util.getUserMousePositions;
    var getMountableAreas: typeof util.getMountableAreas;
    var getFloorUnions: typeof util.getFloorUnions;
    var getFloorUnionAreas: typeof util.getFloorUnionAreas;
    var getPlayerPositions: typeof util.getPlayerPositions;
    var getEnemy: typeof util.getEnemy;
    var getEnemyPack: typeof util.getEnemyPack;
    var getEnemyPatrol: typeof util.getEnemyPatrol;
    var getKillZone: typeof util.getKillZone;
    var getPath: typeof util.getPath;
    var getBrushline: typeof util.getBrushline;
    var getMapIcon: typeof util.getMapIcon;
    var getDungeonFloorSwitchMarker: typeof util.getDungeonFloorSwitchMarker;
    var getUserMousePosition: typeof util.getUserMousePosition;
    var getMountableArea: typeof util.getMountableArea;
    var getPlayerPosition: typeof util.getPlayerPosition;
    var isElementFullyVisible: typeof util.isElementFullyVisible;
    var getQueryParams: typeof util.getQueryParams;

    // vanitykeyfield.ts
    var VanityKeyField: typeof vanitykeyfield.VanityKeyField;
    type VanityKeyField = vanitykeyfield.VanityKeyField;

    // constants.ts
    var cookieDefaultAttributes: typeof constants.cookieDefaultAttributes;
    var setCookieDefaultAttributes: typeof constants.setCookieDefaultAttributes;
    var ENVIRONMENT_LOCAL: typeof constants.ENVIRONMENT_LOCAL;
    var THEME_LUX: typeof constants.THEME_LUX;
    var THEME_DARKLY: typeof constants.THEME_DARKLY;
    var THEME_XALATATH: typeof constants.THEME_XALATATH;
    var MAP_OBJECT_GROUP_USER_MOUSE_POSITION: typeof constants.MAP_OBJECT_GROUP_USER_MOUSE_POSITION;
    var MAP_OBJECT_GROUP_BRUSHLINE: typeof constants.MAP_OBJECT_GROUP_BRUSHLINE;
    var MAP_OBJECT_GROUP_ENEMY: typeof constants.MAP_OBJECT_GROUP_ENEMY;
    var MAP_OBJECT_GROUP_ENEMY_PATROL: typeof constants.MAP_OBJECT_GROUP_ENEMY_PATROL;
    var MAP_OBJECT_GROUP_ENEMY_PACK: typeof constants.MAP_OBJECT_GROUP_ENEMY_PACK;
    var MAP_OBJECT_GROUP_ENEMY_FORCES_CHECKPOINT: typeof constants.MAP_OBJECT_GROUP_ENEMY_FORCES_CHECKPOINT;
    var MAP_OBJECT_GROUP_FLOOR_UNION: typeof constants.MAP_OBJECT_GROUP_FLOOR_UNION;
    var MAP_OBJECT_GROUP_FLOOR_UNION_AREA: typeof constants.MAP_OBJECT_GROUP_FLOOR_UNION_AREA;
    var MAP_OBJECT_GROUP_KILLZONE: typeof constants.MAP_OBJECT_GROUP_KILLZONE;
    var MAP_OBJECT_GROUP_KILLZONE_PATH: typeof constants.MAP_OBJECT_GROUP_KILLZONE_PATH;
    var MAP_OBJECT_GROUP_MAPICON: typeof constants.MAP_OBJECT_GROUP_MAPICON;
    var MAP_OBJECT_GROUP_MAPICON_AWAKENED_OBELISK: typeof constants.MAP_OBJECT_GROUP_MAPICON_AWAKENED_OBELISK;
    var MAP_OBJECT_GROUP_MOUNTABLE_AREA: typeof constants.MAP_OBJECT_GROUP_MOUNTABLE_AREA;
    var MAP_OBJECT_GROUP_PATH: typeof constants.MAP_OBJECT_GROUP_PATH;
    var MAP_OBJECT_GROUP_ARROW: typeof constants.MAP_OBJECT_GROUP_ARROW;
    var MAP_OBJECT_GROUP_POLYGON: typeof constants.MAP_OBJECT_GROUP_POLYGON;
    var MAP_OBJECT_GROUP_MAP_TEXT: typeof constants.MAP_OBJECT_GROUP_MAP_TEXT;
    var POLYGON_PANE: typeof constants.POLYGON_PANE;
    var MAP_TEXT_PANE: typeof constants.MAP_TEXT_PANE;
    var polygonDefaultFillOpacity: typeof constants.polygonDefaultFillOpacity;
    var MAP_OBJECT_GROUP_DUNGEON_FLOOR_SWITCH_MARKER: typeof constants.MAP_OBJECT_GROUP_DUNGEON_FLOOR_SWITCH_MARKER;
    var MAP_OBJECT_GROUP_DUNGEON_START: typeof constants.MAP_OBJECT_GROUP_DUNGEON_START;
    var MAP_OBJECT_GROUP_DUNGEON_TRANSPORT: typeof constants.MAP_OBJECT_GROUP_DUNGEON_TRANSPORT;
    var MAP_OBJECT_GROUP_WALK_GRAPH: typeof constants.MAP_OBJECT_GROUP_WALK_GRAPH;
    var WALK_GRAPH_LAYER_STYLE_SEGMENTS: typeof constants.WALK_GRAPH_LAYER_STYLE_SEGMENTS;
    var WALK_GRAPH_LAYER_STYLE_AREA: typeof constants.WALK_GRAPH_LAYER_STYLE_AREA;
    var MAP_OBJECT_GROUP_PLAYER_POSITION: typeof constants.MAP_OBJECT_GROUP_PLAYER_POSITION;
    var MAP_OBJECT_GROUP_NAMES: typeof constants.MAP_OBJECT_GROUP_NAMES;
    var MAP_OBJECT_GROUP_NAMES_DUNGEON_ROUTE: typeof constants.MAP_OBJECT_GROUP_NAMES_DUNGEON_ROUTE;
    var MAP_FACADE_STYLE_SPLIT_FLOORS: typeof constants.MAP_FACADE_STYLE_SPLIT_FLOORS;
    var MAP_FACADE_STYLE_FACADE: typeof constants.MAP_FACADE_STYLE_FACADE;
    var MAP_FACADE_STYLE_BOTH: typeof constants.MAP_FACADE_STYLE_BOTH;
    var MAP_MAX_LAT: typeof constants.MAP_MAX_LAT;
    var MAP_MAX_LNG: typeof constants.MAP_MAX_LNG;
    var MAP_SIZE: typeof constants.MAP_SIZE;
    var MAP_ASPECT_RATIO: typeof constants.MAP_ASPECT_RATIO;
    var DISPLAY_TYPE_ENEMY_PORTRAIT: typeof constants.DISPLAY_TYPE_ENEMY_PORTRAIT;
    var DISPLAY_TYPE_NPC_CLASS: typeof constants.DISPLAY_TYPE_NPC_CLASS;
    var DISPLAY_TYPE_NPC_TYPE: typeof constants.DISPLAY_TYPE_NPC_TYPE;
    var DISPLAY_TYPE_ENEMY_FORCES: typeof constants.DISPLAY_TYPE_ENEMY_FORCES;
    var DISPLAY_TYPE_ENEMY_GROUP: typeof constants.DISPLAY_TYPE_ENEMY_GROUP;
    var DISPLAY_TYPE_ENEMY_SKIPPABLE: typeof constants.DISPLAY_TYPE_ENEMY_SKIPPABLE;
    var DISPLAY_TYPE_ENEMY_WORTH: typeof constants.DISPLAY_TYPE_ENEMY_WORTH;
    var DISPLAY_TYPE_DEFAULT: typeof constants.DISPLAY_TYPE_DEFAULT;
    var DISPLAY_TYPE_ALL: typeof constants.DISPLAY_TYPE_ALL;
    var MAP_CONTEXT_TYPE_DUNGEON_ROUTE: typeof constants.MAP_CONTEXT_TYPE_DUNGEON_ROUTE;
    var MAP_CONTEXT_TYPE_LIVE_SESSION: typeof constants.MAP_CONTEXT_TYPE_LIVE_SESSION;
    var MAP_CONTEXT_TYPE_MAPPING_VERSION_EDIT: typeof constants.MAP_CONTEXT_TYPE_MAPPING_VERSION_EDIT;
    var MAP_CONTEXT_TYPE_DUNGEON_EXPLORE: typeof constants.MAP_CONTEXT_TYPE_DUNGEON_EXPLORE;
    var MAP_CONTEXT_TYPE_DUNGEON_ROUTE_SEARCH: typeof constants.MAP_CONTEXT_TYPE_DUNGEON_ROUTE_SEARCH;
    var MAP_CONTEXT_TYPE_DUNGEON_ROUTE_COMPARE: typeof constants.MAP_CONTEXT_TYPE_DUNGEON_ROUTE_COMPARE;
    var DUNGEON_SIEGE_OF_BORALUS: typeof constants.DUNGEON_SIEGE_OF_BORALUS;
    var DUNGEON_THE_NEXUS: typeof constants.DUNGEON_THE_NEXUS;
    var DUNGEON_ALGETHAR_ACADEMY: typeof constants.DUNGEON_ALGETHAR_ACADEMY;
    var NUMBER_STYLE_PERCENTAGE: typeof constants.NUMBER_STYLE_PERCENTAGE;
    var NUMBER_STYLE_ENEMY_FORCES: typeof constants.NUMBER_STYLE_ENEMY_FORCES;
    var AFFIX_BOLSTERING: typeof constants.AFFIX_BOLSTERING;
    var AFFIX_BURSTING: typeof constants.AFFIX_BURSTING;
    var AFFIX_EXPLOSIVE: typeof constants.AFFIX_EXPLOSIVE;
    var AFFIX_FORTIFIED: typeof constants.AFFIX_FORTIFIED;
    var AFFIX_GRIEVOUS: typeof constants.AFFIX_GRIEVOUS;
    var AFFIX_INFESTED: typeof constants.AFFIX_INFESTED;
    var AFFIX_NECROTIC: typeof constants.AFFIX_NECROTIC;
    var AFFIX_QUAKING: typeof constants.AFFIX_QUAKING;
    var AFFIX_RAGING: typeof constants.AFFIX_RAGING;
    var AFFIX_RELENTLESS: typeof constants.AFFIX_RELENTLESS;
    var AFFIX_SANGUINE: typeof constants.AFFIX_SANGUINE;
    var AFFIX_SKITTISH: typeof constants.AFFIX_SKITTISH;
    var AFFIX_TEEMING: typeof constants.AFFIX_TEEMING;
    var AFFIX_TYRANNICAL: typeof constants.AFFIX_TYRANNICAL;
    var AFFIX_VOLCANIC: typeof constants.AFFIX_VOLCANIC;
    var AFFIX_REAPING: typeof constants.AFFIX_REAPING;
    var AFFIX_BEGUILING: typeof constants.AFFIX_BEGUILING;
    var AFFIX_AWAKENED: typeof constants.AFFIX_AWAKENED;
    var AFFIX_INSPIRING: typeof constants.AFFIX_INSPIRING;
    var AFFIX_SPITEFUL: typeof constants.AFFIX_SPITEFUL;
    var AFFIX_STORMING: typeof constants.AFFIX_STORMING;
    var AFFIX_PRIDEFUL: typeof constants.AFFIX_PRIDEFUL;
    var AFFIX_TORMENTED: typeof constants.AFFIX_TORMENTED;
    var AFFIX_UNKNOWN: typeof constants.AFFIX_UNKNOWN;
    var AFFIX_INFERNAL: typeof constants.AFFIX_INFERNAL;
    var AFFIX_ENCRYPTED: typeof constants.AFFIX_ENCRYPTED;
    var AFFIX_SHROUDED: typeof constants.AFFIX_SHROUDED;
    var AFFIX_THUNDERING: typeof constants.AFFIX_THUNDERING;
    var AFFIX_AFFLICTED: typeof constants.AFFIX_AFFLICTED;
    var AFFIX_ENTANGLING: typeof constants.AFFIX_ENTANGLING;
    var AFFIX_INCORPOREAL: typeof constants.AFFIX_INCORPOREAL;
    var AFFIX_XALATATHS_BARGAIN_ASCENDANT: typeof constants.AFFIX_XALATATHS_BARGAIN_ASCENDANT;
    var AFFIX_XALATATHS_BARGAIN_DEVOUR: typeof constants.AFFIX_XALATATHS_BARGAIN_DEVOUR;
    var AFFIX_XALATATHS_BARGAIN_VOIDBOUND: typeof constants.AFFIX_XALATATHS_BARGAIN_VOIDBOUND;
    var AFFIX_XALATATHS_BARGAIN_OBLIVION: typeof constants.AFFIX_XALATATHS_BARGAIN_OBLIVION;
    var AFFIX_XALATATHS_BARGAIN_FRENZIED: typeof constants.AFFIX_XALATATHS_BARGAIN_FRENZIED;
    var AFFIX_XALATATHS_GUILE: typeof constants.AFFIX_XALATATHS_GUILE;
    var AFFIX_CHALLENGERS_PERIL: typeof constants.AFFIX_CHALLENGERS_PERIL;
    var DUNGEON_DIFFICULTY_10_MAN: typeof constants.DUNGEON_DIFFICULTY_10_MAN;
    var DUNGEON_DIFFICULTY_25_MAN: typeof constants.DUNGEON_DIFFICULTY_25_MAN;
    var DUNGEON_DIFFICULTY_20_MAN: typeof constants.DUNGEON_DIFFICULTY_20_MAN;
    var DUNGEON_DIFFICULTY_40_MAN: typeof constants.DUNGEON_DIFFICULTY_40_MAN;
    var DUNGEON_DIFFICULTIES: typeof constants.DUNGEON_DIFFICULTIES;
    var NPC_CLASSIFICATION_ID_NORMAL: typeof constants.NPC_CLASSIFICATION_ID_NORMAL;
    var NPC_CLASSIFICATION_ID_ELITE: typeof constants.NPC_CLASSIFICATION_ID_ELITE;
    var NPC_CLASSIFICATION_ID_BOSS: typeof constants.NPC_CLASSIFICATION_ID_BOSS;
    var NPC_CLASSIFICATION_ID_FINAL_BOSS: typeof constants.NPC_CLASSIFICATION_ID_FINAL_BOSS;
    var NPC_CLASSIFICATION_ID_RARE: typeof constants.NPC_CLASSIFICATION_ID_RARE;
    var NPC_TYPE_ABERRATION: typeof constants.NPC_TYPE_ABERRATION;
    var NPC_TYPE_BEAST: typeof constants.NPC_TYPE_BEAST;
    var NPC_TYPE_CRITTER: typeof constants.NPC_TYPE_CRITTER;
    var NPC_TYPE_DEMON: typeof constants.NPC_TYPE_DEMON;
    var NPC_TYPE_DRAGONKIN: typeof constants.NPC_TYPE_DRAGONKIN;
    var NPC_TYPE_ELEMENTAL: typeof constants.NPC_TYPE_ELEMENTAL;
    var NPC_TYPE_GIANT: typeof constants.NPC_TYPE_GIANT;
    var NPC_TYPE_HUMANOID: typeof constants.NPC_TYPE_HUMANOID;
    var NPC_TYPE_MECHANICAL: typeof constants.NPC_TYPE_MECHANICAL;
    var NPC_TYPE_UNDEAD: typeof constants.NPC_TYPE_UNDEAD;
    var NPC_TYPE_UNCATEGORIZED: typeof constants.NPC_TYPE_UNCATEGORIZED;
    var NPC_ID_NATHREZIM_INFILTRATOR: typeof constants.NPC_ID_NATHREZIM_INFILTRATOR;
    var NPC_ID_ZUL_GAMUX: typeof constants.NPC_ID_ZUL_GAMUX;
    var ENEMY_SEASONAL_TYPE_BEGUILING: typeof constants.ENEMY_SEASONAL_TYPE_BEGUILING;
    var ENEMY_SEASONAL_TYPE_AWAKENED: typeof constants.ENEMY_SEASONAL_TYPE_AWAKENED;
    var ENEMY_SEASONAL_TYPE_INSPIRING: typeof constants.ENEMY_SEASONAL_TYPE_INSPIRING;
    var ENEMY_SEASONAL_TYPE_TORMENTED: typeof constants.ENEMY_SEASONAL_TYPE_TORMENTED;
    var ENEMY_SEASONAL_TYPE_ENCRYPTED: typeof constants.ENEMY_SEASONAL_TYPE_ENCRYPTED;
    var ENEMY_SEASONAL_TYPE_MDT_PLACEHOLDER: typeof constants.ENEMY_SEASONAL_TYPE_MDT_PLACEHOLDER;
    var ENEMY_SEASONAL_TYPE_REQUIRES_ACTIVATION: typeof constants.ENEMY_SEASONAL_TYPE_REQUIRES_ACTIVATION;
    var ENEMY_SEASONAL_TYPE_SHROUDED: typeof constants.ENEMY_SEASONAL_TYPE_SHROUDED;
    var ENEMY_SEASONAL_TYPE_SHROUDED_ZUL_GAMUX: typeof constants.ENEMY_SEASONAL_TYPE_SHROUDED_ZUL_GAMUX;
    var ENEMY_SEASONAL_TYPE_NO_SHROUDED: typeof constants.ENEMY_SEASONAL_TYPE_NO_SHROUDED;
    var EXPANSION_CLASSIC: typeof constants.EXPANSION_CLASSIC;
    var EXPANSION_TBC: typeof constants.EXPANSION_TBC;
    var EXPANSION_WOTLK: typeof constants.EXPANSION_WOTLK;
    var EXPANSION_CATACLYSM: typeof constants.EXPANSION_CATACLYSM;
    var EXPANSION_MOP: typeof constants.EXPANSION_MOP;
    var EXPANSION_WOD: typeof constants.EXPANSION_WOD;
    var EXPANSION_LEGION: typeof constants.EXPANSION_LEGION;
    var EXPANSION_BFA: typeof constants.EXPANSION_BFA;
    var EXPANSION_SHADOWLANDS: typeof constants.EXPANSION_SHADOWLANDS;
    var EXPANSION_DRAGONFLIGHT: typeof constants.EXPANSION_DRAGONFLIGHT;
    var EXPANSION_TWW: typeof constants.EXPANSION_TWW;
    var EXPANSION_MIDNIGHT: typeof constants.EXPANSION_MIDNIGHT;
    var EXPANSION_THE_LAST_TITAN: typeof constants.EXPANSION_THE_LAST_TITAN;
    var MAP_ICON_TYPE_SPELL_BLOODLUST: typeof constants.MAP_ICON_TYPE_SPELL_BLOODLUST;
    var MAP_ICON_TYPE_SPELL_HEROISM: typeof constants.MAP_ICON_TYPE_SPELL_HEROISM;
    var MAP_ICON_TYPE_DOT_YELLOW: typeof constants.MAP_ICON_TYPE_DOT_YELLOW;
    var METRIC_CATEGORY_DUNGEON_ROUTE_MDT_COPY: typeof constants.METRIC_CATEGORY_DUNGEON_ROUTE_MDT_COPY;
    var METRIC_TAG_MDT_COPY_VIEW: typeof constants.METRIC_TAG_MDT_COPY_VIEW;
    var METRIC_TAG_MDT_COPY_EMBED: typeof constants.METRIC_TAG_MDT_COPY_EMBED;
    var TEEMING_VISIBLE: typeof constants.TEEMING_VISIBLE;
    var TEEMING_HIDDEN: typeof constants.TEEMING_HIDDEN;
    var PUBLISHED_STATE_UNPUBLISHED: typeof constants.PUBLISHED_STATE_UNPUBLISHED;
    var PUBLISHED_STATE_TEAM: typeof constants.PUBLISHED_STATE_TEAM;
    var PUBLISHED_STATE_WORLD_WITH_LINK: typeof constants.PUBLISHED_STATE_WORLD_WITH_LINK;
    var PUBLISHED_STATE_WORLD: typeof constants.PUBLISHED_STATE_WORLD;
    var GAME_VERSION_RETAIL: typeof constants.GAME_VERSION_RETAIL;
    var GAME_VERSION_CLASSIC_ERA: typeof constants.GAME_VERSION_CLASSIC_ERA;
    var GAME_VERSION_WOTLK: typeof constants.GAME_VERSION_WOTLK;
    var GAME_VERSION_BETA: typeof constants.GAME_VERSION_BETA;
    var GAME_VERSION_CATA: typeof constants.GAME_VERSION_CATA;
    var GAME_VERSION_MOP: typeof constants.GAME_VERSION_MOP;
    var GAME_VERSION_TBC: typeof constants.GAME_VERSION_TBC;
    var GAME_VERSION_SOD: typeof constants.GAME_VERSION_SOD;
    var WOWHEAD_LOCALE_PATHS: typeof constants.WOWHEAD_LOCALE_PATHS;
    var MOVEMENT_SPEED_DEFAULT: typeof constants.MOVEMENT_SPEED_DEFAULT;
    var MOVEMENT_SPEED_MOUNTED: typeof constants.MOVEMENT_SPEED_MOUNTED;
    var COMBAT_LOG_EVENT_EVENT_TYPE_NPC_DEATH: typeof constants.COMBAT_LOG_EVENT_EVENT_TYPE_NPC_DEATH;
    var COMBAT_LOG_EVENT_EVENT_TYPE_PLAYER_DEATH: typeof constants.COMBAT_LOG_EVENT_EVENT_TYPE_PLAYER_DEATH;
    var COMBAT_LOG_EVENT_EVENT_TYPE_PLAYER_SPELL: typeof constants.COMBAT_LOG_EVENT_EVENT_TYPE_PLAYER_SPELL;
    var COMBAT_LOG_EVENT_DATA_TYPE_PLAYER_POSITION: typeof constants.COMBAT_LOG_EVENT_DATA_TYPE_PLAYER_POSITION;
    var COMBAT_LOG_EVENT_DATA_TYPE_ENEMY_POSITION: typeof constants.COMBAT_LOG_EVENT_DATA_TYPE_ENEMY_POSITION;
    var COMBAT_LOG_EVENT_DATA_TYPE_ENEMY_FAILURE: typeof constants.COMBAT_LOG_EVENT_DATA_TYPE_ENEMY_FAILURE;
    var HEAT_COMBINE_MODE_SUM: typeof constants.HEAT_COMBINE_MODE_SUM;
    var HEAT_COMBINE_MODE_MAX: typeof constants.HEAT_COMBINE_MODE_MAX;
    var USER_ROLE_ADMIN: typeof constants.USER_ROLE_ADMIN;
    var USER_ROLE_INTERNAL_TEAM: typeof constants.USER_ROLE_INTERNAL_TEAM;
    var USER_ROLE_USER: typeof constants.USER_ROLE_USER;
    var LEAFLET_PANE_MAP: typeof constants.LEAFLET_PANE_MAP;
    var LEAFLET_PANE_TILE: typeof constants.LEAFLET_PANE_TILE;
    var LEAFLET_PANE_OVERLAY: typeof constants.LEAFLET_PANE_OVERLAY;
    var LEAFLET_PANE_SHADOW: typeof constants.LEAFLET_PANE_SHADOW;
    var LEAFLET_PANE_MARKER: typeof constants.LEAFLET_PANE_MARKER;
    var LEAFLET_PANE_TOOLTIP: typeof constants.LEAFLET_PANE_TOOLTIP;
    var LEAFLET_PANE_POPUP: typeof constants.LEAFLET_PANE_POPUP;
    var CHAINED_PULL_PANE: typeof constants.CHAINED_PULL_PANE;
    var ENEMY_CANVAS_PANE: typeof constants.ENEMY_CANVAS_PANE;
    var polylineDefaultColor: typeof constants.polylineDefaultColor;
    var polylineDefaultWeight: typeof constants.polylineDefaultWeight;
    var c: typeof constants.c;

    // rafworkqueue.ts
    var RafWorkQueue: typeof rafworkqueue.RafWorkQueue;
    type RafWorkQueue = rafworkqueue.RafWorkQueue;

    // structs/latlng.ts
    var LatLng: typeof latlng.LatLng;
    type LatLng = latlng.LatLng;

    // structs/ingamexy.ts
    var IngameXY: typeof ingamexy.IngameXY;
    type IngameXY = ingamexy.IngameXY;

    // coordinates/coordinatesservice.ts
    var CoordinatesService: typeof coordinatesservice.CoordinatesService;
    type CoordinatesService = coordinatesservice.CoordinatesService;

    // signaldispatchmonitor.ts
    var SignalDispatchMonitor: typeof signaldispatchmonitor.SignalDispatchMonitor;
    type SignalDispatchMonitor = signaldispatchmonitor.SignalDispatchMonitor;
    var signalDispatchMonitor: typeof signaldispatchmonitor.signalDispatchMonitor;

    // signalable.ts
    var Signalable: typeof signalable.Signalable;
    type Signalable = signalable.Signalable;

    // mapplugins/mapplugin.ts
    var MapPlugin: typeof mapplugin.MapPlugin;
    type MapPlugin = mapplugin.MapPlugin;

    // mapplugins/patherplugin.ts
    var PatherPlugin: typeof patherplugin.PatherPlugin;
    type PatherPlugin = patherplugin.PatherPlugin;

    // mapplugins/heatplugin.ts
    var HeatPlugin: typeof heatplugin.HeatPlugin;
    type HeatPlugin = heatplugin.HeatPlugin;
    var heatLayerRedrawCombiningByMax: typeof heatplugin.heatLayerRedrawCombiningByMax;

    // mapplugins/facadefloornavigationplugin.ts
    var FacadeFloorNavigationPlugin: typeof facadefloornavigationplugin.FacadeFloorNavigationPlugin;
    type FacadeFloorNavigationPlugin = facadefloornavigationplugin.FacadeFloorNavigationPlugin;

    // mapobjectgroups/mapobjectgroup.ts
    var MapObjectGroup: typeof mapobjectgroup.MapObjectGroup;
    type MapObjectGroup = mapobjectgroup.MapObjectGroup;

    // mapobjectgroups/polygonmapobjectgroup.ts
    var PolygonMapObjectGroup: typeof polygonmapobjectgroup.PolygonMapObjectGroup;
    type PolygonMapObjectGroup = polygonmapobjectgroup.PolygonMapObjectGroup;

    // mapobjectgroups/polylinemapobjectgroup.ts
    var PolylineMapObjectGroup: typeof polylinemapobjectgroup.PolylineMapObjectGroup;
    type PolylineMapObjectGroup = polylinemapobjectgroup.PolylineMapObjectGroup;

    // mapobjectgroups/brushlinemapobjectgroup.ts
    var BrushlineMapObjectGroup: typeof brushlinemapobjectgroup.BrushlineMapObjectGroup;
    type BrushlineMapObjectGroup = brushlinemapobjectgroup.BrushlineMapObjectGroup;

    // mapobjectgroups/arrowmapobjectgroup.ts
    var ArrowMapObjectGroup: typeof arrowmapobjectgroup.ArrowMapObjectGroup;
    type ArrowMapObjectGroup = arrowmapobjectgroup.ArrowMapObjectGroup;

    // mapobjectgroups/polygonroutemapobjectgroup.ts
    var PolygonRouteMapObjectGroup: typeof polygonroutemapobjectgroup.PolygonRouteMapObjectGroup;
    type PolygonRouteMapObjectGroup = polygonroutemapobjectgroup.PolygonRouteMapObjectGroup;

    // mapobjectgroups/maptextmapobjectgroup.ts
    var MapTextMapObjectGroup: typeof maptextmapobjectgroup.MapTextMapObjectGroup;
    type MapTextMapObjectGroup = maptextmapobjectgroup.MapTextMapObjectGroup;

    // mapobjectgroups/dungeonfloorswitchmarkermapobjectgroup.ts
    var DungeonFloorSwitchMarkerMapObjectGroup: typeof dungeonfloorswitchmarkermapobjectgroup.DungeonFloorSwitchMarkerMapObjectGroup;
    type DungeonFloorSwitchMarkerMapObjectGroup = dungeonfloorswitchmarkermapobjectgroup.DungeonFloorSwitchMarkerMapObjectGroup;

    // mapobjectgroups/dungeonstartmapobjectgroup.ts
    var DungeonStartMapObjectGroup: typeof dungeonstartmapobjectgroup.DungeonStartMapObjectGroup;
    type DungeonStartMapObjectGroup = dungeonstartmapobjectgroup.DungeonStartMapObjectGroup;

    // mapobjectgroups/dungeontransportmapobjectgroup.ts
    var DungeonTransportMapObjectGroup: typeof dungeontransportmapobjectgroup.DungeonTransportMapObjectGroup;
    type DungeonTransportMapObjectGroup = dungeontransportmapobjectgroup.DungeonTransportMapObjectGroup;

    // mapobjectgroups/enemymapobjectgroup.ts
    var EnemyMapObjectGroup: typeof enemymapobjectgroup.EnemyMapObjectGroup;
    type EnemyMapObjectGroup = enemymapobjectgroup.EnemyMapObjectGroup;

    // mapobjectgroups/enemypackmapobjectgroup.ts
    var EnemyPackMapObjectGroup: typeof enemypackmapobjectgroup.EnemyPackMapObjectGroup;
    type EnemyPackMapObjectGroup = enemypackmapobjectgroup.EnemyPackMapObjectGroup;

    // mapobjectgroups/enemypatrolmapobjectgroup.ts
    var EnemyPatrolMapObjectGroup: typeof enemypatrolmapobjectgroup.EnemyPatrolMapObjectGroup;
    type EnemyPatrolMapObjectGroup = enemypatrolmapobjectgroup.EnemyPatrolMapObjectGroup;

    // mapobjectgroups/killzonemapobjectgroup.ts
    var KillZoneMapObjectGroup: typeof killzonemapobjectgroup.KillZoneMapObjectGroup;
    type KillZoneMapObjectGroup = killzonemapobjectgroup.KillZoneMapObjectGroup;

    // mapobjectgroups/killzonepathmapobjectgroup.ts
    var KillZonePathMapObjectGroup: typeof killzonepathmapobjectgroup.KillZonePathMapObjectGroup;
    type KillZonePathMapObjectGroup = killzonepathmapobjectgroup.KillZonePathMapObjectGroup;

    // mapobjectgroups/pathmapobjectgroup.ts
    var PathMapObjectGroup: typeof pathmapobjectgroup.PathMapObjectGroup;
    type PathMapObjectGroup = pathmapobjectgroup.PathMapObjectGroup;

    // mapobjectgroups/mapiconmapobjectgroup.ts
    var MapIconMapObjectGroup: typeof mapiconmapobjectgroup.MapIconMapObjectGroup;
    type MapIconMapObjectGroup = mapiconmapobjectgroup.MapIconMapObjectGroup;

    // mapobjectgroups/usermousepositionmapobjectgroup.ts
    var UserMousePositionMapObjectGroup: typeof usermousepositionmapobjectgroup.UserMousePositionMapObjectGroup;
    type UserMousePositionMapObjectGroup = usermousepositionmapobjectgroup.UserMousePositionMapObjectGroup;

    // mapobjectgroups/playerpositionmapobjectgroup.ts
    var PlayerPositionMapObjectGroup: typeof playerpositionmapobjectgroup.PlayerPositionMapObjectGroup;
    type PlayerPositionMapObjectGroup = playerpositionmapobjectgroup.PlayerPositionMapObjectGroup;

    // mapobjectgroups/mountableareamapobjectgroup.ts
    var MountableAreaMapObjectGroup: typeof mountableareamapobjectgroup.MountableAreaMapObjectGroup;
    type MountableAreaMapObjectGroup = mountableareamapobjectgroup.MountableAreaMapObjectGroup;

    // mapobjectgroups/enemyforcescheckpointmapobjectgroup.ts
    var EnemyForcesCheckpointMapObjectGroup: typeof enemyforcescheckpointmapobjectgroup.EnemyForcesCheckpointMapObjectGroup;
    type EnemyForcesCheckpointMapObjectGroup = enemyforcescheckpointmapobjectgroup.EnemyForcesCheckpointMapObjectGroup;

    // mapobjectgroups/floorunionmapobjectgroup.ts
    var FloorUnionMapObjectGroup: typeof floorunionmapobjectgroup.FloorUnionMapObjectGroup;
    type FloorUnionMapObjectGroup = floorunionmapobjectgroup.FloorUnionMapObjectGroup;

    // mapobjectgroups/floorunionareamapobjectgroup.ts
    var FloorUnionAreaMapObjectGroup: typeof floorunionareamapobjectgroup.FloorUnionAreaMapObjectGroup;
    type FloorUnionAreaMapObjectGroup = floorunionareamapobjectgroup.FloorUnionAreaMapObjectGroup;

    // mapobjectgroups/walkgraphmapobjectgroup.ts
    var WalkGraphMapObjectGroup: typeof walkgraphmapobjectgroup.WalkGraphMapObjectGroup;
    type WalkGraphMapObjectGroup = walkgraphmapobjectgroup.WalkGraphMapObjectGroup;

    // mapobjectgroups/mapobjectgroupmanager.ts
    var MapObjectGroupManager: typeof mapobjectgroupmanager.MapObjectGroupManager;
    type MapObjectGroupManager = mapobjectgroupmanager.MapObjectGroupManager;

    // enemyvisuals/enemymarkerculler.ts
    var ENEMY_CULL_CLASS: typeof enemymarkerculler.ENEMY_CULL_CLASS;
    var ENEMY_CULL_BOUNDS_PADDING: typeof enemymarkerculler.ENEMY_CULL_BOUNDS_PADDING;
    var ENEMY_CULL_MIN_ENEMIES: typeof enemymarkerculler.ENEMY_CULL_MIN_ENEMIES;
    var EnemyMarkerCuller: typeof enemymarkerculler.EnemyMarkerCuller;
    type EnemyMarkerCuller = enemymarkerculler.EnemyMarkerCuller;

    // enemyvisuals/enemyvisualmanager.ts
    var ENEMY_VISUAL_REFRESH_FRAME_BUDGET_MS: typeof enemyvisualmanager.ENEMY_VISUAL_REFRESH_FRAME_BUDGET_MS;
    var EnemyVisualManager: typeof enemyvisualmanager.EnemyVisualManager;
    type EnemyVisualManager = enemyvisualmanager.EnemyVisualManager;

    // enemyforces/enemyforcesmanager.ts
    var EnemyForcesManager: typeof enemyforcesmanager.EnemyForcesManager;
    type EnemyForcesManager = enemyforcesmanager.EnemyForcesManager;

    // enemyforces/livesessionenemyforcesmanager.ts
    var LiveSessionEnemyForcesManager: typeof livesessionenemyforcesmanager.LiveSessionEnemyForcesManager;
    type LiveSessionEnemyForcesManager = livesessionenemyforcesmanager.LiveSessionEnemyForcesManager;

    // mapcontext/mapcontext.ts
    var MapContext: typeof mapcontext.MapContext;
    type MapContext = mapcontext.MapContext;

    // mapcontext/mapcontextdungeonroute.ts
    var MapContextDungeonRoute: typeof mapcontextdungeonroute.MapContextDungeonRoute;
    type MapContextDungeonRoute = mapcontextdungeonroute.MapContextDungeonRoute;

    // mapcontext/livesessionstate.ts
    var LiveSessionState: typeof livesessionstate.LiveSessionState;
    type LiveSessionState = livesessionstate.LiveSessionState;

    // mapcontext/mapcontextlivesession.ts
    var MapContextLiveSession: typeof mapcontextlivesession.MapContextLiveSession;
    type MapContextLiveSession = mapcontextlivesession.MapContextLiveSession;

    // mapcontext/livesessionstatemanager.ts
    var LiveSessionStateManager: typeof livesessionstatemanager.LiveSessionStateManager;
    type LiveSessionStateManager = livesessionstatemanager.LiveSessionStateManager;

    // mapcontext/mapcontextmappingversion.ts
    var MapContextMappingVersion: typeof mapcontextmappingversion.MapContextMappingVersion;
    type MapContextMappingVersion = mapcontextmappingversion.MapContextMappingVersion;

    // mapcontext/mapcontextmappingversionedit.ts
    var MapContextMappingVersionEdit: typeof mapcontextmappingversionedit.MapContextMappingVersionEdit;
    type MapContextMappingVersionEdit = mapcontextmappingversionedit.MapContextMappingVersionEdit;

    // mapcontext/mapcontextdungeonexplore.ts
    var MapContextDungeonExplore: typeof mapcontextdungeonexplore.MapContextDungeonExplore;
    type MapContextDungeonExplore = mapcontextdungeonexplore.MapContextDungeonExplore;

    // mapcontext/mapcontextdungeonroutesearch.ts
    var MapContextDungeonRouteSearch: typeof mapcontextdungeonroutesearch.MapContextDungeonRouteSearch;
    type MapContextDungeonRouteSearch = mapcontextdungeonroutesearch.MapContextDungeonRouteSearch;

    // mapcontext/mapcontextdungeonroutecompare.ts
    var MapContextDungeonRouteCompare: typeof mapcontextdungeonroutecompare.MapContextDungeonRouteCompare;
    type MapContextDungeonRouteCompare = mapcontextdungeonroutecompare.MapContextDungeonRouteCompare;

    // statemanager.ts
    var StateManager: typeof statemanager.StateManager;
    type StateManager = statemanager.StateManager;

    // dungeonmap.ts
    var DungeonMap: typeof dungeonmap.DungeonMap;
    type DungeonMap = dungeonmap.DungeonMap;

    // echo/echouser.ts
    var EchoUser: typeof echoEchouser.EchoUser;
    type EchoUser = echoEchouser.EchoUser;

    // echo/echohandler.ts
    var EchoHandler: typeof echoEchohandler.EchoHandler;
    type EchoHandler = echoEchohandler.EchoHandler;

    // echo/message/message.ts
    var Message: typeof echoMessageMessage.Message;
    type Message = echoMessageMessage.Message;

    // echo/message/modelmessage.ts
    var ModelMessage: typeof echoMessageModelmessage.ModelMessage;
    type ModelMessage = echoMessageModelmessage.ModelMessage;

    // echo/message/listen/livesession/invite.ts
    var LiveSessionInviteMessage: typeof echoMessageLivesessionInvite.LiveSessionInviteMessage;
    type LiveSessionInviteMessage = echoMessageLivesessionInvite.LiveSessionInviteMessage;

    // echo/message/listen/livesession/routereplaced.ts
    var LiveSessionRouteReplacedMessage: typeof echoMessageLivesessionRoutereplaced.LiveSessionRouteReplacedMessage;
    type LiveSessionRouteReplacedMessage = echoMessageLivesessionRoutereplaced.LiveSessionRouteReplacedMessage;

    // echo/message/listen/livesession/state.ts
    var LiveSessionStateMessage: typeof echoMessageLivesessionState.LiveSessionStateMessage;
    type LiveSessionStateMessage = echoMessageLivesessionState.LiveSessionStateMessage;

    // echo/message/listen/livesession/stop.ts
    var LiveSessionStopMessage: typeof echoMessageLivesessionStop.LiveSessionStopMessage;
    type LiveSessionStopMessage = echoMessageLivesessionStop.LiveSessionStopMessage;

    // echo/message/listen/models/brushline/changed.ts
    var BrushlineChangedMessage: typeof echoMessageBrushlineChanged.BrushlineChangedMessage;
    type BrushlineChangedMessage = echoMessageBrushlineChanged.BrushlineChangedMessage;

    // echo/message/listen/models/brushline/deleted.ts
    var BrushlineDeletedMessage: typeof echoMessageBrushlineDeleted.BrushlineDeletedMessage;
    type BrushlineDeletedMessage = echoMessageBrushlineDeleted.BrushlineDeletedMessage;

    // echo/message/listen/models/arrow/changed.ts
    var ArrowChangedMessage: typeof echoMessageArrowChanged.ArrowChangedMessage;
    type ArrowChangedMessage = echoMessageArrowChanged.ArrowChangedMessage;

    // echo/message/listen/models/arrow/deleted.ts
    var ArrowDeletedMessage: typeof echoMessageArrowDeleted.ArrowDeletedMessage;
    type ArrowDeletedMessage = echoMessageArrowDeleted.ArrowDeletedMessage;

    // echo/message/listen/models/polygon/changed.ts
    var PolygonChangedMessage: typeof echoMessagePolygonChanged.PolygonChangedMessage;
    type PolygonChangedMessage = echoMessagePolygonChanged.PolygonChangedMessage;

    // echo/message/listen/models/maptext/changed.ts
    var MapTextChangedMessage: typeof echoMessageMaptextChanged.MapTextChangedMessage;
    type MapTextChangedMessage = echoMessageMaptextChanged.MapTextChangedMessage;

    // echo/message/listen/models/polygon/deleted.ts
    var PolygonDeletedMessage: typeof echoMessagePolygonDeleted.PolygonDeletedMessage;
    type PolygonDeletedMessage = echoMessagePolygonDeleted.PolygonDeletedMessage;

    // echo/message/listen/models/maptext/deleted.ts
    var MapTextDeletedMessage: typeof echoMessageMaptextDeleted.MapTextDeletedMessage;
    type MapTextDeletedMessage = echoMessageMaptextDeleted.MapTextDeletedMessage;

    // echo/message/listen/models/killzone/changed.ts
    var KillZoneChangedMessage: typeof echoMessageKillzoneChanged.KillZoneChangedMessage;
    type KillZoneChangedMessage = echoMessageKillzoneChanged.KillZoneChangedMessage;

    // echo/message/listen/models/killzone/deleted.ts
    var KillZoneDeletedMessage: typeof echoMessageKillzoneDeleted.KillZoneDeletedMessage;
    type KillZoneDeletedMessage = echoMessageKillzoneDeleted.KillZoneDeletedMessage;

    // echo/message/listen/models/mapicon/changed.ts
    var MapIconChangedMessage: typeof echoMessageMapiconChanged.MapIconChangedMessage;
    type MapIconChangedMessage = echoMessageMapiconChanged.MapIconChangedMessage;

    // echo/message/listen/models/mapicon/deleted.ts
    var MapIconDeletedMessage: typeof echoMessageMapiconDeleted.MapIconDeletedMessage;
    type MapIconDeletedMessage = echoMessageMapiconDeleted.MapIconDeletedMessage;

    // echo/message/listen/models/npc/changed.ts
    var NpcChangedMessage: typeof echoMessageNpcChanged.NpcChangedMessage;
    type NpcChangedMessage = echoMessageNpcChanged.NpcChangedMessage;

    // echo/message/listen/models/path/changed.ts
    var PathChangedMessage: typeof echoMessagePathChanged.PathChangedMessage;
    type PathChangedMessage = echoMessagePathChanged.PathChangedMessage;

    // echo/message/listen/models/path/deleted.ts
    var PathDeletedMessage: typeof echoMessagePathDeleted.PathDeletedMessage;
    type PathDeletedMessage = echoMessagePathDeleted.PathDeletedMessage;

    // echo/message/listen/usercolorchanged.ts
    var UserColorChangedMessage: typeof echoMessageUsercolorchanged.UserColorChangedMessage;
    type UserColorChangedMessage = echoMessageUsercolorchanged.UserColorChangedMessage;

    // echo/message/whisper/viewport.ts
    var ViewPortMessage: typeof echoMessageWhisperViewport.ViewPortMessage;
    type ViewPortMessage = echoMessageWhisperViewport.ViewPortMessage;

    // echo/message/whisper/mouseposition.ts
    var MousePositionMessage: typeof echoMessageWhisperMouseposition.MousePositionMessage;
    type MousePositionMessage = echoMessageWhisperMouseposition.MousePositionMessage;

    // echo/message/messagefactory.ts
    var MessageFactory: typeof echoMessageMessagefactory.MessageFactory;
    type MessageFactory = echoMessageMessagefactory.MessageFactory;

    // echo/messagehandler/messagehandler.ts
    var MessageHandler: typeof echoMessagehandlerMessagehandler.MessageHandler;
    type MessageHandler = echoMessagehandlerMessagehandler.MessageHandler;

    // echo/messagehandler/listen/livesession/invite.ts
    var InviteHandler: typeof echoMessagehandlerLivesessionInvite.InviteHandler;
    type InviteHandler = echoMessagehandlerLivesessionInvite.InviteHandler;

    // echo/messagehandler/listen/livesession/routereplaced.ts
    var RouteReplacedHandler: typeof echoMessagehandlerLivesessionRoutereplaced.RouteReplacedHandler;
    type RouteReplacedHandler = echoMessagehandlerLivesessionRoutereplaced.RouteReplacedHandler;

    // echo/messagehandler/listen/livesession/state.ts
    var LiveSessionStateHandler: typeof echoMessagehandlerLivesessionState.LiveSessionStateHandler;
    type LiveSessionStateHandler = echoMessagehandlerLivesessionState.LiveSessionStateHandler;

    // echo/messagehandler/listen/livesession/stop.ts
    var StopHandler: typeof echoMessagehandlerLivesessionStop.StopHandler;
    type StopHandler = echoMessagehandlerLivesessionStop.StopHandler;

    // echo/messagehandler/listen/models/basemodelhandler.ts
    var BaseModelHandler: typeof echoMessagehandlerBasemodelhandler.BaseModelHandler;
    type BaseModelHandler = echoMessagehandlerBasemodelhandler.BaseModelHandler;

    // echo/messagehandler/listen/models/modelchangedhandler.ts
    var ModelChangedHandler: typeof echoMessagehandlerModelchangedhandler.ModelChangedHandler;
    type ModelChangedHandler = echoMessagehandlerModelchangedhandler.ModelChangedHandler;

    // echo/messagehandler/listen/models/modeldeletedhandler.ts
    var ModelDeletedHandler: typeof echoMessagehandlerModeldeletedhandler.ModelDeletedHandler;
    type ModelDeletedHandler = echoMessagehandlerModeldeletedhandler.ModelDeletedHandler;

    // echo/messagehandler/listen/models/polylinechangedhandler.ts
    var PolylineChangedHandler: typeof echoMessagehandlerPolylinechangedhandler.PolylineChangedHandler;
    type PolylineChangedHandler<T extends Polyline = Polyline> = echoMessagehandlerPolylinechangedhandler.PolylineChangedHandler<T>;

    // echo/messagehandler/listen/models/polylinedeletedhandler.ts
    var PolylineDeletedHandler: typeof echoMessagehandlerPolylinedeletedhandler.PolylineDeletedHandler;
    type PolylineDeletedHandler<T extends Polyline = Polyline> = echoMessagehandlerPolylinedeletedhandler.PolylineDeletedHandler<T>;

    // echo/messagehandler/listen/models/brushline/changed.ts
    var BrushlineChangedHandler: typeof echoMessagehandlerBrushlineChanged.BrushlineChangedHandler;
    type BrushlineChangedHandler = echoMessagehandlerBrushlineChanged.BrushlineChangedHandler;

    // echo/messagehandler/listen/models/brushline/deleted.ts
    var BrushlineDeletedHandler: typeof echoMessagehandlerBrushlineDeleted.BrushlineDeletedHandler;
    type BrushlineDeletedHandler = echoMessagehandlerBrushlineDeleted.BrushlineDeletedHandler;

    // echo/messagehandler/listen/models/arrow/changed.ts
    var ArrowChangedHandler: typeof echoMessagehandlerArrowChanged.ArrowChangedHandler;
    type ArrowChangedHandler = echoMessagehandlerArrowChanged.ArrowChangedHandler;

    // echo/messagehandler/listen/models/arrow/deleted.ts
    var ArrowDeletedHandler: typeof echoMessagehandlerArrowDeleted.ArrowDeletedHandler;
    type ArrowDeletedHandler = echoMessagehandlerArrowDeleted.ArrowDeletedHandler;

    // echo/messagehandler/listen/models/polygon/changed.ts
    var PolygonChangedHandler: typeof echoMessagehandlerPolygonChanged.PolygonChangedHandler;
    type PolygonChangedHandler = echoMessagehandlerPolygonChanged.PolygonChangedHandler;

    // echo/messagehandler/listen/models/maptext/changed.ts
    var MapTextChangedHandler: typeof echoMessagehandlerMaptextChanged.MapTextChangedHandler;
    type MapTextChangedHandler = echoMessagehandlerMaptextChanged.MapTextChangedHandler;

    // echo/messagehandler/listen/models/polygon/deleted.ts
    var PolygonDeletedHandler: typeof echoMessagehandlerPolygonDeleted.PolygonDeletedHandler;
    type PolygonDeletedHandler = echoMessagehandlerPolygonDeleted.PolygonDeletedHandler;

    // echo/messagehandler/listen/models/maptext/deleted.ts
    var MapTextDeletedHandler: typeof echoMessagehandlerMaptextDeleted.MapTextDeletedHandler;
    type MapTextDeletedHandler = echoMessagehandlerMaptextDeleted.MapTextDeletedHandler;

    // echo/messagehandler/listen/models/killzone/changed.ts
    var KillZoneChangedHandler: typeof echoMessagehandlerKillzoneChanged.KillZoneChangedHandler;
    type KillZoneChangedHandler = echoMessagehandlerKillzoneChanged.KillZoneChangedHandler;

    // echo/messagehandler/listen/models/killzone/deleted.ts
    var KillZoneDeletedHandler: typeof echoMessagehandlerKillzoneDeleted.KillZoneDeletedHandler;
    type KillZoneDeletedHandler = echoMessagehandlerKillzoneDeleted.KillZoneDeletedHandler;

    // echo/messagehandler/listen/models/mapicon/changed.ts
    var MapIconChangedHandler: typeof echoMessagehandlerMapiconChanged.MapIconChangedHandler;
    type MapIconChangedHandler = echoMessagehandlerMapiconChanged.MapIconChangedHandler;

    // echo/messagehandler/listen/models/mapicon/deleted.ts
    var MapIconDeletedHandler: typeof echoMessagehandlerMapiconDeleted.MapIconDeletedHandler;
    type MapIconDeletedHandler = echoMessagehandlerMapiconDeleted.MapIconDeletedHandler;

    // echo/messagehandler/listen/models/npc/changed.ts
    var NpcChangedHandler: typeof echoMessagehandlerNpcChanged.NpcChangedHandler;
    type NpcChangedHandler = echoMessagehandlerNpcChanged.NpcChangedHandler;

    // echo/messagehandler/listen/models/path/changed.ts
    var PathChangedHandler: typeof echoMessagehandlerPathChanged.PathChangedHandler;
    type PathChangedHandler = echoMessagehandlerPathChanged.PathChangedHandler;

    // echo/messagehandler/listen/models/path/deleted.ts
    var PathDeletedHandler: typeof echoMessagehandlerPathDeleted.PathDeletedHandler;
    type PathDeletedHandler = echoMessagehandlerPathDeleted.PathDeletedHandler;

    // echo/messagehandler/listen/usercolorchanged.ts
    var UserColorChangedHandler: typeof echoMessagehandlerUsercolorchanged.UserColorChangedHandler;
    type UserColorChangedHandler = echoMessagehandlerUsercolorchanged.UserColorChangedHandler;

    // echo/messagehandler/whisper/whispermessagehandler.ts
    var WhisperMessageHandler: typeof echoMessagehandlerWhisperWhispermessagehandler.WhisperMessageHandler;
    type WhisperMessageHandler = echoMessagehandlerWhisperWhispermessagehandler.WhisperMessageHandler;

    // echo/messagehandler/whisper/viewport.ts
    var ViewPortHandler: typeof echoMessagehandlerWhisperViewport.ViewPortHandler;
    type ViewPortHandler = echoMessagehandlerWhisperViewport.ViewPortHandler;

    // echo/messagehandler/whisper/mouseposition.ts
    var MousePositionHandler: typeof echoMessagehandlerWhisperMouseposition.MousePositionHandler;
    type MousePositionHandler = echoMessagehandlerWhisperMouseposition.MousePositionHandler;

    // maptilelayer.ts
    var MapTileLayer: typeof maptilelayer.MapTileLayer;

    // hotkeys.ts
    var Hotkeys: typeof hotkeys.Hotkeys;
    type Hotkeys = hotkeys.Hotkeys;

    // models/static/mapicontype.ts
    var MapIconType: typeof modelsStaticMapicontype.MapIconType;
    type MapIconType = modelsStaticMapicontype.MapIconType;

    // models/static/spell.ts
    var Spell: typeof modelsStaticSpell.Spell;
    type Spell = modelsStaticSpell.Spell;

    // models/attribute.ts
    var Attribute: typeof modelsAttribute.Attribute;
    type Attribute = modelsAttribute.Attribute;

    // models/mapobject.ts
    var MapObject: typeof modelsMapobject.MapObject;
    type MapObject = modelsMapobject.MapObject;

    // models/versionablemapobject.ts
    var VersionableMapObject: typeof modelsVersionablemapobject.VersionableMapObject;
    type VersionableMapObject = modelsVersionablemapobject.VersionableMapObject;

    // polylinevisuals/polylinevisual.ts
    var PolylineVisual: typeof polylinevisualsPolylinevisual.PolylineVisual;
    type PolylineVisual = polylinevisualsPolylinevisual.PolylineVisual;

    // polylinevisuals/hullpolylinevisual.ts
    var HullPolylineVisual: typeof polylinevisualsHullpolylinevisual.HullPolylineVisual;
    type HullPolylineVisual = polylinevisualsHullpolylinevisual.HullPolylineVisual;

    // polylinevisuals/enemypackvisual.ts
    var EnemyPackVisual: typeof polylinevisualsEnemypackvisual.EnemyPackVisual;
    type EnemyPackVisual = polylinevisualsEnemypackvisual.EnemyPackVisual;

    // polylinevisuals/enemypatrolvisual.ts
    var EnemyPatrolVisual: typeof polylinevisualsEnemypatrolvisual.EnemyPatrolVisual;
    type EnemyPatrolVisual = polylinevisualsEnemypatrolvisual.EnemyPatrolVisual;

    // models/polyline.ts
    var Polyline: typeof modelsPolyline.Polyline;
    type Polyline = modelsPolyline.Polyline;

    // models/hullpolyline.js
    var HullPolyline: typeof modelsHullpolyline.HullPolyline;
    type HullPolyline = modelsHullpolyline.HullPolyline;

    // models/enemy.ts
    var DefaultEnemyIcon: typeof modelsEnemy.DefaultEnemyIcon;
    var MDTEnemyIconSelected: typeof modelsEnemy.MDTEnemyIconSelected;
    var LeafletEnemyMarker: typeof modelsEnemy.LeafletEnemyMarker;
    var Enemy: typeof modelsEnemy.Enemy;
    type Enemy = modelsEnemy.Enemy;

    // models/livesessionenemy.ts
    var LiveSessionEnemy: typeof modelsLivesessionenemy.LiveSessionEnemy;
    type LiveSessionEnemy = modelsLivesessionenemy.LiveSessionEnemy;

    // models/searchenemy.ts
    var SearchEnemy: typeof modelsSearchenemy.SearchEnemy;
    type SearchEnemy = modelsSearchenemy.SearchEnemy;

    // models/enemypatrol.js
    var EnemyPatrol: typeof modelsEnemypatrol.EnemyPatrol;
    type EnemyPatrol = modelsEnemypatrol.EnemyPatrol;

    // models/enemypack.js
    var EnemyPack: typeof modelsEnemypack.EnemyPack;
    type EnemyPack = modelsEnemypack.EnemyPack;

    // models/path.js
    var Path: typeof modelsPath.Path;
    type Path = modelsPath.Path;

    // killzonevisuals/killzonegeometry.ts
    var KillZoneGeometry: typeof killzonevisualsKillzonegeometry.KillZoneGeometry;
    type KillZoneGeometry = killzonevisualsKillzonegeometry.KillZoneGeometry;

    // killzonevisuals/killzonevisual.ts
    var KillZoneVisual: typeof killzonevisualsKillzonevisual.KillZoneVisual;
    type KillZoneVisual = killzonevisualsKillzonevisual.KillZoneVisual;

    // killzonevisuals/livesessionkillzonevisual.ts
    var LiveSessionKillZoneVisual: typeof killzonevisualsLivesessionkillzonevisual.LiveSessionKillZoneVisual;
    type LiveSessionKillZoneVisual = killzonevisualsLivesessionkillzonevisual.LiveSessionKillZoneVisual;

    // models/killzone.ts
    var LeafletKillZoneIcon: typeof modelsKillzone.LeafletKillZoneIcon;
    var LeafletKillZoneIconEditMode: typeof modelsKillzone.LeafletKillZoneIconEditMode;
    var LeafletKillZoneMarker: typeof modelsKillzone.LeafletKillZoneMarker;
    var KillZone: typeof modelsKillzone.KillZone;
    type KillZone = modelsKillzone.KillZone;

    // models/livesessionkillzone.ts
    var LiveSessionKillZone: typeof modelsLivesessionkillzone.LiveSessionKillZone;
    type LiveSessionKillZone = modelsLivesessionkillzone.LiveSessionKillZone;

    // routeoverlay/routeoverlayring.ts
    var RouteOverlayRing: typeof routeoverlayRouteoverlayring.RouteOverlayRing;
    type RouteOverlayRing = routeoverlayRouteoverlayring.RouteOverlayRing;

    // routeoverlay/routeoverlaypolyline.ts
    var RouteOverlayPolyline: typeof routeoverlayRouteoverlaypolyline.RouteOverlayPolyline;

    // routeoverlay/routeoverlaypull.ts
    var RouteOverlayPull: typeof routeoverlayRouteoverlaypull.RouteOverlayPull;
    type RouteOverlayPull = routeoverlayRouteoverlaypull.RouteOverlayPull;

    // routeoverlay/routeoverlay.ts
    var RouteOverlay: typeof routeoverlayRouteoverlay.RouteOverlay;
    type RouteOverlay = routeoverlayRouteoverlay.RouteOverlay;

    // routeoverlay/routeoverlaymanager.ts
    var RouteOverlayManager: typeof routeoverlayRouteoverlaymanager.RouteOverlayManager;
    type RouteOverlayManager = routeoverlayRouteoverlaymanager.RouteOverlayManager;

    // models/killzonepath.js
    var KillZonePath: typeof modelsKillzonepath.KillZonePath;
    type KillZonePath = modelsKillzonepath.KillZonePath;

    // iconvisuals/iconvisual.ts
    var LeafletIconUnknown: typeof iconvisualsIconvisual.LeafletIconUnknown;
    var LeafletIconUnknownEditMode: typeof iconvisualsIconvisual.LeafletIconUnknownEditMode;
    var LeafletIconUnknownDeleteMode: typeof iconvisualsIconvisual.LeafletIconUnknownDeleteMode;
    var LeafletIconMarker: typeof iconvisualsIconvisual.LeafletIconMarker;
    var getLeafletIcon: typeof iconvisualsIconvisual.getLeafletIcon;
    var IconVisual: typeof iconvisualsIconvisual.IconVisual;
    type IconVisual = iconvisualsIconvisual.IconVisual;

    // iconvisuals/mapiconawakenedobeliskvisual.ts
    var MapIconAwakenedObeliskVisual: typeof iconvisualsMapiconawakenedobeliskvisual.MapIconAwakenedObeliskVisual;
    type MapIconAwakenedObeliskVisual = iconvisualsMapiconawakenedobeliskvisual.MapIconAwakenedObeliskVisual;

    // iconvisuals/dungeonfloorswitchmarkervisual.ts
    var defaultDungeonFloorSwitchIconSettings: typeof iconvisualsDungeonfloorswitchmarkervisual.defaultDungeonFloorSwitchIconSettings;
    var LeafletDungeonFloorSwitchIcon: typeof iconvisualsDungeonfloorswitchmarkervisual.LeafletDungeonFloorSwitchIcon;
    var LeafletDungeonFloorSwitchIconUp: typeof iconvisualsDungeonfloorswitchmarkervisual.LeafletDungeonFloorSwitchIconUp;
    var LeafletDungeonFloorSwitchIconDown: typeof iconvisualsDungeonfloorswitchmarkervisual.LeafletDungeonFloorSwitchIconDown;
    var LeafletDungeonFloorSwitchIconLeft: typeof iconvisualsDungeonfloorswitchmarkervisual.LeafletDungeonFloorSwitchIconLeft;
    var LeafletDungeonFloorSwitchIconRight: typeof iconvisualsDungeonfloorswitchmarkervisual.LeafletDungeonFloorSwitchIconRight;
    var LeafletDungeonFloorSwitchMarker: typeof iconvisualsDungeonfloorswitchmarkervisual.LeafletDungeonFloorSwitchMarker;
    var LeafletDungeonFloorSwitchMarkerUp: typeof iconvisualsDungeonfloorswitchmarkervisual.LeafletDungeonFloorSwitchMarkerUp;
    var LeafletDungeonFloorSwitchMarkerDown: typeof iconvisualsDungeonfloorswitchmarkervisual.LeafletDungeonFloorSwitchMarkerDown;
    var LeafletDungeonFloorSwitchMarkerLeft: typeof iconvisualsDungeonfloorswitchmarkervisual.LeafletDungeonFloorSwitchMarkerLeft;
    var LeafletDungeonFloorSwitchMarkerRight: typeof iconvisualsDungeonfloorswitchmarkervisual.LeafletDungeonFloorSwitchMarkerRight;
    var DungeonFloorSwitchMarkerVisual: typeof iconvisualsDungeonfloorswitchmarkervisual.DungeonFloorSwitchMarkerVisual;
    type DungeonFloorSwitchMarkerVisual = iconvisualsDungeonfloorswitchmarkervisual.DungeonFloorSwitchMarkerVisual;

    // iconvisuals/dungeontransportvisual.ts
    var DungeonTransportVisual: typeof iconvisualsDungeontransportvisual.DungeonTransportVisual;
    type DungeonTransportVisual = iconvisualsDungeontransportvisual.DungeonTransportVisual;

    // iconvisuals/dungeonstartvisual.ts
    var DUNGEON_START_ICON_SIZE: typeof iconvisualsDungeonstartvisual.DUNGEON_START_ICON_SIZE;
    var LeafletDungeonStartIcon: typeof iconvisualsDungeonstartvisual.LeafletDungeonStartIcon;
    var LeafletDungeonStartMarker: typeof iconvisualsDungeonstartvisual.LeafletDungeonStartMarker;
    var DungeonStartVisual: typeof iconvisualsDungeonstartvisual.DungeonStartVisual;
    type DungeonStartVisual = iconvisualsDungeonstartvisual.DungeonStartVisual;

    // iconvisuals/usermousepositionvisual.ts
    var LeafletIconUserMousePositionUnknown: typeof iconvisualsUsermousepositionvisual.LeafletIconUserMousePositionUnknown;
    var LeafletIconUserMousePositionMarker: typeof iconvisualsUsermousepositionvisual.LeafletIconUserMousePositionMarker;
    var UserMousePositionVisual: typeof iconvisualsUsermousepositionvisual.UserMousePositionVisual;
    type UserMousePositionVisual = iconvisualsUsermousepositionvisual.UserMousePositionVisual;

    // iconvisuals/playerpositionvisual.ts
    var LeafletIconPlayerPositionUnknown: typeof iconvisualsPlayerpositionvisual.LeafletIconPlayerPositionUnknown;
    var LeafletIconPlayerPositionMarker: typeof iconvisualsPlayerpositionvisual.LeafletIconPlayerPositionMarker;
    var PlayerPositionVisual: typeof iconvisualsPlayerpositionvisual.PlayerPositionVisual;
    type PlayerPositionVisual = iconvisualsPlayerpositionvisual.PlayerPositionVisual;

    // models/icon.ts
    var Icon: typeof modelsIcon.Icon;
    type Icon = modelsIcon.Icon;

    // models/mapicon.js
    var MapIcon: typeof modelsMapicon.MapIcon;
    type MapIcon = modelsMapicon.MapIcon;

    // models/mapiconawakenedobelisk.js
    var initAwakenedObeliskGatewayIcon: typeof modelsMapiconawakenedobelisk.initAwakenedObeliskGatewayIcon;
    var MapIconAwakenedObelisk: typeof modelsMapiconawakenedobelisk.MapIconAwakenedObelisk;
    type MapIconAwakenedObelisk = modelsMapiconawakenedobelisk.MapIconAwakenedObelisk;

    // models/dungeonfloorswitchmarker.js
    var DungeonFloorSwitchMarker: typeof modelsDungeonfloorswitchmarker.DungeonFloorSwitchMarker;
    type DungeonFloorSwitchMarker = modelsDungeonfloorswitchmarker.DungeonFloorSwitchMarker;

    // models/dungeonstart.js
    var DungeonStart: typeof modelsDungeonstart.DungeonStart;
    type DungeonStart = modelsDungeonstart.DungeonStart;

    // models/dungeontransport.js
    var DUNGEON_TRANSPORT_DEFAULT_MAP_ICON_TYPE_KEY: typeof modelsDungeontransport.DUNGEON_TRANSPORT_DEFAULT_MAP_ICON_TYPE_KEY;
    var DungeonTransport: typeof modelsDungeontransport.DungeonTransport;
    type DungeonTransport = modelsDungeontransport.DungeonTransport;

    // models/brushline.js
    var Brushline: typeof modelsBrushline.Brushline;
    type Brushline = modelsBrushline.Brushline;

    // models/arrow.js
    var Arrow: typeof modelsArrow.Arrow;
    type Arrow = modelsArrow.Arrow;

    // models/polygon.ts
    var Polygon: typeof modelsPolygon.Polygon;
    type Polygon = modelsPolygon.Polygon;

    // models/maptext.ts
    var MapText: typeof modelsMaptext.MapText;
    type MapText = modelsMaptext.MapText;

    // models/usermouseposition.js
    var UserMousePosition: typeof modelsUsermouseposition.UserMousePosition;
    type UserMousePosition = modelsUsermouseposition.UserMousePosition;

    // models/playerposition.js
    var PlayerPosition: typeof modelsPlayerposition.PlayerPosition;
    type PlayerPosition = modelsPlayerposition.PlayerPosition;

    // models/mountablearea.js
    var MountableArea: typeof modelsMountablearea.MountableArea;
    type MountableArea = modelsMountablearea.MountableArea;

    // enemyvisuals/enemyforcescheckpointvisual.ts
    var LeafletEnemyForcesCheckpointIcon: typeof enemyvisualsEnemyforcescheckpointvisual.LeafletEnemyForcesCheckpointIcon;
    var LeafletEnemyForcesCheckpointMarker: typeof enemyvisualsEnemyforcescheckpointvisual.LeafletEnemyForcesCheckpointMarker;
    var EnemyForcesCheckpointVisual: typeof enemyvisualsEnemyforcescheckpointvisual.EnemyForcesCheckpointVisual;
    type EnemyForcesCheckpointVisual = enemyvisualsEnemyforcescheckpointvisual.EnemyForcesCheckpointVisual;

    // models/enemyforcescheckpoint.js
    var EnemyForcesCheckpoint: typeof modelsEnemyforcescheckpoint.EnemyForcesCheckpoint;
    type EnemyForcesCheckpoint = modelsEnemyforcescheckpoint.EnemyForcesCheckpoint;

    // input/usermousepositionplayer.ts
    var UserMousePositionPlayer: typeof inputUsermousepositionplayer.UserMousePositionPlayer;
    type UserMousePositionPlayer = inputUsermousepositionplayer.UserMousePositionPlayer;

    // input/playerpositionplayer.ts
    var PlayerPositionPlayer: typeof inputPlayerpositionplayer.PlayerPositionPlayer;
    type PlayerPositionPlayer = inputPlayerpositionplayer.PlayerPositionPlayer;

    // mapstate/mapstate.ts
    var MapState: typeof mapstateMapstate.MapState;
    type MapState = mapstateMapstate.MapState;

    // mapstate/editmapstate.ts
    var EditMapState: typeof mapstateEditmapstate.EditMapState;
    type EditMapState = mapstateEditmapstate.EditMapState;

    // mapstate/deletemapstate.ts
    var DeleteMapState: typeof mapstateDeletemapstate.DeleteMapState;
    type DeleteMapState = mapstateDeletemapstate.DeleteMapState;

    // mapstate/pathermapstate.ts
    var PatherMapState: typeof mapstatePathermapstate.PatherMapState;
    type PatherMapState = mapstatePathermapstate.PatherMapState;

    // mapstate/mapobjectmapstate.ts
    var MapObjectMapState: typeof mapstateMapobjectmapstate.MapObjectMapState;
    type MapObjectMapState = mapstateMapobjectmapstate.MapObjectMapState;

    // mapstate/addkillzonemapstate.ts
    var AddKillZoneMapState: typeof mapstateAddkillzonemapstate.AddKillZoneMapState;
    type AddKillZoneMapState = mapstateAddkillzonemapstate.AddKillZoneMapState;

    // mapstate/addawakenedobeliskgatewaymapstate.ts
    var AddAwakenedObeliskGatewayMapState: typeof mapstateAddawakenedobeliskgatewaymapstate.AddAwakenedObeliskGatewayMapState;
    type AddAwakenedObeliskGatewayMapState = mapstateAddawakenedobeliskgatewaymapstate.AddAwakenedObeliskGatewayMapState;

    // mapstate/raidmarkerselectmapstate.ts
    var RaidMarkerSelectMapState: typeof mapstateRaidmarkerselectmapstate.RaidMarkerSelectMapState;
    type RaidMarkerSelectMapState = mapstateRaidmarkerselectmapstate.RaidMarkerSelectMapState;

    // mapstate/enemyselection/enemyselection.ts
    var EnemySelection: typeof mapstateEnemyselectionEnemyselection.EnemySelection;
    type EnemySelection = mapstateEnemyselectionEnemyselection.EnemySelection;

    // mapstate/enemyselection/dungeonroutesearchenemyselection.ts
    var DungeonRouteSearchEnemySelection: typeof mapstateEnemyselectionDungeonroutesearchenemyselection.DungeonRouteSearchEnemySelection;
    type DungeonRouteSearchEnemySelection = mapstateEnemyselectionDungeonroutesearchenemyselection.DungeonRouteSearchEnemySelection;

    // mapstate/enemyselection/editkillzoneenemyselection.ts
    var EditKillZoneEnemySelection: typeof mapstateEnemyselectionEditkillzoneenemyselection.EditKillZoneEnemySelection;
    type EditKillZoneEnemySelection = mapstateEnemyselectionEditkillzoneenemyselection.EditKillZoneEnemySelection;

    // mapstate/enemyselection/enemyforcescheckpointenemyselection.ts
    var EnemyForcesCheckpointEnemySelection: typeof mapstateEnemyselectionEnemyforcescheckpointenemyselection.EnemyForcesCheckpointEnemySelection;
    type EnemyForcesCheckpointEnemySelection = mapstateEnemyselectionEnemyforcescheckpointenemyselection.EnemyForcesCheckpointEnemySelection;

    // mapstate/enemyselection/enemypatrolenemyselection.ts
    var EnemyPatrolEnemySelection: typeof mapstateEnemyselectionEnemypatrolenemyselection.EnemyPatrolEnemySelection;
    type EnemyPatrolEnemySelection = mapstateEnemyselectionEnemypatrolenemyselection.EnemyPatrolEnemySelection;

    // mapstate/enemyselection/enemymultieditenemyselection.ts
    var EnemyMultiEditEnemySelection: typeof mapstateEnemyselectionEnemymultieditenemyselection.EnemyMultiEditEnemySelection;
    type EnemyMultiEditEnemySelection = mapstateEnemyselectionEnemymultieditenemyselection.EnemyMultiEditEnemySelection;

    // mapstate/enemyselection/mdtenemyselection.ts
    var MDTEnemySelection: typeof mapstateEnemyselectionMdtenemyselection.MDTEnemySelection;
    type MDTEnemySelection = mapstateEnemyselectionMdtenemyselection.MDTEnemySelection;

    // mapstate/enemyselection/selectkillzoneenemyselectionoverpull.ts
    var SelectKillZoneEnemySelectionOverpull: typeof mapstateEnemyselectionSelectkillzoneenemyselectionoverpull.SelectKillZoneEnemySelectionOverpull;
    type SelectKillZoneEnemySelectionOverpull = mapstateEnemyselectionSelectkillzoneenemyselectionoverpull.SelectKillZoneEnemySelectionOverpull;

    // mapstate/enemyselection/viewkillzoneenemyselection.ts
    var ViewKillZoneEnemySelection: typeof mapstateEnemyselectionViewkillzoneenemyselection.ViewKillZoneEnemySelection;
    type ViewKillZoneEnemySelection = mapstateEnemyselectionViewkillzoneenemyselection.ViewKillZoneEnemySelection;

    // enemyvisuals/canvas/enemycanvasstyleprobe.ts
    var EnemyCanvasStyleProbe: typeof enemyvisualsCanvasEnemycanvasstyleprobe.EnemyCanvasStyleProbe;
    type EnemyCanvasStyleProbe = enemyvisualsCanvasEnemycanvasstyleprobe.EnemyCanvasStyleProbe;

    // enemyvisuals/canvas/enemycanvasspritecache.ts
    var EnemyCanvasSpriteCache: typeof enemyvisualsCanvasEnemycanvasspritecache.EnemyCanvasSpriteCache;
    type EnemyCanvasSpriteCache = enemyvisualsCanvasEnemycanvasspritecache.EnemyCanvasSpriteCache;

    // enemyvisuals/canvas/enemypath.ts
    var EnemyPath: typeof enemyvisualsCanvasEnemypath.EnemyPath;
    var EnemyCanvasRenderer: typeof enemyvisualsCanvasEnemypath.EnemyCanvasRenderer;
    var EnemyCanvasLayerGroup: typeof enemyvisualsCanvasEnemypath.EnemyCanvasLayerGroup;

    // enemyvisuals/enemyvisual.ts
    var EnemyVisual: typeof enemyvisualsEnemyvisual.EnemyVisual;
    type EnemyVisual = enemyvisualsEnemyvisual.EnemyVisual;

    // enemyvisuals/enemyvisualicon.ts
    var EnemyVisualIcon: typeof enemyvisualsEnemyvisualicon.EnemyVisualIcon;
    type EnemyVisualIcon = enemyvisualsEnemyvisualicon.EnemyVisualIcon;

    // enemyvisuals/enemyvisualmain.ts
    var EnemyVisualMain: typeof enemyvisualsEnemyvisualmain.EnemyVisualMain;
    type EnemyVisualMain = enemyvisualsEnemyvisualmain.EnemyVisualMain;

    // enemyvisuals/enemyvisualmainenemyclass.ts
    var EnemyVisualMainEnemyClass: typeof enemyvisualsEnemyvisualmainenemyclass.EnemyVisualMainEnemyClass;
    type EnemyVisualMainEnemyClass = enemyvisualsEnemyvisualmainenemyclass.EnemyVisualMainEnemyClass;

    // enemyvisuals/enemyvisualmainenemyforces.ts
    var EnemyVisualMainEnemyForces: typeof enemyvisualsEnemyvisualmainenemyforces.EnemyVisualMainEnemyForces;
    type EnemyVisualMainEnemyForces = enemyvisualsEnemyvisualmainenemyforces.EnemyVisualMainEnemyForces;

    // enemyvisuals/enemyvisualmainenemygroup.ts
    var EnemyVisualMainEnemyGroup: typeof enemyvisualsEnemyvisualmainenemygroup.EnemyVisualMainEnemyGroup;
    type EnemyVisualMainEnemyGroup = enemyvisualsEnemyvisualmainenemygroup.EnemyVisualMainEnemyGroup;

    // enemyvisuals/enemyvisualmainenemyportrait.ts
    var EnemyVisualMainEnemyPortrait: typeof enemyvisualsEnemyvisualmainenemyportrait.EnemyVisualMainEnemyPortrait;
    type EnemyVisualMainEnemyPortrait = enemyvisualsEnemyvisualmainenemyportrait.EnemyVisualMainEnemyPortrait;

    // enemyvisuals/enemyvisualmainenemyskippable.ts
    var EnemyVisualMainEnemySkippable: typeof enemyvisualsEnemyvisualmainenemyskippable.EnemyVisualMainEnemySkippable;
    type EnemyVisualMainEnemySkippable = enemyvisualsEnemyvisualmainenemyskippable.EnemyVisualMainEnemySkippable;

    // enemyvisuals/enemyvisualmainenemyworth.ts
    var EnemyVisualMainEnemyWorth: typeof enemyvisualsEnemyvisualmainenemyworth.EnemyVisualMainEnemyWorth;
    type EnemyVisualMainEnemyWorth = enemyvisualsEnemyvisualmainenemyworth.EnemyVisualMainEnemyWorth;

    // enemyvisuals/enemyvisualmainmdt.ts
    var EnemyVisualMainMDT: typeof enemyvisualsEnemyvisualmainmdt.EnemyVisualMainMDT;
    type EnemyVisualMainMDT = enemyvisualsEnemyvisualmainmdt.EnemyVisualMainMDT;

    // enemyvisuals/enemyvisualmainnpctype.ts
    var EnemyVisualMainNpcType: typeof enemyvisualsEnemyvisualmainnpctype.EnemyVisualMainNpcType;
    type EnemyVisualMainNpcType = enemyvisualsEnemyvisualmainnpctype.EnemyVisualMainNpcType;

    // enemyvisuals/modifiers/modifier.ts
    var EnemyVisualModifier: typeof enemyvisualsModifiersModifier.EnemyVisualModifier;
    type EnemyVisualModifier = enemyvisualsModifiersModifier.EnemyVisualModifier;

    // enemyvisuals/modifiers/modifierraidmarker.ts
    var EnemyVisualModifierRaidMarker: typeof enemyvisualsModifiersModifierraidmarker.EnemyVisualModifierRaidMarker;
    type EnemyVisualModifierRaidMarker = enemyvisualsModifiersModifierraidmarker.EnemyVisualModifierRaidMarker;

    // enemyvisuals/modifiers/modifierteeming.ts
    var EnemyVisualModifierTeeming: typeof enemyvisualsModifiersModifierteeming.EnemyVisualModifierTeeming;
    type EnemyVisualModifierTeeming = enemyvisualsModifiersModifierteeming.EnemyVisualModifierTeeming;

    // enemyvisuals/modifiers/modifiertruesight.ts
    var EnemyVisualModifierTruesight: typeof enemyvisualsModifiersModifiertruesight.EnemyVisualModifierTruesight;
    type EnemyVisualModifierTruesight = enemyvisualsModifiersModifiertruesight.EnemyVisualModifierTruesight;

    // mapcontrols/mapcontrol.ts
    var MapControl: typeof mapcontrolsMapcontrol.MapControl;
    type MapControl = mapcontrolsMapcontrol.MapControl;

    // mapcontrols/addisplaycontrols.ts
    var AdDisplayControls: typeof mapcontrolsAddisplaycontrols.AdDisplayControls;
    type AdDisplayControls = mapcontrolsAddisplaycontrols.AdDisplayControls;

    // mapcontrols/drawcontrols.ts
    var _originalCreateMiddleMarker: typeof mapcontrolsDrawcontrols._originalCreateMiddleMarker;
    var _originalFireEdit: typeof mapcontrolsDrawcontrols._originalFireEdit;
    var _originalOnMarkerClick: typeof mapcontrolsDrawcontrols._originalOnMarkerClick;
    var _originalCheckDisabled: typeof mapcontrolsDrawcontrols._originalCheckDisabled;
    var _withActionIcons: typeof mapcontrolsDrawcontrols._withActionIcons;
    var _originalDrawGetActions: typeof mapcontrolsDrawcontrols._originalDrawGetActions;
    var _originalEditGetActions: typeof mapcontrolsDrawcontrols._originalEditGetActions;
    var DrawControls: typeof mapcontrolsDrawcontrols.DrawControls;
    type DrawControls = mapcontrolsDrawcontrols.DrawControls;

    // mapcontrols/dungeonspeedrunrequirednpcscontrols.ts
    var DungeonSpeedrunRequiredNpcsControls: typeof mapcontrolsDungeonspeedrunrequirednpcscontrols.DungeonSpeedrunRequiredNpcsControls;
    type DungeonSpeedrunRequiredNpcsControls = mapcontrolsDungeonspeedrunrequirednpcscontrols.DungeonSpeedrunRequiredNpcsControls;

    // mapcontrols/echocontrols.ts
    var EchoControls: typeof mapcontrolsEchocontrols.EchoControls;
    type EchoControls = mapcontrolsEchocontrols.EchoControls;

    // mapcontrols/enemyforcescontrols.ts
    var EnemyForcesControls: typeof mapcontrolsEnemyforcescontrols.EnemyForcesControls;
    type EnemyForcesControls = mapcontrolsEnemyforcescontrols.EnemyForcesControls;

    // mapcontrols/enemyvisualcontrols.ts
    var EnemyVisualControls: typeof mapcontrolsEnemyvisualcontrols.EnemyVisualControls;
    type EnemyVisualControls = mapcontrolsEnemyvisualcontrols.EnemyVisualControls;

    // mapcontrols/factiondisplaycontrols.ts
    var FactionDisplayControls: typeof mapcontrolsFactiondisplaycontrols.FactionDisplayControls;
    type FactionDisplayControls = mapcontrolsFactiondisplaycontrols.FactionDisplayControls;

    // admin/enemyattaching.ts
    var EnemyAttaching: typeof adminEnemyattaching.EnemyAttaching;
    type EnemyAttaching = adminEnemyattaching.EnemyAttaching;

    // admin/adminenemyconnections.ts
    var AdminEnemyConnections: typeof adminAdminenemyconnections.AdminEnemyConnections;
    type AdminEnemyConnections = adminAdminenemyconnections.AdminEnemyConnections;

    // admin/admindungeonmap.ts
    var AdminDungeonMap: typeof adminAdmindungeonmap.AdminDungeonMap;
    type AdminDungeonMap = adminAdmindungeonmap.AdminDungeonMap;

    // admin/adminenemy.ts
    var AdminEnemy: typeof adminAdminenemy.AdminEnemy;
    type AdminEnemy = adminAdminenemy.AdminEnemy;

    // admin/adminenemymultiedit.ts
    var ENEMY_MULTI_SELECT_DRAWN_EVENT: typeof adminAdminenemymultiedit.ENEMY_MULTI_SELECT_DRAWN_EVENT;
    var ENEMY_MULTI_EDIT_POPUP_ID: typeof adminAdminenemymultiedit.ENEMY_MULTI_EDIT_POPUP_ID;
    var AdminEnemyMultiEdit: typeof adminAdminenemymultiedit.AdminEnemyMultiEdit;
    type AdminEnemyMultiEdit = adminAdminenemymultiedit.AdminEnemyMultiEdit;

    // admin/adminenemypack.ts
    var AdminEnemyPack: typeof adminAdminenemypack.AdminEnemyPack;
    type AdminEnemyPack = adminAdminenemypack.AdminEnemyPack;

    // admin/adminenemypatrol.ts
    var AdminEnemyPatrol: typeof adminAdminenemypatrol.AdminEnemyPatrol;
    type AdminEnemyPatrol = adminAdminenemypatrol.AdminEnemyPatrol;

    // admin/adminfloorunion.ts
    var LeafletIconFloorUnion: typeof adminAdminfloorunion.LeafletIconFloorUnion;
    var FloorUnion: typeof adminAdminfloorunion.FloorUnion;
    type FloorUnion = adminAdminfloorunion.FloorUnion;

    // admin/adminfloorunionarea.ts
    var FloorUnionArea: typeof adminAdminfloorunionarea.FloorUnionArea;
    type FloorUnionArea = adminAdminfloorunionarea.FloorUnionArea;

    // admin/admindrawcontrols.ts
    var AdminDrawControls: typeof adminAdmindrawcontrols.AdminDrawControls;
    type AdminDrawControls = adminAdmindrawcontrols.AdminDrawControls;

    // admin/adminpanelcontrols.ts
    var PRECISION: typeof adminAdminpanelcontrols.PRECISION;
    var AdminPanelControls: typeof adminAdminpanelcontrols.AdminPanelControls;
    type AdminPanelControls = adminAdminpanelcontrols.AdminPanelControls;

    // admin/admindungeonfloorswitchmarker.ts
    var AdminDungeonFloorSwitchMarker: typeof adminAdmindungeonfloorswitchmarker.AdminDungeonFloorSwitchMarker;
    type AdminDungeonFloorSwitchMarker = adminAdmindungeonfloorswitchmarker.AdminDungeonFloorSwitchMarker;

    // admin/admindungeonstart.ts
    var AdminDungeonStart: typeof adminAdmindungeonstart.AdminDungeonStart;
    type AdminDungeonStart = adminAdmindungeonstart.AdminDungeonStart;

    // admin/admindungeontransport.ts
    var AdminDungeonTransport: typeof adminAdmindungeontransport.AdminDungeonTransport;
    type AdminDungeonTransport = adminAdmindungeontransport.AdminDungeonTransport;

    // admin/adminmapicon.ts
    var AdminMapIcon: typeof adminAdminmapicon.AdminMapIcon;
    type AdminMapIcon = adminAdminmapicon.AdminMapIcon;

    // admin/adminmountablearea.ts
    var AdminMountableArea: typeof adminAdminmountablearea.AdminMountableArea;
    type AdminMountableArea = adminAdminmountablearea.AdminMountableArea;

    // admin/adminenemyforcescheckpoint.ts
    var AdminEnemyForcesCheckpoint: typeof adminAdminenemyforcescheckpoint.AdminEnemyForcesCheckpoint;
    type AdminEnemyForcesCheckpoint = adminAdminenemyforcescheckpoint.AdminEnemyForcesCheckpoint;

    // inline/inlinecode.ts
    var InlineCode: typeof inlineInlinecode.InlineCode;
    type InlineCode = inlineInlinecode.InlineCode;

    // inline/inlinecodeajaxbatchprocessor.ts
    var InlineCodeAjaxBatchProcessor: typeof inlineInlinecodeajaxbatchprocessor.InlineCodeAjaxBatchProcessor;
    type InlineCodeAjaxBatchProcessor = inlineInlinecodeajaxbatchprocessor.InlineCodeAjaxBatchProcessor;

    // inline/admin/npchealth/edit.ts
    var AdminNpcHealthEdit: typeof inlineAdminNpcHealthEdit.AdminNpcHealthEdit;
    type AdminNpcHealthEdit = inlineAdminNpcHealthEdit.AdminNpcHealthEdit;

    // inline/admin/tools/combatlog/rundata.ts
    var AdminToolsCombatLogRunData: typeof inlineAdminToolsCombatLogRunData.AdminToolsCombatLogRunData;
    type AdminToolsCombatLogRunData = inlineAdminToolsCombatLogRunData.AdminToolsCombatLogRunData;

    // inline/admin/tools/database/orphanaudit.ts
    var AdminToolsDatabaseOrphanAudit: typeof inlineAdminToolsDatabaseOrphanAudit.AdminToolsDatabaseOrphanAudit;
    type AdminToolsDatabaseOrphanAudit = inlineAdminToolsDatabaseOrphanAudit.AdminToolsDatabaseOrphanAudit;

    // inline/admin/tools/dungeonroute/generatetestroutes.ts
    var AdminToolsDungeonRouteGenerateTestRoutes: typeof inlineAdminToolsDungeonRouteGenerateTestRoutes.AdminToolsDungeonRouteGenerateTestRoutes;
    type AdminToolsDungeonRouteGenerateTestRoutes = inlineAdminToolsDungeonRouteGenerateTestRoutes.AdminToolsDungeonRouteGenerateTestRoutes;

    // inline/admin/tools/notifications/list.ts
    var AdminToolsNotificationsList: typeof inlineAdminToolsNotificationsList.AdminToolsNotificationsList;
    type AdminToolsNotificationsList = inlineAdminToolsNotificationsList.AdminToolsNotificationsList;

    // inline/admin/tools/telemetry.ts
    var AdminToolsTelemetry: typeof inlineAdminToolsTelemetry.AdminToolsTelemetry;
    type AdminToolsTelemetry = inlineAdminToolsTelemetry.AdminToolsTelemetry;

    // inline/base/searchinlinebase.ts
    var SearchInlineBase: typeof inlineBaseSearchinlinebase.SearchInlineBase;
    type SearchInlineBase = inlineBaseSearchinlinebase.SearchInlineBase;

    // inline/base/searchinlineheatmapbase.ts
    var SearchInlineHeatmapBase: typeof inlineBaseSearchinlineheatmapbase.SearchInlineHeatmapBase;
    type SearchInlineHeatmapBase = inlineBaseSearchinlineheatmapbase.SearchInlineHeatmapBase;

    // inline/collection/view.ts
    var CollectionView: typeof inlineCollectionView.CollectionView;
    type CollectionView = inlineCollectionView.CollectionView;

    // inline/common/collection/addtocollection.ts
    var CommonCollectionAddToCollection: typeof inlineCommonCollectionAddToCollection.CommonCollectionAddToCollection;
    type CommonCollectionAddToCollection = inlineCommonCollectionAddToCollection.CommonCollectionAddToCollection;

    // inline/common/collection/addtocollectionrow.ts
    var AddToCollectionRow: typeof inlineCommonCollectionAddToCollectionrow.AddToCollectionRow;
    type AddToCollectionRow = inlineCommonCollectionAddToCollectionrow.AddToCollectionRow;

    // inline/common/collection/details.ts
    var CommonCollectionDetails: typeof inlineCommonCollectionDetails.CommonCollectionDetails;
    type CommonCollectionDetails = inlineCommonCollectionDetails.CommonCollectionDetails;

    // inline/common/collection/publishroutesconfirm.ts
    var CommonCollectionPublishRoutesConfirm: typeof inlineCommonCollectionPublishRoutesConfirm.CommonCollectionPublishRoutesConfirm;
    type CommonCollectionPublishRoutesConfirm = inlineCommonCollectionPublishRoutesConfirm.CommonCollectionPublishRoutesConfirm;

    // inline/common/collection/routes.ts
    var CommonCollectionRoutes: typeof inlineCommonCollectionRoutes.CommonCollectionRoutes;
    type CommonCollectionRoutes = inlineCommonCollectionRoutes.CommonCollectionRoutes;

    // inline/common/drawer/drawerdialog.ts
    var DrawerDialog: typeof inlineCommonDrawerDrawerdialog.DrawerDialog;
    type DrawerDialog = inlineCommonDrawerDrawerdialog.DrawerDialog;

    // inline/common/dungeonroute/coverage/affixgroup.ts
    var CommonDungeonRouteCoverageAffixGroup: typeof inlineCommonDungeonRouteCoverageAffixGroup.CommonDungeonRouteCoverageAffixGroup;
    type CommonDungeonRouteCoverageAffixGroup = inlineCommonDungeonRouteCoverageAffixGroup.CommonDungeonRouteCoverageAffixGroup;

    // inline/common/dungeonroute/create/dungeondifficultyselect.ts
    var CommonDungeonRouteCreateDungeonDifficultySelect: typeof inlineCommonDungeonRouteCreateDungeonDifficultySelect.CommonDungeonRouteCreateDungeonDifficultySelect;
    type CommonDungeonRouteCreateDungeonDifficultySelect = inlineCommonDungeonRouteCreateDungeonDifficultySelect.CommonDungeonRouteCreateDungeonDifficultySelect;

    // inline/common/dungeonroute/create/dungeonstartselect.ts
    var CommonDungeonRouteCreateDungeonStartSelect: typeof inlineCommonDungeonRouteCreateDungeonStartSelect.CommonDungeonRouteCreateDungeonStartSelect;
    type CommonDungeonRouteCreateDungeonStartSelect = inlineCommonDungeonRouteCreateDungeonStartSelect.CommonDungeonRouteCreateDungeonStartSelect;

    // inline/common/dungeonroute/handlers/carouselhandler.ts
    var CarouselHandler: typeof inlineCommonDungeonrouteHandlersCarouselhandler.CarouselHandler;
    type CarouselHandler = inlineCommonDungeonrouteHandlersCarouselhandler.CarouselHandler;

    // inline/common/dungeonroute/handlers/itemlevelhandler.ts
    var ItemLevelHandler: typeof inlineCommonDungeonrouteHandlersItemlevelhandler.ItemLevelHandler;
    type ItemLevelHandler = inlineCommonDungeonrouteHandlersItemlevelhandler.ItemLevelHandler;

    // inline/common/dungeonroute/handlers/keylevelhandler.ts
    var KeyLevelHandler: typeof inlineCommonDungeonrouteHandlersKeylevelhandler.KeyLevelHandler;
    type KeyLevelHandler = inlineCommonDungeonrouteHandlersKeylevelhandler.KeyLevelHandler;

    // inline/common/dungeonroute/handlers/minsamplesrequiredhandler.ts
    var MinSamplesRequiredHandler: typeof inlineCommonDungeonrouteHandlersMinsamplesrequiredhandler.MinSamplesRequiredHandler;
    type MinSamplesRequiredHandler = inlineCommonDungeonrouteHandlersMinsamplesrequiredhandler.MinSamplesRequiredHandler;

    // inline/common/dungeonroute/handlers/playerdeathshandler.ts
    var PlayerDeathsHandler: typeof inlineCommonDungeonrouteHandlersPlayerdeathshandler.PlayerDeathsHandler;
    type PlayerDeathsHandler = inlineCommonDungeonrouteHandlersPlayerdeathshandler.PlayerDeathsHandler;

    // inline/common/dungeonroute/picker.ts
    var CommonDungeonRoutePicker: typeof inlineCommonDungeonRoutePicker.CommonDungeonRoutePicker;
    type CommonDungeonRoutePicker = inlineCommonDungeonRoutePicker.CommonDungeonRoutePicker;

    // inline/common/dungeonroute/pickerdungeonroute.ts
    var PickerDungeonRoute: typeof inlineCommonDungeonRoutePickerdungeonroute.PickerDungeonRoute;
    type PickerDungeonRoute = inlineCommonDungeonRoutePickerdungeonroute.PickerDungeonRoute;

    // inline/common/dungeonroute/publish.ts
    var CommonDungeonRoutePublish: typeof inlineCommonDungeonRoutePublish.CommonDungeonRoutePublish;
    type CommonDungeonRoutePublish = inlineCommonDungeonRoutePublish.CommonDungeonRoutePublish;

    // inline/common/dungeonroute/report.ts
    var CommonDungeonRouteReport: typeof inlineCommonDungeonRouteReport.CommonDungeonRouteReport;
    type CommonDungeonRouteReport = inlineCommonDungeonRouteReport.CommonDungeonRouteReport;

    // inline/common/dungeonroute/share.ts
    var CommonDungeonRouteShare: typeof inlineCommonDungeonRouteShare.CommonDungeonRouteShare;
    type CommonDungeonRouteShare = inlineCommonDungeonRouteShare.CommonDungeonRouteShare;

    // inline/common/dungeonroute/simulate.ts
    var CommonDungeonRouteSimulate: typeof inlineCommonDungeonRouteSimulate.CommonDungeonRouteSimulate;
    type CommonDungeonRouteSimulate = inlineCommonDungeonRouteSimulate.CommonDungeonRouteSimulate;

    // inline/common/forms/authform.ts
    var CommonFormsAuthForm: typeof inlineCommonFormsAuthForm.CommonFormsAuthForm;
    type CommonFormsAuthForm = inlineCommonFormsAuthForm.CommonFormsAuthForm;

    // inline/common/forms/createbase.ts
    var CommonFormsCreateBase: typeof inlineCommonFormsCreateBase.CommonFormsCreateBase;
    type CommonFormsCreateBase = inlineCommonFormsCreateBase.CommonFormsCreateBase;

    // inline/common/forms/createroute.ts
    var CommonFormsCreateRoute: typeof inlineCommonFormsCreateRoute.CommonFormsCreateRoute;
    type CommonFormsCreateRoute = inlineCommonFormsCreateRoute.CommonFormsCreateRoute;

    // inline/common/forms/createroutetemporary.ts
    var CommonFormsCreateRouteTemporary: typeof inlineCommonFormsCreateRouteTemporary.CommonFormsCreateRouteTemporary;
    type CommonFormsCreateRouteTemporary = inlineCommonFormsCreateRouteTemporary.CommonFormsCreateRouteTemporary;

    // inline/common/forms/mdtimport.ts
    var CommonFormsMdtImport: typeof inlineCommonFormsMdtImport.CommonFormsMdtImport;
    type CommonFormsMdtImport = inlineCommonFormsMdtImport.CommonFormsMdtImport;

    // inline/common/forms/modalswap.ts
    var CommonFormsModalSwap: typeof inlineCommonFormsModalSwap.CommonFormsModalSwap;
    type CommonFormsModalSwap = inlineCommonFormsModalSwap.CommonFormsModalSwap;

    // inline/common/forms/orderedselect.ts
    var CommonFormsOrderedSelect: typeof inlineCommonFormsOrderedSelect.CommonFormsOrderedSelect;
    type CommonFormsOrderedSelect = inlineCommonFormsOrderedSelect.CommonFormsOrderedSelect;

    // inline/common/forms/passwordinput.ts
    var CommonFormsPasswordInput: typeof inlineCommonFormsPasswordInput.CommonFormsPasswordInput;
    type CommonFormsPasswordInput = inlineCommonFormsPasswordInput.CommonFormsPasswordInput;

    // inline/common/forms/shared/levelSliderInitializer.ts
    var LevelSliderInitializer: typeof inlineCommonFormsSharedLevelSliderInitializer.LevelSliderInitializer;
    type LevelSliderInitializer = inlineCommonFormsSharedLevelSliderInitializer.LevelSliderInitializer;

    // inline/common/general/dungeonsheet.ts
    var DungeonSheet: typeof inlineCommonGeneralDungeonsheet.DungeonSheet;
    type DungeonSheet = inlineCommonGeneralDungeonsheet.DungeonSheet;

    // inline/common/general/dungeonstrip.ts
    var DungeonStrip: typeof inlineCommonGeneralDungeonstrip.DungeonStrip;
    type DungeonStrip = inlineCommonGeneralDungeonstrip.DungeonStrip;

    // inline/common/general/menuitemsanchor.js
    var CommonGeneralMenuItemsAnchor: typeof inlineCommonGeneralMenuItemsAnchor.CommonGeneralMenuItemsAnchor;
    type CommonGeneralMenuItemsAnchor = inlineCommonGeneralMenuItemsAnchor.CommonGeneralMenuItemsAnchor;

    // inline/common/general/siteheader.ts
    var shouldShrinkHeader: typeof inlineCommonGeneralSiteHeader.shouldShrinkHeader;
    var calculateNavbarCollapseMaxHeight: typeof inlineCommonGeneralSiteHeader.calculateNavbarCollapseMaxHeight;
    var HEADER_IMAGE_FALLBACK_SRC: typeof inlineCommonGeneralSiteHeader.HEADER_IMAGE_FALLBACK_SRC;
    var installHeaderImageFallback: typeof inlineCommonGeneralSiteHeader.installHeaderImageFallback;
    var installSkipLink: typeof inlineCommonGeneralSiteHeader.installSkipLink;
    var CommonGeneralSiteHeader: typeof inlineCommonGeneralSiteHeader.CommonGeneralSiteHeader;
    type CommonGeneralSiteHeader = inlineCommonGeneralSiteHeader.CommonGeneralSiteHeader;

    // inline/common/group/affixes.ts
    var CommonGroupAffixes: typeof inlineCommonGroupAffixes.CommonGroupAffixes;
    type CommonGroupAffixes = inlineCommonGroupAffixes.CommonGroupAffixes;

    // inline/common/group/composition.ts
    var CommonGroupComposition: typeof inlineCommonGroupComposition.CommonGroupComposition;
    type CommonGroupComposition = inlineCommonGroupComposition.CommonGroupComposition;

    // inline/common/maps/combatlogrouteenemyfailures.ts
    var CommonMapsCombatLogRouteEnemyFailures: typeof inlineCommonMapsCombatLogRouteEnemyFailures.CommonMapsCombatLogRouteEnemyFailures;
    type CommonMapsCombatLogRouteEnemyFailures = inlineCommonMapsCombatLogRouteEnemyFailures.CommonMapsCombatLogRouteEnemyFailures;

    // inline/common/maps/combatlogrouteenemyresolutions.ts
    var CommonMapsCombatLogRouteEnemyResolutions: typeof inlineCommonMapsCombatLogRouteEnemyResolutions.CommonMapsCombatLogRouteEnemyResolutions;
    type CommonMapsCombatLogRouteEnemyResolutions = inlineCommonMapsCombatLogRouteEnemyResolutions.CommonMapsCombatLogRouteEnemyResolutions;

    // inline/common/maps/copymdtstring.ts
    var CommonMapsCopyMdtString: typeof inlineCommonMapsCopyMdtString.CommonMapsCopyMdtString;
    type CommonMapsCopyMdtString = inlineCommonMapsCopyMdtString.CommonMapsCopyMdtString;

    // inline/common/maps/dungeonroutecompare.ts
    var CommonMapsDungeonRouteCompare: typeof inlineCommonMapsDungeonRouteCompare.CommonMapsDungeonRouteCompare;
    type CommonMapsDungeonRouteCompare = inlineCommonMapsDungeonRouteCompare.CommonMapsDungeonRouteCompare;

    // inline/common/maps/dungeonroutesearchsidebar.ts
    var CommonMapsDungeonRouteSearchSidebar: typeof inlineCommonMapsDungeonRouteSearchSidebar.CommonMapsDungeonRouteSearchSidebar;
    type CommonMapsDungeonRouteSearchSidebar = inlineCommonMapsDungeonRouteSearchSidebar.CommonMapsDungeonRouteSearchSidebar;

    // inline/common/maps/editsidebar/pullworkbench.ts
    var PullWorkBench: typeof inlineCommonMapsEditsidebarPullworkbench.PullWorkBench;
    type PullWorkBench = inlineCommonMapsEditsidebarPullworkbench.PullWorkBench;

    // inline/common/maps/editsidebar/settingstab.ts
    var SettingsTab: typeof inlineCommonMapsEditsidebarSettingstab.SettingsTab;
    type SettingsTab = inlineCommonMapsEditsidebarSettingstab.SettingsTab;

    // inline/common/maps/editsidebar/settingstabmap.ts
    var SettingsTabMap: typeof inlineCommonMapsEditsidebarSettingstabmap.SettingsTabMap;
    type SettingsTabMap = inlineCommonMapsEditsidebarSettingstabmap.SettingsTabMap;

    // inline/common/maps/editsidebar/settingstabpull.ts
    var SettingsTabPull: typeof inlineCommonMapsEditsidebarSettingstabpull.SettingsTabPull;
    type SettingsTabPull = inlineCommonMapsEditsidebarSettingstabpull.SettingsTabPull;

    // inline/common/maps/editsidebar/settingstabroute.ts
    var SettingsTabRoute: typeof inlineCommonMapsEditsidebarSettingstabroute.SettingsTabRoute;
    type SettingsTabRoute = inlineCommonMapsEditsidebarSettingstabroute.SettingsTabRoute;

    // inline/common/maps/embedmessageapi.ts
    var CommonMapsEmbedMessageApi: typeof inlineCommonMapsEmbedMessageApi.CommonMapsEmbedMessageApi;
    type CommonMapsEmbedMessageApi = inlineCommonMapsEmbedMessageApi.CommonMapsEmbedMessageApi;

    // inline/common/maps/embedtopbar.ts
    var CommonMapsEmbedTopBar: typeof inlineCommonMapsEmbedTopBar.CommonMapsEmbedTopBar;
    type CommonMapsEmbedTopBar = inlineCommonMapsEmbedTopBar.CommonMapsEmbedTopBar;

    // inline/common/maps/handlers/heatoptionblurhandler.ts
    var HeatOptionBlurHandler: typeof inlineCommonMapsHandlersHeatoptionblurhandler.HeatOptionBlurHandler;
    type HeatOptionBlurHandler = inlineCommonMapsHandlersHeatoptionblurhandler.HeatOptionBlurHandler;

    // inline/common/maps/handlers/heatoptionmaxhandler.ts
    var HeatOptionMaxHandler: typeof inlineCommonMapsHandlersHeatoptionmaxhandler.HeatOptionMaxHandler;
    type HeatOptionMaxHandler = inlineCommonMapsHandlersHeatoptionmaxhandler.HeatOptionMaxHandler;

    // inline/common/maps/handlers/heatoptionmaxzoomhandler.ts
    var HeatOptionMaxZoomHandler: typeof inlineCommonMapsHandlersHeatoptionmaxzoomhandler.HeatOptionMaxZoomHandler;
    type HeatOptionMaxZoomHandler = inlineCommonMapsHandlersHeatoptionmaxzoomhandler.HeatOptionMaxZoomHandler;

    // inline/common/maps/handlers/heatoptionminopacityhandler.ts
    var HeatOptionMinOpacityHandler: typeof inlineCommonMapsHandlersHeatoptionminopacityhandler.HeatOptionMinOpacityHandler;
    type HeatOptionMinOpacityHandler = inlineCommonMapsHandlersHeatoptionminopacityhandler.HeatOptionMinOpacityHandler;

    // inline/common/maps/handlers/heatoptionradiushandler.ts
    var HeatOptionRadiusHandler: typeof inlineCommonMapsHandlersHeatoptionradiushandler.HeatOptionRadiusHandler;
    type HeatOptionRadiusHandler = inlineCommonMapsHandlersHeatoptionradiushandler.HeatOptionRadiusHandler;

    // inline/common/maps/heatmapsearchsidebar.ts
    var CommonMapsHeatmapSearchSidebar: typeof inlineCommonMapsHeatmapSearchSidebar.CommonMapsHeatmapSearchSidebar;
    type CommonMapsHeatmapSearchSidebar = inlineCommonMapsHeatmapSearchSidebar.CommonMapsHeatmapSearchSidebar;

    // inline/common/maps/killzonessidebar.ts
    var CommonMapsKillZonesSidebar: typeof inlineCommonMapsKillZonesSidebar.CommonMapsKillZonesSidebar;
    type CommonMapsKillZonesSidebar = inlineCommonMapsKillZonesSidebar.CommonMapsKillZonesSidebar;

    // inline/common/maps/killzonessidebar/rowelement.ts
    var RowElement: typeof inlineCommonMapsKillZonesSidebarRowelement.RowElement;
    type RowElement = inlineCommonMapsKillZonesSidebarRowelement.RowElement;

    // inline/common/maps/killzonessidebar/rowelementfloorswitch.ts
    var RowElementFloorSwitch: typeof inlineCommonMapsKillZonesSidebarRowelementfloorswitch.RowElementFloorSwitch;
    type RowElementFloorSwitch = inlineCommonMapsKillZonesSidebarRowelementfloorswitch.RowElementFloorSwitch;

    // inline/common/maps/killzonessidebar/rowelementkillzone.ts
    var RowElementKillZone: typeof inlineCommonMapsKillZonesSidebarRowelementkillzone.RowElementKillZone;
    type RowElementKillZone = inlineCommonMapsKillZonesSidebarRowelementkillzone.RowElementKillZone;

    // inline/common/maps/map.ts
    var CommonMapsMap: typeof inlineCommonMapsMap.CommonMapsMap;
    type CommonMapsMap = inlineCommonMapsMap.CommonMapsMap;

    // inline/common/maps/routelegend.ts
    var CommonMapsRouteLegend: typeof inlineCommonMapsRouteLegend.CommonMapsRouteLegend;
    type CommonMapsRouteLegend = inlineCommonMapsRouteLegend.CommonMapsRouteLegend;

    // inline/common/maps/sidebar.ts
    var Sidebar: typeof inlineCommonMapsSidebar.Sidebar;
    type Sidebar = inlineCommonMapsSidebar.Sidebar;

    // inline/common/maps/sidebarnavigation.ts
    var SidebarNavigation: typeof inlineCommonMapsSidebarnavigation.SidebarNavigation;
    type SidebarNavigation = inlineCommonMapsSidebarnavigation.SidebarNavigation;

    // inline/common/modal/mappingversion.ts
    var CommonModalMappingVersion: typeof inlineCommonModalMappingVersion.CommonModalMappingVersion;
    type CommonModalMappingVersion = inlineCommonModalMappingVersion.CommonModalMappingVersion;

    // inline/common/modal/mdtimportoverwrite.ts
    var CommonModalMdtImportOverwrite: typeof inlineCommonModalMdtImportOverwrite.CommonModalMdtImportOverwrite;
    type CommonModalMdtImportOverwrite = inlineCommonModalMdtImportOverwrite.CommonModalMdtImportOverwrite;

    // inline/common/search/filters/filter.ts
    var SearchFilter: typeof inlineCommonSearchFiltersFilter.SearchFilter;
    type SearchFilter = inlineCommonSearchFiltersFilter.SearchFilter;

    // inline/common/search/filters/filterexcludedenemies.ts
    var SearchFilterExcludedEnemies: typeof inlineCommonSearchFiltersFilterexcludedenemies.SearchFilterExcludedEnemies;
    type SearchFilterExcludedEnemies = inlineCommonSearchFiltersFilterexcludedenemies.SearchFilterExcludedEnemies;

    // inline/common/search/filters/filterimageselect.ts
    var SearchFilterImageSelect: typeof inlineCommonSearchFiltersFilterimageselect.SearchFilterImageSelect;
    type SearchFilterImageSelect = inlineCommonSearchFiltersFilterimageselect.SearchFilterImageSelect;

    // inline/common/search/filters/filterimageselectaffixes.ts
    var SearchFilterAffixes: typeof inlineCommonSearchFiltersFilterimageselectaffixes.SearchFilterAffixes;
    type SearchFilterAffixes = inlineCommonSearchFiltersFilterimageselectaffixes.SearchFilterAffixes;

    // inline/common/search/filters/filterincludedenemies.ts
    var SearchFilterIncludedEnemies: typeof inlineCommonSearchFiltersFilterincludedenemies.SearchFilterIncludedEnemies;
    type SearchFilterIncludedEnemies = inlineCommonSearchFiltersFilterincludedenemies.SearchFilterIncludedEnemies;

    // inline/common/search/filters/filterinput.ts
    var SearchFilterInput: typeof inlineCommonSearchFiltersFilterinput.SearchFilterInput;
    type SearchFilterInput = inlineCommonSearchFiltersFilterinput.SearchFilterInput;

    // inline/common/search/filters/filterinputchange.ts
    var SearchFilterInputChange: typeof inlineCommonSearchFiltersFilterinputchange.SearchFilterInputChange;
    type SearchFilterInputChange = inlineCommonSearchFiltersFilterinputchange.SearchFilterInputChange;

    // inline/common/search/filters/filterinputduration.ts
    var SearchFilterDuration: typeof inlineCommonSearchFiltersFilterinputduration.SearchFilterDuration;
    type SearchFilterDuration = inlineCommonSearchFiltersFilterinputduration.SearchFilterDuration;

    // inline/common/search/filters/filterinputitemlevel.ts
    var SearchFilterItemLevel: typeof inlineCommonSearchFiltersFilterinputitemlevel.SearchFilterItemLevel;
    type SearchFilterItemLevel = inlineCommonSearchFiltersFilterinputitemlevel.SearchFilterItemLevel;

    // inline/common/search/filters/filterinputkeylevel.ts
    var SearchFilterKeyLevel: typeof inlineCommonSearchFiltersFilterinputkeylevel.SearchFilterKeyLevel;
    type SearchFilterKeyLevel = inlineCommonSearchFiltersFilterinputkeylevel.SearchFilterKeyLevel;

    // inline/common/search/filters/filterinputminsamplesrequired.ts
    var SearchFilterMinSamplesRequired: typeof inlineCommonSearchFiltersFilterinputminsamplesrequired.SearchFilterMinSamplesRequired;
    type SearchFilterMinSamplesRequired = inlineCommonSearchFiltersFilterinputminsamplesrequired.SearchFilterMinSamplesRequired;

    // inline/common/search/filters/filterinputmythiclevel.ts
    var SearchFilterMythicLevel: typeof inlineCommonSearchFiltersFilterinputmythiclevel.SearchFilterMythicLevel;
    type SearchFilterMythicLevel = inlineCommonSearchFiltersFilterinputmythiclevel.SearchFilterMythicLevel;

    // inline/common/search/filters/filterinputplayerdeaths.ts
    var SearchFilterPlayerDeaths: typeof inlineCommonSearchFiltersFilterinputplayerdeaths.SearchFilterPlayerDeaths;
    type SearchFilterPlayerDeaths = inlineCommonSearchFiltersFilterinputplayerdeaths.SearchFilterPlayerDeaths;

    // inline/common/search/filters/filterinputtext.ts
    var SearchFilterInputText: typeof inlineCommonSearchFiltersFilterinputtext.SearchFilterInputText;
    type SearchFilterInputText = inlineCommonSearchFiltersFilterinputtext.SearchFilterInputText;

    // inline/common/search/filters/filterinputtexttitle.ts
    var SearchFilterTitle: typeof inlineCommonSearchFiltersFilterinputtexttitle.SearchFilterTitle;
    type SearchFilterTitle = inlineCommonSearchFiltersFilterinputtexttitle.SearchFilterTitle;

    // inline/common/search/filters/filterinputtextuser.ts
    var SearchFilterUser: typeof inlineCommonSearchFiltersFilterinputtextuser.SearchFilterUser;
    type SearchFilterUser = inlineCommonSearchFiltersFilterinputtextuser.SearchFilterUser;

    // inline/common/search/filters/filterinputweeklyaffixgroups.ts
    var SearchFilterWeeklyAffixGroups: typeof inlineCommonSearchFiltersFilterinputweeklyaffixgroups.SearchFilterWeeklyAffixGroups;
    type SearchFilterWeeklyAffixGroups = inlineCommonSearchFiltersFilterinputweeklyaffixgroups.SearchFilterWeeklyAffixGroups;

    // inline/common/search/filters/filterpassthrough.ts
    var SearchFilterPassThrough: typeof inlineCommonSearchFiltersFilterpassthrough.SearchFilterPassThrough;
    type SearchFilterPassThrough = inlineCommonSearchFiltersFilterpassthrough.SearchFilterPassThrough;

    // inline/common/search/filters/filterradio.ts
    var SearchFilterRadio: typeof inlineCommonSearchFiltersFilterradio.SearchFilterRadio;
    type SearchFilterRadio = inlineCommonSearchFiltersFilterradio.SearchFilterRadio;

    // inline/common/search/filters/filterradiodatatype.ts
    var SearchFilterRadioDataType: typeof inlineCommonSearchFiltersFilterradiodatatype.SearchFilterRadioDataType;
    type SearchFilterRadioDataType = inlineCommonSearchFiltersFilterradiodatatype.SearchFilterRadioDataType;

    // inline/common/search/filters/filterradioeventtype.ts
    var SearchFilterRadioEventType: typeof inlineCommonSearchFiltersFilterradioeventtype.SearchFilterRadioEventType;
    type SearchFilterRadioEventType = inlineCommonSearchFiltersFilterradioeventtype.SearchFilterRadioEventType;

    // inline/common/search/filters/filterradioregion.ts
    var SearchFilterRadioRegion: typeof inlineCommonSearchFiltersFilterradioregion.SearchFilterRadioRegion;
    type SearchFilterRadioRegion = inlineCommonSearchFiltersFilterradioregion.SearchFilterRadioRegion;

    // inline/common/search/filters/filterselect.ts
    var SearchFilterSelect: typeof inlineCommonSearchFiltersFilterselect.SearchFilterSelect;
    type SearchFilterSelect = inlineCommonSearchFiltersFilterselect.SearchFilterSelect;

    // inline/common/search/filters/filterselectclasses.ts
    var SearchFilterClasses: typeof inlineCommonSearchFiltersFilterselectclasses.SearchFilterClasses;
    type SearchFilterClasses = inlineCommonSearchFiltersFilterselectclasses.SearchFilterClasses;

    // inline/common/search/filters/filterselectclassesplayerdeaths.ts
    var SearchFilterClassesPlayerDeaths: typeof inlineCommonSearchFiltersFilterselectclassesplayerdeaths.SearchFilterClassesPlayerDeaths;
    type SearchFilterClassesPlayerDeaths = inlineCommonSearchFiltersFilterselectclassesplayerdeaths.SearchFilterClassesPlayerDeaths;

    // inline/common/search/filters/filterselectplayerspells.ts
    var SearchFilterPlayerSpells: typeof inlineCommonSearchFiltersFilterselectplayerspells.SearchFilterPlayerSpells;
    type SearchFilterPlayerSpells = inlineCommonSearchFiltersFilterselectplayerspells.SearchFilterPlayerSpells;

    // inline/common/search/filters/filterselectspecializations.ts
    var SearchFilterSpecializations: typeof inlineCommonSearchFiltersFilterselectspecializations.SearchFilterSpecializations;
    type SearchFilterSpecializations = inlineCommonSearchFiltersFilterselectspecializations.SearchFilterSpecializations;

    // inline/common/search/filters/filterselectspecializationsplayerdeaths.ts
    var SearchFilterSpecializationsPlayerDeaths: typeof inlineCommonSearchFiltersFilterselectspecializationsplayerdeaths.SearchFilterSpecializationsPlayerDeaths;
    type SearchFilterSpecializationsPlayerDeaths = inlineCommonSearchFiltersFilterselectspecializationsplayerdeaths.SearchFilterSpecializationsPlayerDeaths;

    // inline/common/search/filters/handlers/durationhandler.ts
    var DurationHandler: typeof inlineCommonSearchFiltersHandlersDurationhandler.DurationHandler;
    type DurationHandler = inlineCommonSearchFiltersHandlersDurationhandler.DurationHandler;

    // inline/common/search/searchhandler.ts
    var SearchHandler: typeof inlineCommonSearchSearchhandler.SearchHandler;
    type SearchHandler = inlineCommonSearchSearchhandler.SearchHandler;

    // inline/common/search/searchhandlercombatlogrouteenemyfailures.ts
    var SearchHandlerCombatLogRouteEnemyFailures: typeof inlineCommonSearchSearchhandlercombatlogrouteenemyfailures.SearchHandlerCombatLogRouteEnemyFailures;
    type SearchHandlerCombatLogRouteEnemyFailures = inlineCommonSearchSearchhandlercombatlogrouteenemyfailures.SearchHandlerCombatLogRouteEnemyFailures;

    // inline/common/search/searchhandlercombatlogrouteenemyresolutions.ts
    var SearchHandlerCombatLogRouteEnemyResolutions: typeof inlineCommonSearchSearchhandlercombatlogrouteenemyresolutions.SearchHandlerCombatLogRouteEnemyResolutions;
    type SearchHandlerCombatLogRouteEnemyResolutions = inlineCommonSearchSearchhandlercombatlogrouteenemyresolutions.SearchHandlerCombatLogRouteEnemyResolutions;

    // inline/common/search/searchhandlerdungeonroute.ts
    var SearchHandlerDungeonRoute: typeof inlineCommonSearchSearchhandlerdungeonroute.SearchHandlerDungeonRoute;
    type SearchHandlerDungeonRoute = inlineCommonSearchSearchhandlerdungeonroute.SearchHandlerDungeonRoute;

    // inline/common/search/searchhandlerdungeonroutecategory.ts
    var SearchHandlerDungeonRouteCategory: typeof inlineCommonSearchSearchhandlerdungeonroutecategory.SearchHandlerDungeonRouteCategory;
    type SearchHandlerDungeonRouteCategory = inlineCommonSearchSearchhandlerdungeonroutecategory.SearchHandlerDungeonRouteCategory;

    // inline/common/search/searchhandlerdungeonroutepicker.ts
    var SearchHandlerDungeonRoutePicker: typeof inlineCommonSearchSearchhandlerdungeonroutepicker.SearchHandlerDungeonRoutePicker;
    type SearchHandlerDungeonRoutePicker = inlineCommonSearchSearchhandlerdungeonroutepicker.SearchHandlerDungeonRoutePicker;

    // inline/common/search/searchhandlerdungeonroutesearch.ts
    var SearchHandlerDungeonRouteSearch: typeof inlineCommonSearchSearchhandlerdungeonroutesearch.SearchHandlerDungeonRouteSearch;
    type SearchHandlerDungeonRouteSearch = inlineCommonSearchSearchhandlerdungeonroutesearch.SearchHandlerDungeonRouteSearch;

    // inline/common/search/searchhandlerheatmap.ts
    var SearchHandlerHeatmap: typeof inlineCommonSearchSearchhandlerheatmap.SearchHandlerHeatmap;
    type SearchHandlerHeatmap = inlineCommonSearchSearchhandlerheatmap.SearchHandlerHeatmap;

    // inline/common/search/searchparams.ts
    var SearchParams: typeof inlineCommonSearchSearchparams.SearchParams;
    type SearchParams = inlineCommonSearchSearchparams.SearchParams;

    // inline/common/tag/tagmanager.ts
    var CommonTagTagManager: typeof inlineCommonTagTagManager.CommonTagTagManager;
    type CommonTagTagManager = inlineCommonTagTagManager.CommonTagTagManager;

    // inline/dungeonroute/discover/discover.ts
    var DungeonRouteDiscoverDiscover: typeof inlineDungeonRouteDiscoverDiscover.DungeonRouteDiscoverDiscover;
    type DungeonRouteDiscoverDiscover = inlineDungeonRouteDiscoverDiscover.DungeonRouteDiscoverDiscover;

    // inline/dungeonroute/discover/searchloadmore.ts
    var DungeonRouteDiscoverSearchLoadMore: typeof inlineDungeonRouteDiscoverSearchLoadMore.DungeonRouteDiscoverSearchLoadMore;
    type DungeonRouteDiscoverSearchLoadMore = inlineDungeonRouteDiscoverSearchLoadMore.DungeonRouteDiscoverSearchLoadMore;

    // inline/dungeonroute/discover/thumbnailrefresh.ts
    var ThumbnailRefresh: typeof inlineDungeonrouteDiscoverThumbnailrefresh.ThumbnailRefresh;
    type ThumbnailRefresh = inlineDungeonrouteDiscoverThumbnailrefresh.ThumbnailRefresh;

    // inline/dungeonroute/edit.ts
    var DungeonRouteEdit: typeof inlineDungeonRouteEdit.DungeonRouteEdit;
    type DungeonRouteEdit = inlineDungeonRouteEdit.DungeonRouteEdit;

    // inline/dungeonroute/livesession.ts
    var DungeonRouteLiveSession: typeof inlineDungeonRouteLiveSession.DungeonRouteLiveSession;
    type DungeonRouteLiveSession = inlineDungeonRouteLiveSession.DungeonRouteLiveSession;

    // inline/dungeonroute/table.ts
    var DungeonRouteTable: typeof inlineDungeonRouteTable.DungeonRouteTable;
    type DungeonRouteTable = inlineDungeonRouteTable.DungeonRouteTable;

    // inline/dungeonroute/tabletags.ts
    var DungeonRouteTableTagsHandler: typeof inlineDungeonRouteTabletags.DungeonRouteTableTagsHandler;
    type DungeonRouteTableTagsHandler = inlineDungeonRouteTabletags.DungeonRouteTableTagsHandler;

    // inline/dungeonroute/tableteam.ts
    var DungeonRouteTableTeam: typeof inlineDungeonRouteTableteam.DungeonRouteTableTeam;
    type DungeonRouteTableTeam = inlineDungeonRouteTableteam.DungeonRouteTableTeam;

    // inline/dungeonroute/tableview.ts
    var TableView: typeof inlineDungeonRouteTableview.TableView;
    type TableView = inlineDungeonRouteTableview.TableView;
    var RoutesTableView: typeof inlineDungeonRouteTableview.RoutesTableView;
    type RoutesTableView = inlineDungeonRouteTableview.RoutesTableView;
    var ProfileTableView: typeof inlineDungeonRouteTableview.ProfileTableView;
    type ProfileTableView = inlineDungeonRouteTableview.ProfileTableView;
    var UserProfileTableView: typeof inlineDungeonRouteTableview.UserProfileTableView;
    type UserProfileTableView = inlineDungeonRouteTableview.UserProfileTableView;
    var FavoritesTableView: typeof inlineDungeonRouteTableview.FavoritesTableView;
    type FavoritesTableView = inlineDungeonRouteTableview.FavoritesTableView;
    var TeamTableView: typeof inlineDungeonRouteTableview.TeamTableView;
    type TeamTableView = inlineDungeonRouteTableview.TeamTableView;
    var TeamRoutePublishingTableView: typeof inlineDungeonRouteTableview.TeamRoutePublishingTableView;
    type TeamRoutePublishingTableView = inlineDungeonRouteTableview.TeamRoutePublishingTableView;

    // inline/home/layout.ts
    var HomeLayout: typeof inlineHomeLayout.HomeLayout;
    type HomeLayout = inlineHomeLayout.HomeLayout;

    // inline/layouts/app.ts
    var LayoutsApp: typeof inlineLayoutsApp.LayoutsApp;
    type LayoutsApp = inlineLayoutsApp.LayoutsApp;
    var defaultAjaxErrorFn: typeof inlineLayoutsApp.defaultAjaxErrorFn;
    var guardedAjaxClick: typeof inlineLayoutsApp.guardedAjaxClick;
    var _hideTooltips: typeof inlineLayoutsApp._hideTooltips;
    var refreshTooltips: typeof inlineLayoutsApp.refreshTooltips;
    var toggleTooltips: typeof inlineLayoutsApp.toggleTooltips;
    var _showNotification: typeof inlineLayoutsApp._showNotification;
    var _showConfirm: typeof inlineLayoutsApp._showConfirm;
    var showConfirmYesCancel: typeof inlineLayoutsApp.showConfirmYesCancel;
    var showConfirmFinished: typeof inlineLayoutsApp.showConfirmFinished;
    var showSuccessNotification: typeof inlineLayoutsApp.showSuccessNotification;
    var showUndoableNotification: typeof inlineLayoutsApp.showUndoableNotification;
    var showInfoNotification: typeof inlineLayoutsApp.showInfoNotification;
    var mdtExportAjaxErrorFn: typeof inlineLayoutsApp.mdtExportAjaxErrorFn;
    var showWarningNotification: typeof inlineLayoutsApp.showWarningNotification;
    var showErrorNotification: typeof inlineLayoutsApp.showErrorNotification;

    // inline/layouts/mdt/stringnotices.ts
    var MdtStringNotices: typeof inlineLayoutsMdtStringnotices.MdtStringNotices;
    type MdtStringNotices = inlineLayoutsMdtStringnotices.MdtStringNotices;

    // inline/layouts/mdt/stringnoticeserrors.ts
    var MdtStringNoticesErrors: typeof inlineLayoutsMdtStringnoticeserrors.MdtStringNoticesErrors;
    type MdtStringNoticesErrors = inlineLayoutsMdtStringnoticeserrors.MdtStringNoticesErrors;

    // inline/layouts/mdt/stringnoticeswarnings.ts
    var MdtStringNoticesWarnings: typeof inlineLayoutsMdtStringnoticeswarnings.MdtStringNoticesWarnings;
    type MdtStringNoticesWarnings = inlineLayoutsMdtStringnoticeswarnings.MdtStringNoticesWarnings;

    // inline/modal/active.ts
    var ModalActive: typeof inlineModalActive.ModalActive;
    type ModalActive = inlineModalActive.ModalActive;

    // inline/modal/lazy.ts
    var ModalLazy: typeof inlineModalLazy.ModalLazy;
    type ModalLazy = inlineModalLazy.ModalLazy;

    // inline/profile/edit.ts
    var ProfileEdit: typeof inlineProfileEdit.ProfileEdit;
    type ProfileEdit = inlineProfileEdit.ProfileEdit;

    // inline/profile/edittabs/creator.ts
    var ProfileEditTabsCreator: typeof inlineProfileEditTabsCreator.ProfileEditTabsCreator;
    type ProfileEditTabsCreator = inlineProfileEditTabsCreator.ProfileEditTabsCreator;

    // inline/profile/view.ts
    var ProfileView: typeof inlineProfileView.ProfileView;
    type ProfileView = inlineProfileView.ProfileView;

    // inline/team/edit.ts
    var TeamEdit: typeof inlineTeamEdit.TeamEdit;
    type TeamEdit = inlineTeamEdit.TeamEdit;

    // inline/inlineregistry.ts
    var INLINE_CODE_CLASSES: typeof inlineInlineregistry.INLINE_CODE_CLASSES;

    // inline/inlinemanager.ts
    var InlineManager: typeof inlineInlinemanager.InlineManager;
    type InlineManager = inlineInlinemanager.InlineManager;
}
