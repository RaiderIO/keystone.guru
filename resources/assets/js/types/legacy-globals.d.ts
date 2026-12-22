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
import type * as dungeonmap from '../custom/dungeonmap.js';
import type * as echoEchouser from '../custom/echo/echouser.js';
import type * as echoEchohandler from '../custom/echo/echohandler.js';
import type * as echoMessageMessage from '../custom/echo/message/message.js';
import type * as echoMessageModelmessage from '../custom/echo/message/modelmessage.js';
import type * as echoMessageLivesessionInvite from '../custom/echo/message/listen/livesession/invite.js';
import type * as echoMessageLivesessionRoutereplaced from '../custom/echo/message/listen/livesession/routereplaced.js';
import type * as echoMessageLivesessionState from '../custom/echo/message/listen/livesession/state.js';
import type * as echoMessageLivesessionStop from '../custom/echo/message/listen/livesession/stop.js';
import type * as echoMessageBrushlineChanged from '../custom/echo/message/listen/models/brushline/changed.js';
import type * as echoMessageBrushlineDeleted from '../custom/echo/message/listen/models/brushline/deleted.js';
import type * as echoMessageArrowChanged from '../custom/echo/message/listen/models/arrow/changed.js';
import type * as echoMessageArrowDeleted from '../custom/echo/message/listen/models/arrow/deleted.js';
import type * as echoMessageKillzoneChanged from '../custom/echo/message/listen/models/killzone/changed.js';
import type * as echoMessageKillzoneDeleted from '../custom/echo/message/listen/models/killzone/deleted.js';
import type * as echoMessageMapiconChanged from '../custom/echo/message/listen/models/mapicon/changed.js';
import type * as echoMessageMapiconDeleted from '../custom/echo/message/listen/models/mapicon/deleted.js';
import type * as echoMessageNpcChanged from '../custom/echo/message/listen/models/npc/changed.js';
import type * as echoMessageNpcDeleted from '../custom/echo/message/listen/models/npc/deleted.js';
import type * as echoMessagePathChanged from '../custom/echo/message/listen/models/path/changed.js';
import type * as echoMessagePathDeleted from '../custom/echo/message/listen/models/path/deleted.js';
import type * as echoMessageUsercolorchanged from '../custom/echo/message/listen/usercolorchanged.js';
import type * as echoMessageWhisperViewport from '../custom/echo/message/whisper/viewport.js';
import type * as echoMessageWhisperMouseposition from '../custom/echo/message/whisper/mouseposition.js';
import type * as echoMessageMessagefactory from '../custom/echo/message/messagefactory.js';
import type * as echoMessagehandlerMessagehandler from '../custom/echo/messagehandler/messagehandler.js';
import type * as echoMessagehandlerLivesessionInvite from '../custom/echo/messagehandler/listen/livesession/invite.js';
import type * as echoMessagehandlerLivesessionRoutereplaced from '../custom/echo/messagehandler/listen/livesession/routereplaced.js';
import type * as echoMessagehandlerLivesessionState from '../custom/echo/messagehandler/listen/livesession/state.js';
import type * as echoMessagehandlerLivesessionStop from '../custom/echo/messagehandler/listen/livesession/stop.js';
import type * as echoMessagehandlerBasemodelhandler from '../custom/echo/messagehandler/listen/models/basemodelhandler.js';
import type * as echoMessagehandlerModelchangedhandler from '../custom/echo/messagehandler/listen/models/modelchangedhandler.js';
import type * as echoMessagehandlerModeldeletedhandler from '../custom/echo/messagehandler/listen/models/modeldeletedhandler.js';
import type * as echoMessagehandlerBrushlineChanged from '../custom/echo/messagehandler/listen/models/brushline/changed.js';
import type * as echoMessagehandlerBrushlineDeleted from '../custom/echo/messagehandler/listen/models/brushline/deleted.js';
import type * as echoMessagehandlerArrowChanged from '../custom/echo/messagehandler/listen/models/arrow/changed.js';
import type * as echoMessagehandlerArrowDeleted from '../custom/echo/messagehandler/listen/models/arrow/deleted.js';
import type * as echoMessagehandlerKillzoneChanged from '../custom/echo/messagehandler/listen/models/killzone/changed.js';
import type * as echoMessagehandlerKillzoneDeleted from '../custom/echo/messagehandler/listen/models/killzone/deleted.js';
import type * as echoMessagehandlerMapiconChanged from '../custom/echo/messagehandler/listen/models/mapicon/changed.js';
import type * as echoMessagehandlerMapiconDeleted from '../custom/echo/messagehandler/listen/models/mapicon/deleted.js';
import type * as echoMessagehandlerNpcChanged from '../custom/echo/messagehandler/listen/models/npc/changed.js';
import type * as echoMessagehandlerNpcDeleted from '../custom/echo/messagehandler/listen/models/npc/deleted.js';
import type * as echoMessagehandlerPathChanged from '../custom/echo/messagehandler/listen/models/path/changed.js';
import type * as echoMessagehandlerPathDeleted from '../custom/echo/messagehandler/listen/models/path/deleted.js';
import type * as echoMessagehandlerUsercolorchanged from '../custom/echo/messagehandler/listen/usercolorchanged.js';
import type * as echoMessagehandlerWhisperWhispermessagehandler from '../custom/echo/messagehandler/whisper/whispermessagehandler.js';
import type * as echoMessagehandlerWhisperViewport from '../custom/echo/messagehandler/whisper/viewport.js';
import type * as echoMessagehandlerWhisperMouseposition from '../custom/echo/messagehandler/whisper/mouseposition.js';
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
import type * as adminEnemyattaching from '../custom/admin/enemyattaching.js';
import type * as adminAdminenemyconnections from '../custom/admin/adminenemyconnections.js';
import type * as adminAdmindungeonmap from '../custom/admin/admindungeonmap.js';
import type * as adminAdminenemy from '../custom/admin/adminenemy.js';
import type * as adminAdminenemymultiedit from '../custom/admin/adminenemymultiedit.js';
import type * as adminAdminenemypack from '../custom/admin/adminenemypack.js';
import type * as adminAdminenemypatrol from '../custom/admin/adminenemypatrol.js';
import type * as adminAdminfloorunion from '../custom/admin/adminfloorunion.js';
import type * as adminAdminfloorunionarea from '../custom/admin/adminfloorunionarea.js';
import type * as adminAdmindrawcontrols from '../custom/admin/admindrawcontrols.js';
import type * as adminAdminpanelcontrols from '../custom/admin/adminpanelcontrols.js';
import type * as adminAdmindungeonfloorswitchmarker from '../custom/admin/admindungeonfloorswitchmarker.js';
import type * as adminAdmindungeonstart from '../custom/admin/admindungeonstart.js';
import type * as adminAdmindungeontransport from '../custom/admin/admindungeontransport.js';
import type * as adminAdminmapicon from '../custom/admin/adminmapicon.js';
import type * as adminAdminmountablearea from '../custom/admin/adminmountablearea.js';
import type * as adminAdminenemyforcescheckpoint from '../custom/admin/adminenemyforcescheckpoint.js';
import type * as inlineInlinecode from '../custom/inline/inlinecode.js';
import type * as inlineInlinecodeajaxbatchprocessor from '../custom/inline/inlinecodeajaxbatchprocessor.js';
import type * as inlineAdminNpcHealthEdit from '../custom/inline/admin/npchealth/edit.js';
import type * as inlineAdminToolsCombatLogRunData from '../custom/inline/admin/tools/combatlog/rundata.js';
import type * as inlineAdminToolsDatabaseOrphanAudit from '../custom/inline/admin/tools/database/orphanaudit.js';
import type * as inlineAdminToolsDungeonRouteGenerateTestRoutes from '../custom/inline/admin/tools/dungeonroute/generatetestroutes.js';
import type * as inlineAdminToolsNotificationsList from '../custom/inline/admin/tools/notifications/list.js';
import type * as inlineAdminToolsTelemetry from '../custom/inline/admin/tools/telemetry.js';
import type * as inlineBaseSearchinlinebase from '../custom/inline/base/searchinlinebase.js';
import type * as inlineBaseSearchinlineheatmapbase from '../custom/inline/base/searchinlineheatmapbase.js';
import type * as inlineCollectionView from '../custom/inline/collection/view.js';
import type * as inlineCommonCollectionAddToCollection from '../custom/inline/common/collection/addtocollection.js';
import type * as inlineCommonCollectionAddToCollectionrow from '../custom/inline/common/collection/addtocollectionrow.js';
import type * as inlineCommonCollectionDetails from '../custom/inline/common/collection/details.js';
import type * as inlineCommonCollectionPublishRoutesConfirm from '../custom/inline/common/collection/publishroutesconfirm.js';
import type * as inlineCommonCollectionRoutes from '../custom/inline/common/collection/routes.js';
import type * as inlineCommonDrawerDrawerdialog from '../custom/inline/common/drawer/drawerdialog.js';
import type * as inlineCommonDungeonRouteCoverageAffixGroup from '../custom/inline/common/dungeonroute/coverage/affixgroup.js';
import type * as inlineCommonDungeonRouteCreateDungeonDifficultySelect from '../custom/inline/common/dungeonroute/create/dungeondifficultyselect.js';
import type * as inlineCommonDungeonRouteCreateDungeonStartSelect from '../custom/inline/common/dungeonroute/create/dungeonstartselect.js';
import type * as inlineCommonDungeonrouteHandlersCarouselhandler from '../custom/inline/common/dungeonroute/handlers/carouselhandler.js';
import type * as inlineCommonDungeonrouteHandlersItemlevelhandler from '../custom/inline/common/dungeonroute/handlers/itemlevelhandler.js';
import type * as inlineCommonDungeonrouteHandlersKeylevelhandler from '../custom/inline/common/dungeonroute/handlers/keylevelhandler.js';
import type * as inlineCommonDungeonrouteHandlersMinsamplesrequiredhandler from '../custom/inline/common/dungeonroute/handlers/minsamplesrequiredhandler.js';
import type * as inlineCommonDungeonrouteHandlersPlayerdeathshandler from '../custom/inline/common/dungeonroute/handlers/playerdeathshandler.js';
import type * as inlineCommonDungeonRoutePicker from '../custom/inline/common/dungeonroute/picker.js';
import type * as inlineCommonDungeonRoutePickerdungeonroute from '../custom/inline/common/dungeonroute/pickerdungeonroute.js';
import type * as inlineCommonDungeonRoutePublish from '../custom/inline/common/dungeonroute/publish.js';
import type * as inlineCommonDungeonRouteReport from '../custom/inline/common/dungeonroute/report.js';
import type * as inlineCommonDungeonRouteShare from '../custom/inline/common/dungeonroute/share.js';
import type * as inlineCommonDungeonRouteSimulate from '../custom/inline/common/dungeonroute/simulate.js';
import type * as inlineCommonFormsAuthForm from '../custom/inline/common/forms/authform.js';
import type * as inlineCommonFormsCreateBase from '../custom/inline/common/forms/createbase.js';
import type * as inlineCommonFormsCreateRoute from '../custom/inline/common/forms/createroute.js';
import type * as inlineCommonFormsCreateRouteTemporary from '../custom/inline/common/forms/createroutetemporary.js';
import type * as inlineCommonFormsMdtImport from '../custom/inline/common/forms/mdtimport.js';
import type * as inlineCommonFormsModalSwap from '../custom/inline/common/forms/modalswap.js';
import type * as inlineCommonFormsOrderedSelect from '../custom/inline/common/forms/orderedselect.js';
import type * as inlineCommonFormsPasswordInput from '../custom/inline/common/forms/passwordinput.js';
import type * as inlineCommonFormsSharedLevelSliderInitializer from '../custom/inline/common/forms/shared/levelSliderInitializer.js';
import type * as inlineCommonGeneralDungeonsheet from '../custom/inline/common/general/dungeonsheet.js';
import type * as inlineCommonGeneralDungeonstrip from '../custom/inline/common/general/dungeonstrip.js';
import type * as inlineCommonGeneralMenuItemsAnchor from '../custom/inline/common/general/menuitemsanchor.js';
import type * as inlineCommonGeneralSiteHeader from '../custom/inline/common/general/siteheader.js';
import type * as inlineCommonGroupAffixes from '../custom/inline/common/group/affixes.js';
import type * as inlineCommonGroupComposition from '../custom/inline/common/group/composition.js';
import type * as inlineCommonMapsAdminEditSidebar from '../custom/inline/common/maps/admineditsidebar.js';
import type * as inlineCommonMapsCombatLogRouteEnemyFailures from '../custom/inline/common/maps/combatlogrouteenemyfailures.js';
import type * as inlineCommonMapsCombatLogRouteEnemyResolutions from '../custom/inline/common/maps/combatlogrouteenemyresolutions.js';
import type * as inlineCommonMapsCopyMdtString from '../custom/inline/common/maps/copymdtstring.js';
import type * as inlineCommonMapsDungeonRouteCompare from '../custom/inline/common/maps/dungeonroutecompare.js';
import type * as inlineCommonMapsDungeonRouteSearchSidebar from '../custom/inline/common/maps/dungeonroutesearchsidebar.js';
import type * as inlineCommonMapsEditsidebarPullworkbench from '../custom/inline/common/maps/editsidebar/pullworkbench.js';
import type * as inlineCommonMapsEditsidebarSettingstab from '../custom/inline/common/maps/editsidebar/settingstab.js';
import type * as inlineCommonMapsEditsidebarSettingstabmap from '../custom/inline/common/maps/editsidebar/settingstabmap.js';
import type * as inlineCommonMapsEditsidebarSettingstabpull from '../custom/inline/common/maps/editsidebar/settingstabpull.js';
import type * as inlineCommonMapsEditsidebarSettingstabroute from '../custom/inline/common/maps/editsidebar/settingstabroute.js';
import type * as inlineCommonMapsEmbedMessageApi from '../custom/inline/common/maps/embedmessageapi.js';
import type * as inlineCommonMapsEmbedTopBar from '../custom/inline/common/maps/embedtopbar.js';
import type * as inlineCommonMapsHandlersHeatoptionblurhandler from '../custom/inline/common/maps/handlers/heatoptionblurhandler.js';
import type * as inlineCommonMapsHandlersHeatoptionmaxhandler from '../custom/inline/common/maps/handlers/heatoptionmaxhandler.js';
import type * as inlineCommonMapsHandlersHeatoptionmaxzoomhandler from '../custom/inline/common/maps/handlers/heatoptionmaxzoomhandler.js';
import type * as inlineCommonMapsHandlersHeatoptionminopacityhandler from '../custom/inline/common/maps/handlers/heatoptionminopacityhandler.js';
import type * as inlineCommonMapsHandlersHeatoptionradiushandler from '../custom/inline/common/maps/handlers/heatoptionradiushandler.js';
import type * as inlineCommonMapsHeatmapSearchSidebar from '../custom/inline/common/maps/heatmapsearchsidebar.js';
import type * as inlineCommonMapsKillZonesSidebar from '../custom/inline/common/maps/killzonessidebar.js';
import type * as inlineCommonMapsKillZonesSidebarRowelement from '../custom/inline/common/maps/killzonessidebar/rowelement.js';
import type * as inlineCommonMapsKillZonesSidebarRowelementfloorswitch from '../custom/inline/common/maps/killzonessidebar/rowelementfloorswitch.js';
import type * as inlineCommonMapsKillZonesSidebarRowelementkillzone from '../custom/inline/common/maps/killzonessidebar/rowelementkillzone.js';
import type * as inlineCommonMapsMap from '../custom/inline/common/maps/map.js';
import type * as inlineCommonMapsRouteLegend from '../custom/inline/common/maps/routelegend.js';
import type * as inlineCommonMapsSidebar from '../custom/inline/common/maps/sidebar.js';
import type * as inlineCommonMapsSidebarnavigation from '../custom/inline/common/maps/sidebarnavigation.js';
import type * as inlineCommonModalMappingVersion from '../custom/inline/common/modal/mappingversion.js';
import type * as inlineCommonModalMdtImportOverwrite from '../custom/inline/common/modal/mdtimportoverwrite.js';
import type * as inlineCommonSearchFiltersFilter from '../custom/inline/common/search/filters/filter.js';
import type * as inlineCommonSearchFiltersFilterexcludedenemies from '../custom/inline/common/search/filters/filterexcludedenemies.js';
import type * as inlineCommonSearchFiltersFilterimageselect from '../custom/inline/common/search/filters/filterimageselect.js';
import type * as inlineCommonSearchFiltersFilterimageselectaffixes from '../custom/inline/common/search/filters/filterimageselectaffixes.js';
import type * as inlineCommonSearchFiltersFilterincludedenemies from '../custom/inline/common/search/filters/filterincludedenemies.js';
import type * as inlineCommonSearchFiltersFilterinput from '../custom/inline/common/search/filters/filterinput.js';
import type * as inlineCommonSearchFiltersFilterinputchange from '../custom/inline/common/search/filters/filterinputchange.js';
import type * as inlineCommonSearchFiltersFilterinputduration from '../custom/inline/common/search/filters/filterinputduration.js';
import type * as inlineCommonSearchFiltersFilterinputitemlevel from '../custom/inline/common/search/filters/filterinputitemlevel.js';
import type * as inlineCommonSearchFiltersFilterinputkeylevel from '../custom/inline/common/search/filters/filterinputkeylevel.js';
import type * as inlineCommonSearchFiltersFilterinputminsamplesrequired from '../custom/inline/common/search/filters/filterinputminsamplesrequired.js';
import type * as inlineCommonSearchFiltersFilterinputmythiclevel from '../custom/inline/common/search/filters/filterinputmythiclevel.js';
import type * as inlineCommonSearchFiltersFilterinputplayerdeaths from '../custom/inline/common/search/filters/filterinputplayerdeaths.js';
import type * as inlineCommonSearchFiltersFilterinputtext from '../custom/inline/common/search/filters/filterinputtext.js';
import type * as inlineCommonSearchFiltersFilterinputtexttitle from '../custom/inline/common/search/filters/filterinputtexttitle.js';
import type * as inlineCommonSearchFiltersFilterinputtextuser from '../custom/inline/common/search/filters/filterinputtextuser.js';
import type * as inlineCommonSearchFiltersFilterinputweeklyaffixgroups from '../custom/inline/common/search/filters/filterinputweeklyaffixgroups.js';
import type * as inlineCommonSearchFiltersFilterpassthrough from '../custom/inline/common/search/filters/filterpassthrough.js';
import type * as inlineCommonSearchFiltersFilterradio from '../custom/inline/common/search/filters/filterradio.js';
import type * as inlineCommonSearchFiltersFilterradiodatatype from '../custom/inline/common/search/filters/filterradiodatatype.js';
import type * as inlineCommonSearchFiltersFilterradioeventtype from '../custom/inline/common/search/filters/filterradioeventtype.js';
import type * as inlineCommonSearchFiltersFilterradioregion from '../custom/inline/common/search/filters/filterradioregion.js';
import type * as inlineCommonSearchFiltersFilterselect from '../custom/inline/common/search/filters/filterselect.js';
import type * as inlineCommonSearchFiltersFilterselectclasses from '../custom/inline/common/search/filters/filterselectclasses.js';
import type * as inlineCommonSearchFiltersFilterselectclassesplayerdeaths from '../custom/inline/common/search/filters/filterselectclassesplayerdeaths.js';
import type * as inlineCommonSearchFiltersFilterselectplayerspells from '../custom/inline/common/search/filters/filterselectplayerspells.js';
import type * as inlineCommonSearchFiltersFilterselectspecializations from '../custom/inline/common/search/filters/filterselectspecializations.js';
import type * as inlineCommonSearchFiltersFilterselectspecializationsplayerdeaths from '../custom/inline/common/search/filters/filterselectspecializationsplayerdeaths.js';
import type * as inlineCommonSearchFiltersHandlersDurationhandler from '../custom/inline/common/search/filters/handlers/durationhandler.js';
import type * as inlineCommonSearchSearchhandler from '../custom/inline/common/search/searchhandler.js';
import type * as inlineCommonSearchSearchhandlercombatlogrouteenemyfailures from '../custom/inline/common/search/searchhandlercombatlogrouteenemyfailures.js';
import type * as inlineCommonSearchSearchhandlercombatlogrouteenemyresolutions from '../custom/inline/common/search/searchhandlercombatlogrouteenemyresolutions.js';
import type * as inlineCommonSearchSearchhandlerdungeonroute from '../custom/inline/common/search/searchhandlerdungeonroute.js';
import type * as inlineCommonSearchSearchhandlerdungeonroutecategory from '../custom/inline/common/search/searchhandlerdungeonroutecategory.js';
import type * as inlineCommonSearchSearchhandlerdungeonroutepicker from '../custom/inline/common/search/searchhandlerdungeonroutepicker.js';
import type * as inlineCommonSearchSearchhandlerdungeonroutesearch from '../custom/inline/common/search/searchhandlerdungeonroutesearch.js';
import type * as inlineCommonSearchSearchhandlerheatmap from '../custom/inline/common/search/searchhandlerheatmap.js';
import type * as inlineCommonSearchSearchparams from '../custom/inline/common/search/searchparams.js';
import type * as inlineCommonTagTagManager from '../custom/inline/common/tag/tagmanager.js';
import type * as inlineDungeonRouteDiscoverDiscover from '../custom/inline/dungeonroute/discover/discover.js';
import type * as inlineDungeonRouteDiscoverSearchLoadMore from '../custom/inline/dungeonroute/discover/searchloadmore.js';
import type * as inlineDungeonrouteDiscoverThumbnailrefresh from '../custom/inline/dungeonroute/discover/thumbnailrefresh.js';
import type * as inlineDungeonRouteEdit from '../custom/inline/dungeonroute/edit.js';
import type * as inlineDungeonRouteLiveSession from '../custom/inline/dungeonroute/livesession.js';
import type * as inlineDungeonRouteTable from '../custom/inline/dungeonroute/table.js';
import type * as inlineDungeonRouteTabletags from '../custom/inline/dungeonroute/tabletags.js';
import type * as inlineDungeonRouteTableteam from '../custom/inline/dungeonroute/tableteam.js';
import type * as inlineDungeonRouteTableview from '../custom/inline/dungeonroute/tableview.js';
import type * as inlineHomeLayout from '../custom/inline/home/layout.js';
import type * as inlineLayoutsApp from '../custom/inline/layouts/app.js';
import type * as inlineLayoutsMdtStringnotices from '../custom/inline/layouts/mdt/stringnotices.js';
import type * as inlineLayoutsMdtStringnoticeserrors from '../custom/inline/layouts/mdt/stringnoticeserrors.js';
import type * as inlineLayoutsMdtStringnoticeswarnings from '../custom/inline/layouts/mdt/stringnoticeswarnings.js';
import type * as inlineModalActive from '../custom/inline/modal/active.js';
import type * as inlineModalLazy from '../custom/inline/modal/lazy.js';
import type * as inlineProfileEdit from '../custom/inline/profile/edit.js';
import type * as inlineProfileEditTabsCreator from '../custom/inline/profile/edittabs/creator.js';
import type * as inlineProfileView from '../custom/inline/profile/view.js';
import type * as inlineTeamEdit from '../custom/inline/team/edit.js';
import type * as inlineTeamList from '../custom/inline/team/list.js';
import type * as inlineInlineregistry from '../custom/inline/inlineregistry.js';
import type * as inlineInlinemanager from '../custom/inline/inlinemanager.js';

