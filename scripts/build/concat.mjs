import fs from 'node:fs';
import path from 'node:path';
import fg from 'fast-glob';
import {transformSync} from 'esbuild';
import {splitConcatenatedMap, toRepositoryPath, writeSourceMap} from './source-maps.mjs';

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
    writeScriptBundle(expandScriptList(rootDir, [libScriptsGlob]), path.join(rootDir, 'public', 'js', `lib-${version}.js`), production, rootDir);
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
 * @param {string|null} sourceMapRootDir Set to also write a source map of the minified bundle for this repository root.
 */
export function writeScriptBundle(files, outFile, production, sourceMapRootDir = null) {
    const contents = files.map(file => fs.readFileSync(file, 'utf8'));
    let code = contents.join('\n');

    if (production) {
        const result = transformSync(code, {minify: true, sourcemap: sourceMapRootDir === null ? false : 'external'});
        code = result.code;

        if (sourceMapRootDir !== null) {
            const parts = files.map((file, index) => ({source: toRepositoryPath(sourceMapRootDir, file), content: contents[index]}));
            writeSourceMap(sourceMapRootDir, path.basename(outFile), splitConcatenatedMap(result.map, parts, '\n'));
        }
    }

    fs.mkdirSync(path.dirname(outFile), {recursive: true});
    fs.writeFileSync(outFile, code);
}
