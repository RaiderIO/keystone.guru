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
    // messages and handlers, maptilelayer.js, hotkeys.js, the Models block (models/, the
    // polyline, kill zone and icon visuals, routeoverlay/), input/, mapstate/, the canvas enemy
    // renderer, enemyvisuals/ and mapcontrols/ are ES modules, bundled by scripts/build/modules.mjs
    // into custom-modules-{version}.js; the layout loads that bundle first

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
