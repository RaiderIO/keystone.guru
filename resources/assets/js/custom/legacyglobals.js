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
);
