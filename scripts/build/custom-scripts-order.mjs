/**
 * Ordered list of scripts that make up public/js/custom-{version}.js.
 *
 * Moved verbatim from webpack.mix.js — these files are global-scope scripts (no modules), so
 * concatenation order is load-bearing.
 *
 * Plain paths are files; entries ending in a glob are expanded (sorted alphabetically) at build
 * time by concat.mjs.
 */
export const customScripts = [
    // Pre-compiled handlebars
    'resources/assets/js/handlebars.js',

    // Every custom/ file except windowexports.js is an ES module, bundled by scripts/build/modules.mjs into
    // custom-modules-{version}.js; the layout loads that bundle first

    // The names Blade calls into, put on window
    'resources/assets/js/custom/windowexports.js',
];

/** Scripts that make up public/js/lib-{version}.js (was mix.babel('resources/assets/lib/**')). */
export const libScriptsGlob = 'resources/assets/lib/**/*.js';
