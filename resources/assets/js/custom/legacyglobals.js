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
);
