import fs from 'node:fs';
import path from 'node:path';
import fg from 'fast-glob';
import {transformSync} from 'esbuild';

/** Scripts that make up public/js/lib-{version}.js (was mix.babel('resources/assets/lib/**')). */
export const libScriptsGlob = 'resources/assets/lib/**/*.js';

/**
 * Builds public/js/lib-{version}.js (replaces mix.babel).
 *
 * The inputs are vendored global-scope scripts (no modules) that other code reaches by their
 * global names. The output must therefore stay a plain script, and top-level names must survive
 * minification — esbuild's transform API guarantees that: unlike its bundler, it never renames
 * top-level symbols.
 *
 * @param {string} rootDir
 * @param {string} version
 * @param {boolean} production
 */
export function buildLibBundle(rootDir, version, production) {
    writeScriptBundle(expandScriptList(rootDir, [libScriptsGlob]), path.join(rootDir, 'public', 'js', `lib-${version}.js`), production);
}

/**
 * Expands glob entries in the ordered script list to concrete paths (alphabetical, so builds are
 * deterministic), keeping plain paths in their hand-ordered position.
 *
 * @param {string} rootDir
 * @param {string[]} entries
 * @returns {string[]} Absolute file paths.
 */
export function expandScriptList(rootDir, entries) {
    const files = [];
    for (const entry of entries) {
        if (fg.isDynamicPattern(entry)) {
            files.push(...fg.sync(entry, {cwd: rootDir, absolute: true}).sort());
        } else {
            files.push(path.join(rootDir, entry));
        }
    }

    return files;
}

/**
 * Concatenates global-scope scripts into one plain script, minified in production.
 *
 * @param {string[]} files Absolute file paths.
 * @param {string} outFile
 * @param {boolean} production
 */
export function writeScriptBundle(files, outFile, production) {
    let code = files.map(file => fs.readFileSync(file, 'utf8')).join('\n');

    if (production) {
        code = transformSync(code, {minify: true}).code;
    }

    fs.mkdirSync(path.dirname(outFile), {recursive: true});
    fs.writeFileSync(outFile, code);
}