declare global {
    // colorutil.ts
    var randomColor: typeof colorutil.randomColor;
    var isHexColor: typeof colorutil.isHexColor;
    var sanitizeHexColor: typeof colorutil.sanitizeHexColor;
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
    var ENEMY_CANVAS_PANE: typeof constants.ENEMY_CANVAS_PANE;
    var polylineDefaultColor: typeof constants.polylineDefaultColor;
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

    // dungeonmap.js
    var DungeonMap: typeof dungeonmap.DungeonMap;
    type DungeonMap = dungeonmap.DungeonMap;

    // echo/echouser.js
    var EchoUser: typeof echoEchouser.EchoUser;
    type EchoUser = echoEchouser.EchoUser;

    // echo/echohandler.js
    var ECHO_STATUS_CONNECTED: typeof echoEchohandler.ECHO_STATUS_CONNECTED;
    var ECHO_STATUS_DISCONNECTED: typeof echoEchohandler.ECHO_STATUS_DISCONNECTED;
    var EchoHandler: typeof echoEchohandler.EchoHandler;
    type EchoHandler = echoEchohandler.EchoHandler;

    // echo/message/message.js
    var Message: typeof echoMessageMessage.Message;
    type Message = echoMessageMessage.Message;

    // echo/message/modelmessage.js
    var ModelMessage: typeof echoMessageModelmessage.ModelMessage;
    type ModelMessage = echoMessageModelmessage.ModelMessage;

    // echo/message/listen/livesession/invite.js
    var LiveSessionInviteMessage: typeof echoMessageLivesessionInvite.LiveSessionInviteMessage;
    type LiveSessionInviteMessage = echoMessageLivesessionInvite.LiveSessionInviteMessage;

    // echo/message/listen/livesession/routereplaced.js
    var LiveSessionRouteReplacedMessage: typeof echoMessageLivesessionRoutereplaced.LiveSessionRouteReplacedMessage;
    type LiveSessionRouteReplacedMessage = echoMessageLivesessionRoutereplaced.LiveSessionRouteReplacedMessage;

    // echo/message/listen/livesession/state.js
    var LiveSessionStateMessage: typeof echoMessageLivesessionState.LiveSessionStateMessage;
    type LiveSessionStateMessage = echoMessageLivesessionState.LiveSessionStateMessage;

    // echo/message/listen/livesession/stop.js
    var LiveSessionStopMessage: typeof echoMessageLivesessionStop.LiveSessionStopMessage;
    type LiveSessionStopMessage = echoMessageLivesessionStop.LiveSessionStopMessage;

    // echo/message/listen/models/brushline/changed.js
    var BrushlineChangedMessage: typeof echoMessageBrushlineChanged.BrushlineChangedMessage;
    type BrushlineChangedMessage = echoMessageBrushlineChanged.BrushlineChangedMessage;

    // echo/message/listen/models/brushline/deleted.js
    var BrushlineDeletedMessage: typeof echoMessageBrushlineDeleted.BrushlineDeletedMessage;
    type BrushlineDeletedMessage = echoMessageBrushlineDeleted.BrushlineDeletedMessage;

    // echo/message/listen/models/arrow/changed.js
    var ArrowChangedMessage: typeof echoMessageArrowChanged.ArrowChangedMessage;
    type ArrowChangedMessage = echoMessageArrowChanged.ArrowChangedMessage;

    // echo/message/listen/models/arrow/deleted.js
    var ArrowDeletedMessage: typeof echoMessageArrowDeleted.ArrowDeletedMessage;
    type ArrowDeletedMessage = echoMessageArrowDeleted.ArrowDeletedMessage;

    // echo/message/listen/models/killzone/changed.js
    var KillZoneChangedMessage: typeof echoMessageKillzoneChanged.KillZoneChangedMessage;
    type KillZoneChangedMessage = echoMessageKillzoneChanged.KillZoneChangedMessage;

    // echo/message/listen/models/killzone/deleted.js
    var KillZoneDeletedMessage: typeof echoMessageKillzoneDeleted.KillZoneDeletedMessage;
    type KillZoneDeletedMessage = echoMessageKillzoneDeleted.KillZoneDeletedMessage;

    // echo/message/listen/models/mapicon/changed.js
    var MapIconChangedMessage: typeof echoMessageMapiconChanged.MapIconChangedMessage;
    type MapIconChangedMessage = echoMessageMapiconChanged.MapIconChangedMessage;

    // echo/message/listen/models/mapicon/deleted.js
    var MapIconDeletedMessage: typeof echoMessageMapiconDeleted.MapIconDeletedMessage;
    type MapIconDeletedMessage = echoMessageMapiconDeleted.MapIconDeletedMessage;

    // echo/message/listen/models/npc/changed.js
    var NpcChangedMessage: typeof echoMessageNpcChanged.NpcChangedMessage;
    type NpcChangedMessage = echoMessageNpcChanged.NpcChangedMessage;

    // echo/message/listen/models/npc/deleted.js
    var NpcDeletedMessage: typeof echoMessageNpcDeleted.NpcDeletedMessage;
    type NpcDeletedMessage = echoMessageNpcDeleted.NpcDeletedMessage;

    // echo/message/listen/models/path/changed.js
    var PathChangedMessage: typeof echoMessagePathChanged.PathChangedMessage;
    type PathChangedMessage = echoMessagePathChanged.PathChangedMessage;

    // echo/message/listen/models/path/deleted.js
    var PathDeletedMessage: typeof echoMessagePathDeleted.PathDeletedMessage;
    type PathDeletedMessage = echoMessagePathDeleted.PathDeletedMessage;

    // echo/message/listen/usercolorchanged.js
    var UserColorChangedMessage: typeof echoMessageUsercolorchanged.UserColorChangedMessage;
    type UserColorChangedMessage = echoMessageUsercolorchanged.UserColorChangedMessage;

    // echo/message/whisper/viewport.js
    var ViewPortMessage: typeof echoMessageWhisperViewport.ViewPortMessage;
    type ViewPortMessage = echoMessageWhisperViewport.ViewPortMessage;

    // echo/message/whisper/mouseposition.js
    var MousePositionMessage: typeof echoMessageWhisperMouseposition.MousePositionMessage;
    type MousePositionMessage = echoMessageWhisperMouseposition.MousePositionMessage;

    // echo/message/messagefactory.js
    var MessageFactory: typeof echoMessageMessagefactory.MessageFactory;
    type MessageFactory = echoMessageMessagefactory.MessageFactory;

    // echo/messagehandler/messagehandler.js
    var MessageHandler: typeof echoMessagehandlerMessagehandler.MessageHandler;
    type MessageHandler = echoMessagehandlerMessagehandler.MessageHandler;

    // echo/messagehandler/listen/livesession/invite.js
    var InviteHandler: typeof echoMessagehandlerLivesessionInvite.InviteHandler;
    type InviteHandler = echoMessagehandlerLivesessionInvite.InviteHandler;

    // echo/messagehandler/listen/livesession/routereplaced.js
    var RouteReplacedHandler: typeof echoMessagehandlerLivesessionRoutereplaced.RouteReplacedHandler;
    type RouteReplacedHandler = echoMessagehandlerLivesessionRoutereplaced.RouteReplacedHandler;

    // echo/messagehandler/listen/livesession/state.js
    var LiveSessionStateHandler: typeof echoMessagehandlerLivesessionState.LiveSessionStateHandler;
    type LiveSessionStateHandler = echoMessagehandlerLivesessionState.LiveSessionStateHandler;

    // echo/messagehandler/listen/livesession/stop.js
    var StopHandler: typeof echoMessagehandlerLivesessionStop.StopHandler;
    type StopHandler = echoMessagehandlerLivesessionStop.StopHandler;

    // echo/messagehandler/listen/models/basemodelhandler.js
    var BaseModelHandler: typeof echoMessagehandlerBasemodelhandler.BaseModelHandler;
    type BaseModelHandler = echoMessagehandlerBasemodelhandler.BaseModelHandler;

    // echo/messagehandler/listen/models/modelchangedhandler.js
    var ModelChangedHandler: typeof echoMessagehandlerModelchangedhandler.ModelChangedHandler;
    type ModelChangedHandler = echoMessagehandlerModelchangedhandler.ModelChangedHandler;

    // echo/messagehandler/listen/models/modeldeletedhandler.js
    var ModelDeletedHandler: typeof echoMessagehandlerModeldeletedhandler.ModelDeletedHandler;
    type ModelDeletedHandler = echoMessagehandlerModeldeletedhandler.ModelDeletedHandler;

    // echo/messagehandler/listen/models/brushline/changed.js
    var BrushlineChangedHandler: typeof echoMessagehandlerBrushlineChanged.BrushlineChangedHandler;
    type BrushlineChangedHandler = echoMessagehandlerBrushlineChanged.BrushlineChangedHandler;

    // echo/messagehandler/listen/models/brushline/deleted.js
    var BrushlineDeletedHandler: typeof echoMessagehandlerBrushlineDeleted.BrushlineDeletedHandler;
    type BrushlineDeletedHandler = echoMessagehandlerBrushlineDeleted.BrushlineDeletedHandler;

    // echo/messagehandler/listen/models/arrow/changed.js
    var ArrowChangedHandler: typeof echoMessagehandlerArrowChanged.ArrowChangedHandler;
    type ArrowChangedHandler = echoMessagehandlerArrowChanged.ArrowChangedHandler;

    // echo/messagehandler/listen/models/arrow/deleted.js
    var ArrowDeletedHandler: typeof echoMessagehandlerArrowDeleted.ArrowDeletedHandler;
    type ArrowDeletedHandler = echoMessagehandlerArrowDeleted.ArrowDeletedHandler;

    // echo/messagehandler/listen/models/killzone/changed.js
    var KillZoneChangedHandler: typeof echoMessagehandlerKillzoneChanged.KillZoneChangedHandler;
    type KillZoneChangedHandler = echoMessagehandlerKillzoneChanged.KillZoneChangedHandler;

    // echo/messagehandler/listen/models/killzone/deleted.js
    var KillZoneDeletedHandler: typeof echoMessagehandlerKillzoneDeleted.KillZoneDeletedHandler;
    type KillZoneDeletedHandler = echoMessagehandlerKillzoneDeleted.KillZoneDeletedHandler;

    // echo/messagehandler/listen/models/mapicon/changed.js
    var MapIconChangedHandler: typeof echoMessagehandlerMapiconChanged.MapIconChangedHandler;
    type MapIconChangedHandler = echoMessagehandlerMapiconChanged.MapIconChangedHandler;

    // echo/messagehandler/listen/models/mapicon/deleted.js
    var MapIconDeletedHandler: typeof echoMessagehandlerMapiconDeleted.MapIconDeletedHandler;
    type MapIconDeletedHandler = echoMessagehandlerMapiconDeleted.MapIconDeletedHandler;

    // echo/messagehandler/listen/models/npc/changed.js
    var NpcChangedHandler: typeof echoMessagehandlerNpcChanged.NpcChangedHandler;
    type NpcChangedHandler = echoMessagehandlerNpcChanged.NpcChangedHandler;

    // echo/messagehandler/listen/models/npc/deleted.js
    var NpcDeletedHandler: typeof echoMessagehandlerNpcDeleted.NpcDeletedHandler;
    type NpcDeletedHandler = echoMessagehandlerNpcDeleted.NpcDeletedHandler;

    // echo/messagehandler/listen/models/path/changed.js
    var PathChangedHandler: typeof echoMessagehandlerPathChanged.PathChangedHandler;
    type PathChangedHandler = echoMessagehandlerPathChanged.PathChangedHandler;

    // echo/messagehandler/listen/models/path/deleted.js
    var PathDeletedHandler: typeof echoMessagehandlerPathDeleted.PathDeletedHandler;
    type PathDeletedHandler = echoMessagehandlerPathDeleted.PathDeletedHandler;

    // echo/messagehandler/listen/usercolorchanged.js
    var UserColorChangedHandler: typeof echoMessagehandlerUsercolorchanged.UserColorChangedHandler;
    type UserColorChangedHandler = echoMessagehandlerUsercolorchanged.UserColorChangedHandler;

    // echo/messagehandler/whisper/whispermessagehandler.js
    var WhisperMessageHandler: typeof echoMessagehandlerWhisperWhispermessagehandler.WhisperMessageHandler;
    type WhisperMessageHandler = echoMessagehandlerWhisperWhispermessagehandler.WhisperMessageHandler;

    // echo/messagehandler/whisper/viewport.js
    var ViewPortHandler: typeof echoMessagehandlerWhisperViewport.ViewPortHandler;
    type ViewPortHandler = echoMessagehandlerWhisperViewport.ViewPortHandler;

    // echo/messagehandler/whisper/mouseposition.js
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

    // admin/enemyattaching.js
    var EnemyAttaching: typeof adminEnemyattaching.EnemyAttaching;
    type EnemyAttaching = adminEnemyattaching.EnemyAttaching;

    // admin/adminenemyconnections.js
    var AdminEnemyConnections: typeof adminAdminenemyconnections.AdminEnemyConnections;
    type AdminEnemyConnections = adminAdminenemyconnections.AdminEnemyConnections;

    // admin/admindungeonmap.js
    var AdminDungeonMap: typeof adminAdmindungeonmap.AdminDungeonMap;
    type AdminDungeonMap = adminAdmindungeonmap.AdminDungeonMap;

    // admin/adminenemy.js
    var AdminEnemy: typeof adminAdminenemy.AdminEnemy;
    type AdminEnemy = adminAdminenemy.AdminEnemy;

    // admin/adminenemymultiedit.js
    var ENEMY_MULTI_SELECT_DRAWN_EVENT: typeof adminAdminenemymultiedit.ENEMY_MULTI_SELECT_DRAWN_EVENT;
    var ENEMY_MULTI_EDIT_POPUP_ID: typeof adminAdminenemymultiedit.ENEMY_MULTI_EDIT_POPUP_ID;
    var AdminEnemyMultiEdit: typeof adminAdminenemymultiedit.AdminEnemyMultiEdit;
    type AdminEnemyMultiEdit = adminAdminenemymultiedit.AdminEnemyMultiEdit;

    // admin/adminenemypack.js
    var AdminEnemyPack: typeof adminAdminenemypack.AdminEnemyPack;
    type AdminEnemyPack = adminAdminenemypack.AdminEnemyPack;

    // admin/adminenemypatrol.js
    var AdminEnemyPatrol: typeof adminAdminenemypatrol.AdminEnemyPatrol;
    type AdminEnemyPatrol = adminAdminenemypatrol.AdminEnemyPatrol;

    // admin/adminfloorunion.js
    var LeafletIconFloorUnion: typeof adminAdminfloorunion.LeafletIconFloorUnion;
    var FloorUnion: typeof adminAdminfloorunion.FloorUnion;
    type FloorUnion = adminAdminfloorunion.FloorUnion;

    // admin/adminfloorunionarea.js
    var FloorUnionArea: typeof adminAdminfloorunionarea.FloorUnionArea;
    type FloorUnionArea = adminAdminfloorunionarea.FloorUnionArea;

    // admin/admindrawcontrols.js
    var AdminDrawControls: typeof adminAdmindrawcontrols.AdminDrawControls;
    type AdminDrawControls = adminAdmindrawcontrols.AdminDrawControls;

    // admin/adminpanelcontrols.js
    var PRECISION: typeof adminAdminpanelcontrols.PRECISION;
    var AdminPanelControls: typeof adminAdminpanelcontrols.AdminPanelControls;
    type AdminPanelControls = adminAdminpanelcontrols.AdminPanelControls;

    // admin/admindungeonfloorswitchmarker.js
    var AdminDungeonFloorSwitchMarker: typeof adminAdmindungeonfloorswitchmarker.AdminDungeonFloorSwitchMarker;
    type AdminDungeonFloorSwitchMarker = adminAdmindungeonfloorswitchmarker.AdminDungeonFloorSwitchMarker;

    // admin/admindungeonstart.js
    var AdminDungeonStart: typeof adminAdmindungeonstart.AdminDungeonStart;
    type AdminDungeonStart = adminAdmindungeonstart.AdminDungeonStart;

    // admin/admindungeontransport.js
    var AdminDungeonTransport: typeof adminAdmindungeontransport.AdminDungeonTransport;
    type AdminDungeonTransport = adminAdmindungeontransport.AdminDungeonTransport;

    // admin/adminmapicon.js
    var AdminMapIcon: typeof adminAdminmapicon.AdminMapIcon;
    type AdminMapIcon = adminAdminmapicon.AdminMapIcon;

    // admin/adminmountablearea.js
    var AdminMountableArea: typeof adminAdminmountablearea.AdminMountableArea;
    type AdminMountableArea = adminAdminmountablearea.AdminMountableArea;

    // admin/adminenemyforcescheckpoint.js
    var AdminEnemyForcesCheckpoint: typeof adminAdminenemyforcescheckpoint.AdminEnemyForcesCheckpoint;
    type AdminEnemyForcesCheckpoint = adminAdminenemyforcescheckpoint.AdminEnemyForcesCheckpoint;

    // inline/inlinecode.js
    var InlineCode: typeof inlineInlinecode.InlineCode;
    type InlineCode = inlineInlinecode.InlineCode;

    // inline/inlinecodeajaxbatchprocessor.js
    var InlineCodeAjaxBatchProcessor: typeof inlineInlinecodeajaxbatchprocessor.InlineCodeAjaxBatchProcessor;
    type InlineCodeAjaxBatchProcessor = inlineInlinecodeajaxbatchprocessor.InlineCodeAjaxBatchProcessor;

    // inline/admin/npchealth/edit.js
    var AdminNpcHealthEdit: typeof inlineAdminNpcHealthEdit.AdminNpcHealthEdit;
    type AdminNpcHealthEdit = inlineAdminNpcHealthEdit.AdminNpcHealthEdit;

    // inline/admin/tools/combatlog/rundata.js
    var AdminToolsCombatLogRunData: typeof inlineAdminToolsCombatLogRunData.AdminToolsCombatLogRunData;
    type AdminToolsCombatLogRunData = inlineAdminToolsCombatLogRunData.AdminToolsCombatLogRunData;

    // inline/admin/tools/database/orphanaudit.js
    var AdminToolsDatabaseOrphanAudit: typeof inlineAdminToolsDatabaseOrphanAudit.AdminToolsDatabaseOrphanAudit;
    type AdminToolsDatabaseOrphanAudit = inlineAdminToolsDatabaseOrphanAudit.AdminToolsDatabaseOrphanAudit;

    // inline/admin/tools/dungeonroute/generatetestroutes.js
    var AdminToolsDungeonRouteGenerateTestRoutes: typeof inlineAdminToolsDungeonRouteGenerateTestRoutes.AdminToolsDungeonRouteGenerateTestRoutes;
    type AdminToolsDungeonRouteGenerateTestRoutes = inlineAdminToolsDungeonRouteGenerateTestRoutes.AdminToolsDungeonRouteGenerateTestRoutes;

    // inline/admin/tools/notifications/list.js
    var AdminToolsNotificationsList: typeof inlineAdminToolsNotificationsList.AdminToolsNotificationsList;
    type AdminToolsNotificationsList = inlineAdminToolsNotificationsList.AdminToolsNotificationsList;

    // inline/admin/tools/telemetry.js
    var AdminToolsTelemetry: typeof inlineAdminToolsTelemetry.AdminToolsTelemetry;
    type AdminToolsTelemetry = inlineAdminToolsTelemetry.AdminToolsTelemetry;

    // inline/base/searchinlinebase.js
    var SearchInlineBase: typeof inlineBaseSearchinlinebase.SearchInlineBase;
    type SearchInlineBase = inlineBaseSearchinlinebase.SearchInlineBase;

    // inline/base/searchinlineheatmapbase.js
    var SearchInlineHeatmapBase: typeof inlineBaseSearchinlineheatmapbase.SearchInlineHeatmapBase;
    type SearchInlineHeatmapBase = inlineBaseSearchinlineheatmapbase.SearchInlineHeatmapBase;

    // inline/collection/view.js
    var CollectionView: typeof inlineCollectionView.CollectionView;
    type CollectionView = inlineCollectionView.CollectionView;

    // inline/common/collection/addtocollection.js
    var CommonCollectionAddToCollection: typeof inlineCommonCollectionAddToCollection.CommonCollectionAddToCollection;
    type CommonCollectionAddToCollection = inlineCommonCollectionAddToCollection.CommonCollectionAddToCollection;

    // inline/common/collection/addtocollectionrow.js
    var AddToCollectionRow: typeof inlineCommonCollectionAddToCollectionrow.AddToCollectionRow;
    type AddToCollectionRow = inlineCommonCollectionAddToCollectionrow.AddToCollectionRow;

    // inline/common/collection/details.js
    var CommonCollectionDetails: typeof inlineCommonCollectionDetails.CommonCollectionDetails;
    type CommonCollectionDetails = inlineCommonCollectionDetails.CommonCollectionDetails;

    // inline/common/collection/publishroutesconfirm.js
    var CommonCollectionPublishRoutesConfirm: typeof inlineCommonCollectionPublishRoutesConfirm.CommonCollectionPublishRoutesConfirm;
    type CommonCollectionPublishRoutesConfirm = inlineCommonCollectionPublishRoutesConfirm.CommonCollectionPublishRoutesConfirm;

    // inline/common/collection/routes.js
    var CommonCollectionRoutes: typeof inlineCommonCollectionRoutes.CommonCollectionRoutes;
    type CommonCollectionRoutes = inlineCommonCollectionRoutes.CommonCollectionRoutes;

    // inline/common/drawer/drawerdialog.js
    var DrawerDialog: typeof inlineCommonDrawerDrawerdialog.DrawerDialog;
    type DrawerDialog = inlineCommonDrawerDrawerdialog.DrawerDialog;

    // inline/common/dungeonroute/coverage/affixgroup.js
    var CommonDungeonRouteCoverageAffixGroup: typeof inlineCommonDungeonRouteCoverageAffixGroup.CommonDungeonRouteCoverageAffixGroup;
    type CommonDungeonRouteCoverageAffixGroup = inlineCommonDungeonRouteCoverageAffixGroup.CommonDungeonRouteCoverageAffixGroup;

    // inline/common/dungeonroute/create/dungeondifficultyselect.js
    var CommonDungeonRouteCreateDungeonDifficultySelect: typeof inlineCommonDungeonRouteCreateDungeonDifficultySelect.CommonDungeonRouteCreateDungeonDifficultySelect;
    type CommonDungeonRouteCreateDungeonDifficultySelect = inlineCommonDungeonRouteCreateDungeonDifficultySelect.CommonDungeonRouteCreateDungeonDifficultySelect;

    // inline/common/dungeonroute/create/dungeonstartselect.js
    var CommonDungeonRouteCreateDungeonStartSelect: typeof inlineCommonDungeonRouteCreateDungeonStartSelect.CommonDungeonRouteCreateDungeonStartSelect;
    type CommonDungeonRouteCreateDungeonStartSelect = inlineCommonDungeonRouteCreateDungeonStartSelect.CommonDungeonRouteCreateDungeonStartSelect;

    // inline/common/dungeonroute/handlers/carouselhandler.js
    var CarouselHandler: typeof inlineCommonDungeonrouteHandlersCarouselhandler.CarouselHandler;
    type CarouselHandler = inlineCommonDungeonrouteHandlersCarouselhandler.CarouselHandler;

    // inline/common/dungeonroute/handlers/itemlevelhandler.js
    var ItemLevelHandler: typeof inlineCommonDungeonrouteHandlersItemlevelhandler.ItemLevelHandler;
    type ItemLevelHandler = inlineCommonDungeonrouteHandlersItemlevelhandler.ItemLevelHandler;

    // inline/common/dungeonroute/handlers/keylevelhandler.js
    var KeyLevelHandler: typeof inlineCommonDungeonrouteHandlersKeylevelhandler.KeyLevelHandler;
    type KeyLevelHandler = inlineCommonDungeonrouteHandlersKeylevelhandler.KeyLevelHandler;

    // inline/common/dungeonroute/handlers/minsamplesrequiredhandler.js
    var MinSamplesRequiredHandler: typeof inlineCommonDungeonrouteHandlersMinsamplesrequiredhandler.MinSamplesRequiredHandler;
    type MinSamplesRequiredHandler = inlineCommonDungeonrouteHandlersMinsamplesrequiredhandler.MinSamplesRequiredHandler;

    // inline/common/dungeonroute/handlers/playerdeathshandler.js
    var PlayerDeathsHandler: typeof inlineCommonDungeonrouteHandlersPlayerdeathshandler.PlayerDeathsHandler;
    type PlayerDeathsHandler = inlineCommonDungeonrouteHandlersPlayerdeathshandler.PlayerDeathsHandler;

    // inline/common/dungeonroute/picker.js
    var CommonDungeonRoutePicker: typeof inlineCommonDungeonRoutePicker.CommonDungeonRoutePicker;
    type CommonDungeonRoutePicker = inlineCommonDungeonRoutePicker.CommonDungeonRoutePicker;

    // inline/common/dungeonroute/pickerdungeonroute.js
    var PickerDungeonRoute: typeof inlineCommonDungeonRoutePickerdungeonroute.PickerDungeonRoute;
    type PickerDungeonRoute = inlineCommonDungeonRoutePickerdungeonroute.PickerDungeonRoute;

    // inline/common/dungeonroute/publish.js
    var CommonDungeonRoutePublish: typeof inlineCommonDungeonRoutePublish.CommonDungeonRoutePublish;
    type CommonDungeonRoutePublish = inlineCommonDungeonRoutePublish.CommonDungeonRoutePublish;

    // inline/common/dungeonroute/report.js
    var CommonDungeonRouteReport: typeof inlineCommonDungeonRouteReport.CommonDungeonRouteReport;
    type CommonDungeonRouteReport = inlineCommonDungeonRouteReport.CommonDungeonRouteReport;

    // inline/common/dungeonroute/share.js
    var CommonDungeonRouteShare: typeof inlineCommonDungeonRouteShare.CommonDungeonRouteShare;
    type CommonDungeonRouteShare = inlineCommonDungeonRouteShare.CommonDungeonRouteShare;

    // inline/common/dungeonroute/simulate.js
    var CommonDungeonRouteSimulate: typeof inlineCommonDungeonRouteSimulate.CommonDungeonRouteSimulate;
    type CommonDungeonRouteSimulate = inlineCommonDungeonRouteSimulate.CommonDungeonRouteSimulate;

    // inline/common/forms/authform.js
    var CommonFormsAuthForm: typeof inlineCommonFormsAuthForm.CommonFormsAuthForm;
    type CommonFormsAuthForm = inlineCommonFormsAuthForm.CommonFormsAuthForm;

    // inline/common/forms/createbase.js
    var CommonFormsCreateBase: typeof inlineCommonFormsCreateBase.CommonFormsCreateBase;
    type CommonFormsCreateBase = inlineCommonFormsCreateBase.CommonFormsCreateBase;

    // inline/common/forms/createroute.js
    var CommonFormsCreateRoute: typeof inlineCommonFormsCreateRoute.CommonFormsCreateRoute;
    type CommonFormsCreateRoute = inlineCommonFormsCreateRoute.CommonFormsCreateRoute;

    // inline/common/forms/createroutetemporary.js
    var CommonFormsCreateRouteTemporary: typeof inlineCommonFormsCreateRouteTemporary.CommonFormsCreateRouteTemporary;
    type CommonFormsCreateRouteTemporary = inlineCommonFormsCreateRouteTemporary.CommonFormsCreateRouteTemporary;

    // inline/common/forms/mdtimport.js
    var CommonFormsMdtImport: typeof inlineCommonFormsMdtImport.CommonFormsMdtImport;
    type CommonFormsMdtImport = inlineCommonFormsMdtImport.CommonFormsMdtImport;

    // inline/common/forms/modalswap.js
    var CommonFormsModalSwap: typeof inlineCommonFormsModalSwap.CommonFormsModalSwap;
    type CommonFormsModalSwap = inlineCommonFormsModalSwap.CommonFormsModalSwap;

    // inline/common/forms/orderedselect.js
    var CommonFormsOrderedSelect: typeof inlineCommonFormsOrderedSelect.CommonFormsOrderedSelect;
    type CommonFormsOrderedSelect = inlineCommonFormsOrderedSelect.CommonFormsOrderedSelect;

    // inline/common/forms/passwordinput.js
    var CommonFormsPasswordInput: typeof inlineCommonFormsPasswordInput.CommonFormsPasswordInput;
    type CommonFormsPasswordInput = inlineCommonFormsPasswordInput.CommonFormsPasswordInput;

    // inline/common/forms/shared/levelSliderInitializer.js
    var LevelSliderInitializer: typeof inlineCommonFormsSharedLevelSliderInitializer.LevelSliderInitializer;
    type LevelSliderInitializer = inlineCommonFormsSharedLevelSliderInitializer.LevelSliderInitializer;

    // inline/common/general/dungeonsheet.js
    var DungeonSheet: typeof inlineCommonGeneralDungeonsheet.DungeonSheet;
    type DungeonSheet = inlineCommonGeneralDungeonsheet.DungeonSheet;

    // inline/common/general/dungeonstrip.js
    var DungeonStrip: typeof inlineCommonGeneralDungeonstrip.DungeonStrip;
    type DungeonStrip = inlineCommonGeneralDungeonstrip.DungeonStrip;

    // inline/common/general/menuitemsanchor.js
    var CommonGeneralMenuItemsAnchor: typeof inlineCommonGeneralMenuItemsAnchor.CommonGeneralMenuItemsAnchor;
    type CommonGeneralMenuItemsAnchor = inlineCommonGeneralMenuItemsAnchor.CommonGeneralMenuItemsAnchor;

    // inline/common/general/siteheader.js
    var shouldShrinkHeader: typeof inlineCommonGeneralSiteHeader.shouldShrinkHeader;
    var calculateNavbarCollapseMaxHeight: typeof inlineCommonGeneralSiteHeader.calculateNavbarCollapseMaxHeight;
    var HEADER_IMAGE_FALLBACK_SRC: typeof inlineCommonGeneralSiteHeader.HEADER_IMAGE_FALLBACK_SRC;
    var installHeaderImageFallback: typeof inlineCommonGeneralSiteHeader.installHeaderImageFallback;
    var installSkipLink: typeof inlineCommonGeneralSiteHeader.installSkipLink;
    var CommonGeneralSiteHeader: typeof inlineCommonGeneralSiteHeader.CommonGeneralSiteHeader;
    type CommonGeneralSiteHeader = inlineCommonGeneralSiteHeader.CommonGeneralSiteHeader;

    // inline/common/group/affixes.js
    var CommonGroupAffixes: typeof inlineCommonGroupAffixes.CommonGroupAffixes;
    type CommonGroupAffixes = inlineCommonGroupAffixes.CommonGroupAffixes;

    // inline/common/group/composition.js
    var CommonGroupComposition: typeof inlineCommonGroupComposition.CommonGroupComposition;
    type CommonGroupComposition = inlineCommonGroupComposition.CommonGroupComposition;

    // inline/common/maps/admineditsidebar.js
    var CommonMapsAdminEditSidebar: typeof inlineCommonMapsAdminEditSidebar.CommonMapsAdminEditSidebar;
    type CommonMapsAdminEditSidebar = inlineCommonMapsAdminEditSidebar.CommonMapsAdminEditSidebar;

    // inline/common/maps/combatlogrouteenemyfailures.js
    var CommonMapsCombatLogRouteEnemyFailures: typeof inlineCommonMapsCombatLogRouteEnemyFailures.CommonMapsCombatLogRouteEnemyFailures;
    type CommonMapsCombatLogRouteEnemyFailures = inlineCommonMapsCombatLogRouteEnemyFailures.CommonMapsCombatLogRouteEnemyFailures;

    // inline/common/maps/combatlogrouteenemyresolutions.js
    var CommonMapsCombatLogRouteEnemyResolutions: typeof inlineCommonMapsCombatLogRouteEnemyResolutions.CommonMapsCombatLogRouteEnemyResolutions;
    type CommonMapsCombatLogRouteEnemyResolutions = inlineCommonMapsCombatLogRouteEnemyResolutions.CommonMapsCombatLogRouteEnemyResolutions;

    // inline/common/maps/copymdtstring.js
    var CommonMapsCopyMdtString: typeof inlineCommonMapsCopyMdtString.CommonMapsCopyMdtString;
    type CommonMapsCopyMdtString = inlineCommonMapsCopyMdtString.CommonMapsCopyMdtString;

    // inline/common/maps/dungeonroutecompare.js
    var CommonMapsDungeonRouteCompare: typeof inlineCommonMapsDungeonRouteCompare.CommonMapsDungeonRouteCompare;
    type CommonMapsDungeonRouteCompare = inlineCommonMapsDungeonRouteCompare.CommonMapsDungeonRouteCompare;

    // inline/common/maps/dungeonroutesearchsidebar.js
    var CommonMapsDungeonRouteSearchSidebar: typeof inlineCommonMapsDungeonRouteSearchSidebar.CommonMapsDungeonRouteSearchSidebar;
    type CommonMapsDungeonRouteSearchSidebar = inlineCommonMapsDungeonRouteSearchSidebar.CommonMapsDungeonRouteSearchSidebar;

    // inline/common/maps/editsidebar/pullworkbench.js
    var PullWorkBench: typeof inlineCommonMapsEditsidebarPullworkbench.PullWorkBench;
    type PullWorkBench = inlineCommonMapsEditsidebarPullworkbench.PullWorkBench;

    // inline/common/maps/editsidebar/settingstab.js
    var SettingsTab: typeof inlineCommonMapsEditsidebarSettingstab.SettingsTab;
    type SettingsTab = inlineCommonMapsEditsidebarSettingstab.SettingsTab;

    // inline/common/maps/editsidebar/settingstabmap.js
    var SettingsTabMap: typeof inlineCommonMapsEditsidebarSettingstabmap.SettingsTabMap;
    type SettingsTabMap = inlineCommonMapsEditsidebarSettingstabmap.SettingsTabMap;

    // inline/common/maps/editsidebar/settingstabpull.js
    var SettingsTabPull: typeof inlineCommonMapsEditsidebarSettingstabpull.SettingsTabPull;
    type SettingsTabPull = inlineCommonMapsEditsidebarSettingstabpull.SettingsTabPull;

    // inline/common/maps/editsidebar/settingstabroute.js
    var SettingsTabRoute: typeof inlineCommonMapsEditsidebarSettingstabroute.SettingsTabRoute;
    type SettingsTabRoute = inlineCommonMapsEditsidebarSettingstabroute.SettingsTabRoute;

    // inline/common/maps/embedmessageapi.js
    var CommonMapsEmbedMessageApi: typeof inlineCommonMapsEmbedMessageApi.CommonMapsEmbedMessageApi;
    type CommonMapsEmbedMessageApi = inlineCommonMapsEmbedMessageApi.CommonMapsEmbedMessageApi;

    // inline/common/maps/embedtopbar.js
    var CommonMapsEmbedTopBar: typeof inlineCommonMapsEmbedTopBar.CommonMapsEmbedTopBar;
    type CommonMapsEmbedTopBar = inlineCommonMapsEmbedTopBar.CommonMapsEmbedTopBar;

    // inline/common/maps/handlers/heatoptionblurhandler.js
    var HeatOptionBlurHandler: typeof inlineCommonMapsHandlersHeatoptionblurhandler.HeatOptionBlurHandler;
    type HeatOptionBlurHandler = inlineCommonMapsHandlersHeatoptionblurhandler.HeatOptionBlurHandler;

    // inline/common/maps/handlers/heatoptionmaxhandler.js
    var HeatOptionMaxHandler: typeof inlineCommonMapsHandlersHeatoptionmaxhandler.HeatOptionMaxHandler;
    type HeatOptionMaxHandler = inlineCommonMapsHandlersHeatoptionmaxhandler.HeatOptionMaxHandler;

    // inline/common/maps/handlers/heatoptionmaxzoomhandler.js
    var HeatOptionMaxZoomHandler: typeof inlineCommonMapsHandlersHeatoptionmaxzoomhandler.HeatOptionMaxZoomHandler;
    type HeatOptionMaxZoomHandler = inlineCommonMapsHandlersHeatoptionmaxzoomhandler.HeatOptionMaxZoomHandler;

    // inline/common/maps/handlers/heatoptionminopacityhandler.js
    var HeatOptionMinOpacityHandler: typeof inlineCommonMapsHandlersHeatoptionminopacityhandler.HeatOptionMinOpacityHandler;
    type HeatOptionMinOpacityHandler = inlineCommonMapsHandlersHeatoptionminopacityhandler.HeatOptionMinOpacityHandler;

    // inline/common/maps/handlers/heatoptionradiushandler.js
    var HeatOptionRadiusHandler: typeof inlineCommonMapsHandlersHeatoptionradiushandler.HeatOptionRadiusHandler;
    type HeatOptionRadiusHandler = inlineCommonMapsHandlersHeatoptionradiushandler.HeatOptionRadiusHandler;

    // inline/common/maps/heatmapsearchsidebar.js
    var CommonMapsHeatmapSearchSidebar: typeof inlineCommonMapsHeatmapSearchSidebar.CommonMapsHeatmapSearchSidebar;
    type CommonMapsHeatmapSearchSidebar = inlineCommonMapsHeatmapSearchSidebar.CommonMapsHeatmapSearchSidebar;

    // inline/common/maps/killzonessidebar.js
    var CommonMapsKillZonesSidebar: typeof inlineCommonMapsKillZonesSidebar.CommonMapsKillZonesSidebar;
    type CommonMapsKillZonesSidebar = inlineCommonMapsKillZonesSidebar.CommonMapsKillZonesSidebar;

    // inline/common/maps/killzonessidebar/rowelement.js
    var RowElement: typeof inlineCommonMapsKillZonesSidebarRowelement.RowElement;
    type RowElement = inlineCommonMapsKillZonesSidebarRowelement.RowElement;

    // inline/common/maps/killzonessidebar/rowelementfloorswitch.js
    var RowElementFloorSwitch: typeof inlineCommonMapsKillZonesSidebarRowelementfloorswitch.RowElementFloorSwitch;
    type RowElementFloorSwitch = inlineCommonMapsKillZonesSidebarRowelementfloorswitch.RowElementFloorSwitch;

    // inline/common/maps/killzonessidebar/rowelementkillzone.js
    var RowElementKillZone: typeof inlineCommonMapsKillZonesSidebarRowelementkillzone.RowElementKillZone;
    type RowElementKillZone = inlineCommonMapsKillZonesSidebarRowelementkillzone.RowElementKillZone;

    // inline/common/maps/map.js
    var CommonMapsMap: typeof inlineCommonMapsMap.CommonMapsMap;
    type CommonMapsMap = inlineCommonMapsMap.CommonMapsMap;

    // inline/common/maps/routelegend.js
    var CommonMapsRouteLegend: typeof inlineCommonMapsRouteLegend.CommonMapsRouteLegend;
    type CommonMapsRouteLegend = inlineCommonMapsRouteLegend.CommonMapsRouteLegend;

    // inline/common/maps/sidebar.js
    var Sidebar: typeof inlineCommonMapsSidebar.Sidebar;
    type Sidebar = inlineCommonMapsSidebar.Sidebar;

    // inline/common/maps/sidebarnavigation.js
    var SidebarNavigation: typeof inlineCommonMapsSidebarnavigation.SidebarNavigation;
    type SidebarNavigation = inlineCommonMapsSidebarnavigation.SidebarNavigation;

    // inline/common/modal/mappingversion.js
    var CommonModalMappingVersion: typeof inlineCommonModalMappingVersion.CommonModalMappingVersion;
    type CommonModalMappingVersion = inlineCommonModalMappingVersion.CommonModalMappingVersion;

    // inline/common/modal/mdtimportoverwrite.js
    var CommonModalMdtImportOverwrite: typeof inlineCommonModalMdtImportOverwrite.CommonModalMdtImportOverwrite;
    type CommonModalMdtImportOverwrite = inlineCommonModalMdtImportOverwrite.CommonModalMdtImportOverwrite;

    // inline/common/search/filters/filter.js
    var SearchFilter: typeof inlineCommonSearchFiltersFilter.SearchFilter;
    type SearchFilter = inlineCommonSearchFiltersFilter.SearchFilter;

    // inline/common/search/filters/filterexcludedenemies.js
    var SearchFilterExcludedEnemies: typeof inlineCommonSearchFiltersFilterexcludedenemies.SearchFilterExcludedEnemies;
    type SearchFilterExcludedEnemies = inlineCommonSearchFiltersFilterexcludedenemies.SearchFilterExcludedEnemies;

    // inline/common/search/filters/filterimageselect.js
    var SearchFilterImageSelect: typeof inlineCommonSearchFiltersFilterimageselect.SearchFilterImageSelect;
    type SearchFilterImageSelect = inlineCommonSearchFiltersFilterimageselect.SearchFilterImageSelect;

    // inline/common/search/filters/filterimageselectaffixes.js
    var SearchFilterAffixes: typeof inlineCommonSearchFiltersFilterimageselectaffixes.SearchFilterAffixes;
    type SearchFilterAffixes = inlineCommonSearchFiltersFilterimageselectaffixes.SearchFilterAffixes;

    // inline/common/search/filters/filterincludedenemies.js
    var SearchFilterIncludedEnemies: typeof inlineCommonSearchFiltersFilterincludedenemies.SearchFilterIncludedEnemies;
    type SearchFilterIncludedEnemies = inlineCommonSearchFiltersFilterincludedenemies.SearchFilterIncludedEnemies;

    // inline/common/search/filters/filterinput.js
    var SearchFilterInput: typeof inlineCommonSearchFiltersFilterinput.SearchFilterInput;
    type SearchFilterInput = inlineCommonSearchFiltersFilterinput.SearchFilterInput;

    // inline/common/search/filters/filterinputchange.js
    var SearchFilterInputChange: typeof inlineCommonSearchFiltersFilterinputchange.SearchFilterInputChange;
    type SearchFilterInputChange = inlineCommonSearchFiltersFilterinputchange.SearchFilterInputChange;

    // inline/common/search/filters/filterinputduration.js
    var SearchFilterDuration: typeof inlineCommonSearchFiltersFilterinputduration.SearchFilterDuration;
    type SearchFilterDuration = inlineCommonSearchFiltersFilterinputduration.SearchFilterDuration;

    // inline/common/search/filters/filterinputitemlevel.js
    var SearchFilterItemLevel: typeof inlineCommonSearchFiltersFilterinputitemlevel.SearchFilterItemLevel;
    type SearchFilterItemLevel = inlineCommonSearchFiltersFilterinputitemlevel.SearchFilterItemLevel;

    // inline/common/search/filters/filterinputkeylevel.js
    var SearchFilterKeyLevel: typeof inlineCommonSearchFiltersFilterinputkeylevel.SearchFilterKeyLevel;
    type SearchFilterKeyLevel = inlineCommonSearchFiltersFilterinputkeylevel.SearchFilterKeyLevel;

    // inline/common/search/filters/filterinputminsamplesrequired.js
    var SearchFilterMinSamplesRequired: typeof inlineCommonSearchFiltersFilterinputminsamplesrequired.SearchFilterMinSamplesRequired;
    type SearchFilterMinSamplesRequired = inlineCommonSearchFiltersFilterinputminsamplesrequired.SearchFilterMinSamplesRequired;

    // inline/common/search/filters/filterinputmythiclevel.js
    var SearchFilterMythicLevel: typeof inlineCommonSearchFiltersFilterinputmythiclevel.SearchFilterMythicLevel;
    type SearchFilterMythicLevel = inlineCommonSearchFiltersFilterinputmythiclevel.SearchFilterMythicLevel;

    // inline/common/search/filters/filterinputplayerdeaths.js
    var SearchFilterPlayerDeaths: typeof inlineCommonSearchFiltersFilterinputplayerdeaths.SearchFilterPlayerDeaths;
    type SearchFilterPlayerDeaths = inlineCommonSearchFiltersFilterinputplayerdeaths.SearchFilterPlayerDeaths;

    // inline/common/search/filters/filterinputtext.js
    var SearchFilterInputText: typeof inlineCommonSearchFiltersFilterinputtext.SearchFilterInputText;
    type SearchFilterInputText = inlineCommonSearchFiltersFilterinputtext.SearchFilterInputText;

    // inline/common/search/filters/filterinputtexttitle.js
    var SearchFilterTitle: typeof inlineCommonSearchFiltersFilterinputtexttitle.SearchFilterTitle;
    type SearchFilterTitle = inlineCommonSearchFiltersFilterinputtexttitle.SearchFilterTitle;

    // inline/common/search/filters/filterinputtextuser.js
    var SearchFilterUser: typeof inlineCommonSearchFiltersFilterinputtextuser.SearchFilterUser;
    type SearchFilterUser = inlineCommonSearchFiltersFilterinputtextuser.SearchFilterUser;

    // inline/common/search/filters/filterinputweeklyaffixgroups.js
    var SearchFilterWeeklyAffixGroups: typeof inlineCommonSearchFiltersFilterinputweeklyaffixgroups.SearchFilterWeeklyAffixGroups;
    type SearchFilterWeeklyAffixGroups = inlineCommonSearchFiltersFilterinputweeklyaffixgroups.SearchFilterWeeklyAffixGroups;

    // inline/common/search/filters/filterpassthrough.js
    var SearchFilterPassThrough: typeof inlineCommonSearchFiltersFilterpassthrough.SearchFilterPassThrough;
    type SearchFilterPassThrough = inlineCommonSearchFiltersFilterpassthrough.SearchFilterPassThrough;

    // inline/common/search/filters/filterradio.js
    var SearchFilterRadio: typeof inlineCommonSearchFiltersFilterradio.SearchFilterRadio;
    type SearchFilterRadio = inlineCommonSearchFiltersFilterradio.SearchFilterRadio;

    // inline/common/search/filters/filterradiodatatype.js
    var SearchFilterRadioDataType: typeof inlineCommonSearchFiltersFilterradiodatatype.SearchFilterRadioDataType;
    type SearchFilterRadioDataType = inlineCommonSearchFiltersFilterradiodatatype.SearchFilterRadioDataType;

    // inline/common/search/filters/filterradioeventtype.js
    var SearchFilterRadioEventType: typeof inlineCommonSearchFiltersFilterradioeventtype.SearchFilterRadioEventType;
    type SearchFilterRadioEventType = inlineCommonSearchFiltersFilterradioeventtype.SearchFilterRadioEventType;

    // inline/common/search/filters/filterradioregion.js
    var SearchFilterRadioRegion: typeof inlineCommonSearchFiltersFilterradioregion.SearchFilterRadioRegion;
    type SearchFilterRadioRegion = inlineCommonSearchFiltersFilterradioregion.SearchFilterRadioRegion;

    // inline/common/search/filters/filterselect.js
    var SearchFilterSelect: typeof inlineCommonSearchFiltersFilterselect.SearchFilterSelect;
    type SearchFilterSelect = inlineCommonSearchFiltersFilterselect.SearchFilterSelect;

    // inline/common/search/filters/filterselectclasses.js
    var SearchFilterClasses: typeof inlineCommonSearchFiltersFilterselectclasses.SearchFilterClasses;
    type SearchFilterClasses = inlineCommonSearchFiltersFilterselectclasses.SearchFilterClasses;

    // inline/common/search/filters/filterselectclassesplayerdeaths.js
    var SearchFilterClassesPlayerDeaths: typeof inlineCommonSearchFiltersFilterselectclassesplayerdeaths.SearchFilterClassesPlayerDeaths;
    type SearchFilterClassesPlayerDeaths = inlineCommonSearchFiltersFilterselectclassesplayerdeaths.SearchFilterClassesPlayerDeaths;

    // inline/common/search/filters/filterselectplayerspells.js
    var SearchFilterPlayerSpells: typeof inlineCommonSearchFiltersFilterselectplayerspells.SearchFilterPlayerSpells;
    type SearchFilterPlayerSpells = inlineCommonSearchFiltersFilterselectplayerspells.SearchFilterPlayerSpells;

    // inline/common/search/filters/filterselectspecializations.js
    var SearchFilterSpecializations: typeof inlineCommonSearchFiltersFilterselectspecializations.SearchFilterSpecializations;
    type SearchFilterSpecializations = inlineCommonSearchFiltersFilterselectspecializations.SearchFilterSpecializations;

    // inline/common/search/filters/filterselectspecializationsplayerdeaths.js
    var SearchFilterSpecializationsPlayerDeaths: typeof inlineCommonSearchFiltersFilterselectspecializationsplayerdeaths.SearchFilterSpecializationsPlayerDeaths;
    type SearchFilterSpecializationsPlayerDeaths = inlineCommonSearchFiltersFilterselectspecializationsplayerdeaths.SearchFilterSpecializationsPlayerDeaths;

    // inline/common/search/filters/handlers/durationhandler.js
    var DurationHandler: typeof inlineCommonSearchFiltersHandlersDurationhandler.DurationHandler;
    type DurationHandler = inlineCommonSearchFiltersHandlersDurationhandler.DurationHandler;

    // inline/common/search/searchhandler.js
    var SearchHandler: typeof inlineCommonSearchSearchhandler.SearchHandler;
    type SearchHandler = inlineCommonSearchSearchhandler.SearchHandler;

    // inline/common/search/searchhandlercombatlogrouteenemyfailures.js
    var SearchHandlerCombatLogRouteEnemyFailures: typeof inlineCommonSearchSearchhandlercombatlogrouteenemyfailures.SearchHandlerCombatLogRouteEnemyFailures;
    type SearchHandlerCombatLogRouteEnemyFailures = inlineCommonSearchSearchhandlercombatlogrouteenemyfailures.SearchHandlerCombatLogRouteEnemyFailures;

    // inline/common/search/searchhandlercombatlogrouteenemyresolutions.js
    var SearchHandlerCombatLogRouteEnemyResolutions: typeof inlineCommonSearchSearchhandlercombatlogrouteenemyresolutions.SearchHandlerCombatLogRouteEnemyResolutions;
    type SearchHandlerCombatLogRouteEnemyResolutions = inlineCommonSearchSearchhandlercombatlogrouteenemyresolutions.SearchHandlerCombatLogRouteEnemyResolutions;

    // inline/common/search/searchhandlerdungeonroute.js
    var SearchHandlerDungeonRoute: typeof inlineCommonSearchSearchhandlerdungeonroute.SearchHandlerDungeonRoute;
    type SearchHandlerDungeonRoute = inlineCommonSearchSearchhandlerdungeonroute.SearchHandlerDungeonRoute;

    // inline/common/search/searchhandlerdungeonroutecategory.js
    var SearchHandlerDungeonRouteCategory: typeof inlineCommonSearchSearchhandlerdungeonroutecategory.SearchHandlerDungeonRouteCategory;
    type SearchHandlerDungeonRouteCategory = inlineCommonSearchSearchhandlerdungeonroutecategory.SearchHandlerDungeonRouteCategory;

    // inline/common/search/searchhandlerdungeonroutepicker.js
    var SearchHandlerDungeonRoutePicker: typeof inlineCommonSearchSearchhandlerdungeonroutepicker.SearchHandlerDungeonRoutePicker;
    type SearchHandlerDungeonRoutePicker = inlineCommonSearchSearchhandlerdungeonroutepicker.SearchHandlerDungeonRoutePicker;

    // inline/common/search/searchhandlerdungeonroutesearch.js
    var SearchHandlerDungeonRouteSearch: typeof inlineCommonSearchSearchhandlerdungeonroutesearch.SearchHandlerDungeonRouteSearch;
    type SearchHandlerDungeonRouteSearch = inlineCommonSearchSearchhandlerdungeonroutesearch.SearchHandlerDungeonRouteSearch;

    // inline/common/search/searchhandlerheatmap.js
    var SearchHandlerHeatmap: typeof inlineCommonSearchSearchhandlerheatmap.SearchHandlerHeatmap;
    type SearchHandlerHeatmap = inlineCommonSearchSearchhandlerheatmap.SearchHandlerHeatmap;

    // inline/common/search/searchparams.js
    var SearchParams: typeof inlineCommonSearchSearchparams.SearchParams;
    type SearchParams = inlineCommonSearchSearchparams.SearchParams;

    // inline/common/tag/tagmanager.js
    var CommonTagTagManager: typeof inlineCommonTagTagManager.CommonTagTagManager;
    type CommonTagTagManager = inlineCommonTagTagManager.CommonTagTagManager;

    // inline/dungeonroute/discover/discover.js
    var DungeonRouteDiscoverDiscover: typeof inlineDungeonRouteDiscoverDiscover.DungeonRouteDiscoverDiscover;
    type DungeonRouteDiscoverDiscover = inlineDungeonRouteDiscoverDiscover.DungeonRouteDiscoverDiscover;

    // inline/dungeonroute/discover/searchloadmore.js
    var DungeonRouteDiscoverSearchLoadMore: typeof inlineDungeonRouteDiscoverSearchLoadMore.DungeonRouteDiscoverSearchLoadMore;
    type DungeonRouteDiscoverSearchLoadMore = inlineDungeonRouteDiscoverSearchLoadMore.DungeonRouteDiscoverSearchLoadMore;

    // inline/dungeonroute/discover/thumbnailrefresh.js
    var ThumbnailRefresh: typeof inlineDungeonrouteDiscoverThumbnailrefresh.ThumbnailRefresh;
    type ThumbnailRefresh = inlineDungeonrouteDiscoverThumbnailrefresh.ThumbnailRefresh;

    // inline/dungeonroute/edit.js
    var DungeonRouteEdit: typeof inlineDungeonRouteEdit.DungeonRouteEdit;
    type DungeonRouteEdit = inlineDungeonRouteEdit.DungeonRouteEdit;

    // inline/dungeonroute/livesession.js
    var DungeonRouteLiveSession: typeof inlineDungeonRouteLiveSession.DungeonRouteLiveSession;
    type DungeonRouteLiveSession = inlineDungeonRouteLiveSession.DungeonRouteLiveSession;

    // inline/dungeonroute/table.js
    var DungeonRouteTable: typeof inlineDungeonRouteTable.DungeonRouteTable;
    type DungeonRouteTable = inlineDungeonRouteTable.DungeonRouteTable;

    // inline/dungeonroute/tabletags.js
    var DungeonRouteTableTagsHandler: typeof inlineDungeonRouteTabletags.DungeonRouteTableTagsHandler;
    type DungeonRouteTableTagsHandler = inlineDungeonRouteTabletags.DungeonRouteTableTagsHandler;

    // inline/dungeonroute/tableteam.js
    var DungeonRouteTableTeam: typeof inlineDungeonRouteTableteam.DungeonRouteTableTeam;
    type DungeonRouteTableTeam = inlineDungeonRouteTableteam.DungeonRouteTableTeam;

    // inline/dungeonroute/tableview.js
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

    // inline/home/layout.js
    var HomeLayout: typeof inlineHomeLayout.HomeLayout;
    type HomeLayout = inlineHomeLayout.HomeLayout;

    // inline/layouts/app.js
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
    var showInfoNotification: typeof inlineLayoutsApp.showInfoNotification;
    var mdtExportAjaxErrorFn: typeof inlineLayoutsApp.mdtExportAjaxErrorFn;
    var showWarningNotification: typeof inlineLayoutsApp.showWarningNotification;
    var showErrorNotification: typeof inlineLayoutsApp.showErrorNotification;

    // inline/layouts/mdt/stringnotices.js
    var MdtStringNotices: typeof inlineLayoutsMdtStringnotices.MdtStringNotices;
    type MdtStringNotices = inlineLayoutsMdtStringnotices.MdtStringNotices;

    // inline/layouts/mdt/stringnoticeserrors.js
    var MdtStringNoticesErrors: typeof inlineLayoutsMdtStringnoticeserrors.MdtStringNoticesErrors;
    type MdtStringNoticesErrors = inlineLayoutsMdtStringnoticeserrors.MdtStringNoticesErrors;

    // inline/layouts/mdt/stringnoticeswarnings.js
    var MdtStringNoticesWarnings: typeof inlineLayoutsMdtStringnoticeswarnings.MdtStringNoticesWarnings;
    type MdtStringNoticesWarnings = inlineLayoutsMdtStringnoticeswarnings.MdtStringNoticesWarnings;

    // inline/modal/active.js
    var ModalActive: typeof inlineModalActive.ModalActive;
    type ModalActive = inlineModalActive.ModalActive;

    // inline/modal/lazy.js
    var ModalLazy: typeof inlineModalLazy.ModalLazy;
    type ModalLazy = inlineModalLazy.ModalLazy;

    // inline/profile/edit.js
    var ProfileEdit: typeof inlineProfileEdit.ProfileEdit;
    type ProfileEdit = inlineProfileEdit.ProfileEdit;

    // inline/profile/edittabs/creator.js
    var ProfileEditTabsCreator: typeof inlineProfileEditTabsCreator.ProfileEditTabsCreator;
    type ProfileEditTabsCreator = inlineProfileEditTabsCreator.ProfileEditTabsCreator;

    // inline/profile/view.js
    var ProfileView: typeof inlineProfileView.ProfileView;
    type ProfileView = inlineProfileView.ProfileView;

    // inline/team/edit.js
    var TeamEdit: typeof inlineTeamEdit.TeamEdit;
    type TeamEdit = inlineTeamEdit.TeamEdit;

    // inline/team/list.js
    var TeamList: typeof inlineTeamList.TeamList;
    type TeamList = inlineTeamList.TeamList;

    // inline/inlineregistry.js
    var INLINE_CODE_CLASSES: typeof inlineInlineregistry.INLINE_CODE_CLASSES;

    // inline/inlinemanager.js
    var InlineManager: typeof inlineInlinemanager.InlineManager;
    type InlineManager = inlineInlinemanager.InlineManager;
}
