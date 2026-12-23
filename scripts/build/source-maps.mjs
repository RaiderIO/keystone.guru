import fs from 'node:fs';
import path from 'node:path';
import {decode, encode} from '@jridgewell/sourcemap-codec';
import {buildSync} from 'esbuild';

/** Where production builds write their source maps: outside public/, so no upload or web server can publish them. */
export const SOURCE_MAP_DIR = 'sourcemaps';

/**
 * Runs an esbuild bundle. A dev build links its map next to the bundle; a production build writes it to
 * SOURCE_MAP_DIR and leaves no reference to it in the bundle.
 *
 * @template {import('esbuild').BuildOptions} T
 * @param {string} rootDir
 * @param {T} options
 * @param {boolean} production
 * @returns {import('esbuild').BuildResult<T>}
 */
export function buildBundle(rootDir, options, production) {
    if (!production) {
        return buildSync({...options, sourcemap: 'linked'});
    }

    const result = buildSync({...options, sourcemap: 'external', write: false});
    for (const file of result.outputFiles) {
        if (file.path.endsWith('.map')) {
            const map = JSON.parse(file.text);
            const dir = path.dirname(file.path);
            // A vendor's own map can name its sources by URL (webpack:/...)
            map.sources = map.sources.map(source => /^[a-z][a-z+.-]+:/i.test(source) ? source : toRepositoryPath(rootDir, path.resolve(dir, source)));
            writeSourceMap(rootDir, path.basename(file.path, '.map'), map);
        } else {
            fs.mkdirSync(path.dirname(file.path), {recursive: true});
            fs.writeFileSync(file.path, file.contents);
        }
    }

    return result;
}

/**
 * Turns the map of a minified concatenation, which knows it as one source, into a map of the files it was
 * concatenated from.
 *
 * @param {string} mapJson
 * @param {{source: string, content: string}[]} parts In concatenation order.
 * @param {string} separator
 * @returns {Object}
 */
export function splitConcatenatedMap(mapJson, parts, separator) {
    const map = JSON.parse(mapJson);
    const firstLines = [];
    let concatenated = '';
    for (const part of parts) {
        firstLines.push(countLineBreaks(concatenated));
        concatenated += part.content + separator;
    }

    const mappings = decode(map.mappings).map(segments => segments.map(segment => {
        if (segment.length === 1) {
            return segment;
        }
        const [generatedColumn, , line, ...rest] = segment;
        const index = firstLines.findLastIndex(firstLine => firstLine <= line);

        return [generatedColumn, index, line - firstLines[index], ...rest];
    }));

    return {
        ...map,
        sources: parts.map(part => part.source),
        sourcesContent: parts.map(part => part.content),
        mappings: encode(mappings),
    };
}

/**
 * @param {string} rootDir
 * @param {string} bundleName The bundle's file name, e.g. `app-{version}.js`.
 * @param {Object} map
 */
export function writeSourceMap(rootDir, bundleName, map) {
    const dir = path.join(rootDir, SOURCE_MAP_DIR);
    fs.mkdirSync(dir, {recursive: true});
    fs.writeFileSync(path.join(dir, `${bundleName}.map`), JSON.stringify(map));
}

/**
 * @param {string} rootDir
 * @param {string} file Absolute file path.
 * @returns {string}
 */
export function toRepositoryPath(rootDir, file) {
    return path.relative(rootDir, file).split(path.sep).join('/');
}

/**
 * Counts what esbuild counts as a line break, which is more than \n.
 *
 * @param {string} text
 * @returns {number}
 */
function countLineBreaks(text) {
    return (text.match(/\r\n|[\n\r\u2028\u2029]/g) ?? []).length;
}
