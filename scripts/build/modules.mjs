import path from 'node:path';
import {buildSync} from 'esbuild';

export const MODULE_ENTRY = 'resources/assets/js/custom/modules.js';
export const MODULE_ROOT = 'resources/assets/js/custom/';

/**
 * Bundles the custom/ files that are ES modules into public/js/custom-modules-{version}.js.
 *
 * The layout loads it right before custom-{version}.js, whose global-scope scripts reach the
 * converted code through window. It is an IIFE script rather than a <script type="module"> so it
 * runs synchronously, in document order.
 *
 * @param {string} rootDir
 * @param {string} version
 * @param {boolean} production
 */
export function buildModuleBundle(rootDir, version, production) {
    const result = buildSync(moduleBundleOptions(rootDir, version, production));

    assertCustomInputsOnly(result.metafile);
}

/**
 * @param {string} rootDir
 * @param {string} version
 * @param {boolean} production
 * @returns {import('esbuild').BuildOptions}
 */
export function moduleBundleOptions(rootDir, version, production) {
    return {
        absWorkingDir: rootDir,
        entryPoints: [MODULE_ENTRY],
        bundle: true,
        outfile: path.join('public', 'js', `custom-modules-${version}.js`),
        format: 'iife',
        platform: 'browser',
        minify: production,
        sourcemap: production ? false : 'linked',
        metafile: true,
        logLevel: 'warning',
    };
}

/**
 * jQuery, Leaflet and Handlebars stay window globals: importing one would bundle a second copy
 * next to the one app.js puts on window, and its jQuery plugins would register on the wrong one.
 *
 * @param {import('esbuild').Metafile} metafile
 */
export function assertCustomInputsOnly(metafile) {
    const foreign = Object.keys(metafile.inputs).filter(input => !input.startsWith(MODULE_ROOT));

    if (foreign.length > 0) {
        throw new Error(`The custom/ module bundle may only import files under ${MODULE_ROOT} - vendor libraries stay window globals:\n  ${foreign.join('\n  ')}`);
    }
}
