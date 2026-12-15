/**
 * Ordered list of scripts that make up public/js/custom-{version}.js.
 *
 * Moved verbatim from webpack.mix.js — these files are global-scope scripts (no modules), so
 * concatenation order is load-bearing: base classes must precede subclasses, and every class
 * inlineregistry.js names must precede it.
 *
 * Plain paths are files; entries ending in a glob are expanded (sorted alphabetically) at build
 * time by concat.mjs.
 */
export const customScripts = [
    // Pre-compiled handlebars
    'resources/assets/js/handlebars.js',

    // colorutil.js through signalable.js, the map plugins, the map object groups, the managers that
    // depend on them, the map contexts, statemanager.js, dungeonmap.js, the echo objects,
    // messages and handlers, maptilelayer.js, hotkeys.js and the Models block (models/, the
    // polyline, kill zone and icon visuals, routeoverlay/) are ES modules, bundled by
    // scripts/build/modules.mjs into custom-modules-{version}.js; the layout loads that bundle first

    'resources/assets/js/custom/input/usermousepositionplayer.js',
    'resources/assets/js/custom/input/playerpositionplayer.js',

    'resources/assets/js/custom/mapstate/mapstate.js',
    'resources/assets/js/custom/mapstate/editmapstate.js',
    'resources/assets/js/custom/mapstate/deletemapstate.js',
    'resources/assets/js/custom/mapstate/pathermapstate.js',
    'resources/assets/js/custom/mapstate/mapobjectmapstate.js',
    'resources/assets/js/custom/mapstate/addkillzonemapstate.js',
    'resources/assets/js/custom/mapstate/addawakenedobeliskgatewaymapstate.js',
    'resources/assets/js/custom/mapstate/raidmarkerselectmapstate.js',
    'resources/assets/js/custom/mapstate/enemyselection/enemyselection.js',
    'resources/assets/js/custom/mapstate/enemyselection/dungeonroutesearchenemyselection.js',
    'resources/assets/js/custom/mapstate/enemyselection/editkillzoneenemyselection.js',
    'resources/assets/js/custom/mapstate/enemyselection/enemyforcescheckpointenemyselection.js',
    'resources/assets/js/custom/mapstate/enemyselection/enemypatrolenemyselection.js',
    'resources/assets/js/custom/mapstate/enemyselection/enemymultieditenemyselection.js',
    'resources/assets/js/custom/mapstate/enemyselection/mdtenemyselection.js',
    'resources/assets/js/custom/mapstate/enemyselection/selectkillzoneenemyselectionoverpull.js',
    'resources/assets/js/custom/mapstate/enemyselection/viewkillzoneenemyselection.js',

    // The canvas enemy renderer, used by EnemyVisual and EnemyMapObjectGroup when it is enabled
    'resources/assets/js/custom/enemyvisuals/canvas/enemycanvasstyleprobe.js',
    'resources/assets/js/custom/enemyvisuals/canvas/enemycanvasspritecache.js',
    'resources/assets/js/custom/enemyvisuals/canvas/enemypath.js',
    'resources/assets/js/custom/enemyvisuals/enemyvisual.js',
    'resources/assets/js/custom/enemyvisuals/enemyvisualicon.js',
    'resources/assets/js/custom/enemyvisuals/enemyvisualmain.js',
    'resources/assets/js/custom/enemyvisuals/enemyvisualmainenemyclass.js',
    'resources/assets/js/custom/enemyvisuals/enemyvisualmainenemyforces.js',
    'resources/assets/js/custom/enemyvisuals/enemyvisualmainenemygroup.js',
    'resources/assets/js/custom/enemyvisuals/enemyvisualmainenemyportrait.js',
    'resources/assets/js/custom/enemyvisuals/enemyvisualmainenemyskippable.js',
    'resources/assets/js/custom/enemyvisuals/enemyvisualmainmdt.js',
    'resources/assets/js/custom/enemyvisuals/enemyvisualmainnpctype.js',

    'resources/assets/js/custom/enemyvisuals/modifiers/modifier.js',
    'resources/assets/js/custom/enemyvisuals/modifiers/modifierraidmarker.js',
    'resources/assets/js/custom/enemyvisuals/modifiers/modifierteeming.js',
    'resources/assets/js/custom/enemyvisuals/modifiers/modifiertruesight.js',

    'resources/assets/js/custom/mapcontrols/mapcontrol.js',
    'resources/assets/js/custom/mapcontrols/addisplaycontrols.js',
    'resources/assets/js/custom/mapcontrols/drawcontrols.js',
    'resources/assets/js/custom/mapcontrols/dungeonspeedrunrequirednpcscontrols.js',
    'resources/assets/js/custom/mapcontrols/echocontrols.js',
    'resources/assets/js/custom/mapcontrols/enemyforcescontrols.js',
    'resources/assets/js/custom/mapcontrols/enemyvisualcontrols.js',
    'resources/assets/js/custom/mapcontrols/factiondisplaycontrols.js',

    'resources/assets/js/custom/admin/enemyattaching.js',
    // Shared by adminenemypatrol.js and adminenemyforcescheckpoint.js
    'resources/assets/js/custom/admin/adminenemyconnections.js',
    'resources/assets/js/custom/admin/admindungeonmap.js',
    'resources/assets/js/custom/admin/adminenemy.js',
    'resources/assets/js/custom/admin/adminenemymultiedit.js',
    'resources/assets/js/custom/admin/adminenemypack.js',
    'resources/assets/js/custom/admin/adminenemypatrol.js',
    'resources/assets/js/custom/admin/adminfloorunion.js',
    'resources/assets/js/custom/admin/adminfloorunionarea.js',
    'resources/assets/js/custom/admin/admindrawcontrols.js',
    'resources/assets/js/custom/admin/adminpanelcontrols.js',
    'resources/assets/js/custom/admin/admindungeonfloorswitchmarker.js',
    'resources/assets/js/custom/admin/admindungeonstart.js',
    'resources/assets/js/custom/admin/admindungeontransport.js',
    'resources/assets/js/custom/admin/adminmapicon.js',
    'resources/assets/js/custom/admin/adminmountablearea.js',
    // Depends on models/enemyforcescheckpoint.js (base class)
    'resources/assets/js/custom/admin/adminenemyforcescheckpoint.js',

    // Inline code
    'resources/assets/js/custom/inline/inlinemanager.js',
    'resources/assets/js/custom/inline/inlinecode.js',
    'resources/assets/js/custom/inline/inlinecodeajaxbatchprocessor.js',

    // All inline code last (exclude colocated *.test.js vitest files, which would
    // otherwise be concatenated into the production bundle and clash on redeclaration)
    'resources/assets/js/custom/inline/*/**/!(*.test).js',
    // Reads every inline class when it runs
    'resources/assets/js/custom/inline/inlineregistry.js',

    // The names Blade calls into, put on window
    'resources/assets/js/custom/windowexports.js',
];

/** Scripts that make up public/js/lib-{version}.js (was mix.babel('resources/assets/lib/**')). */
export const libScriptsGlob = 'resources/assets/lib/**/*.js';
