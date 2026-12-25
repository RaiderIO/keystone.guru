// Splits the nightly coverage run over PHPUnit processes on one runner and joins what they write.
//
// Usage: node scripts/ci/nightly/shards.mjs split --config <phpunit.xml> --shards <n>
//        node scripts/ci/nightly/shards.mjs merge --shards <n> --map <out.json> --summary <file>
//
// `split` writes phpunit.shard-<name>.xml next to the configuration, <name> being 1..n and `serial`. `merge`
// reads test-impact-map-<name>.json and coverage-<name>.xml from the repository root.
import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
import {selectedPhpunitConfig} from '../select-php-tests.mjs';

const TEST_FILE_PATTERN = /^(Feature|Unit)\/.+Test\.php$/;

// LOCK TABLES waits on any other connection to the schema, so these run after the rest, as in php-tests.yml.
const SERIAL_PATTERN = /#\[Group\(['"]HoldsTableLock['"]\)\]/;
const SERIAL = 'serial';

// As many as php-coverage.yml runs.
export const SHARDS = 4;

export const shardNames = shards => [...Array.from({length: shards}, (_, index) => String(index + 1)), SERIAL];

/**
 * Deals the files out in turn. Neighbours in the list test the same code and take about as long.
 *
 * @param {{path: string, content: string}[]} testFiles
 * @param {number} shards
 * @returns {Object<string, string[]>} Shard name => test files
 */
export function splitTests(testFiles, shards) {
    const split = Object.fromEntries(shardNames(shards).map(name => [name, []]));
    let next = 0;
    for (const file of [...testFiles].sort((a, b) => a.path < b.path ? -1 : 1)) {
        split[SERIAL_PATTERN.test(file.content) ? SERIAL : String(next++ % shards + 1)].push(file.path);
    }

    return split;
}

/**
 * The map one process would have written (tests/Ci/TestImpactMapBuilder.php), from the maps of processes that
 * each ran a part of the tests. A map that does not fit the others throws: an incomplete one makes pull
 * requests skip tests they need.
 *
 * @param {Object[]} maps
 * @returns {Object}
 */
export function mergeMaps(maps) {
    const [first] = maps;
    for (const map of maps) {
        const unknown = Object.keys(map).filter(key => !['version', 'commit', 'generatedAt', 'testClasses', 'files', 'views'].includes(key));
        if (unknown.length > 0) {
            throw new Error(`The maps have a part this script does not merge: ${unknown.join(', ')}`);
        }
        if (map.version !== first.version || map.commit !== first.commit || ('views' in map) !== ('views' in first)) {
            throw new Error('The maps are not of the same version and commit');
        }
        if (map.testClasses.length === 0) {
            throw new Error('A map holds no test at all');
        }
    }

    const testClasses = [...new Set(maps.flatMap(map => map.testClasses))].sort();
    const indexOf = new Map(testClasses.map((testClass, index) => [testClass, index]));
    const union = perMap => [...new Set(perMap.flatMap((tests, position) => tests.map(test => indexOf.get(maps[position].testClasses[test]))))]
        .sort((a, b) => a - b);
    const keysOf = part => [...new Set(maps.flatMap(map => Object.keys(map[part])))].sort();

    const files = {};
    for (const file of keysOf('files')) {
        const entries = maps.map(map => map.files[file]);
        const [entry] = entries;
        const shape = candidate => JSON.stringify([candidate?.blob, candidate?.functions.map(([start, end]) => [start, end])]);
        if (entries.some(candidate => shape(candidate) !== shape(entry))) {
            throw new Error(`The maps disagree on ${file}`);
        }

        files[file] = {
            blob: entry.blob,
            tests: union(entries.map(candidate => candidate.tests)),
            functions: entry.functions.map(([start, end], index) => [start, end, union(entries.map(candidate => candidate.functions[index][2]))]),
        };
    }

    return {
        version: first.version,
        commit: first.commit,
        generatedAt: maps.map(map => map.generatedAt).sort()[0],
        testClasses,
        files,
        ...('views' in first ? {views: Object.fromEntries(keysOf('views').map(view => [view, union(maps.map(map => map.views[view] ?? []))]))} : {}),
    };
}

/**
 * Statements any of the Clover reports has executed, out of all of them.
 *
 * @param {string[]} reports
 * @returns {{covered: number, total: number}}
 */
export function lineCoverage(reports) {
    const executed = new Map();
    for (const report of reports) {
        let file = '';
        for (const [, name, line, count] of report.matchAll(/<file name="([^"]+)"|<line num="(\d+)" type="stmt" count="(\d+)"/g)) {
            if (name !== undefined) {
                file = name;
                continue;
            }
            const statement = `${file}:${line}`;
            executed.set(statement, executed.get(statement) === true || Number(count) > 0);
        }
    }

    return {covered: [...executed.values()].filter(Boolean).length, total: executed.size};
}

function main() {
    const rootDir = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..', '..');
    const [command, ...rest] = process.argv.slice(2);
    const options = {};
    for (let i = 0; i < rest.length; i += 2) {
        options[rest[i].replace(/^--/, '')] = rest[i + 1];
    }
    const shards = Number(options.shards);
    const inRoot = file => path.join(rootDir, file);

    if (command === 'split') {
        const testFiles = fs.readdirSync(inRoot('tests'), {recursive: true})
            .filter(file => TEST_FILE_PATTERN.test(file))
            .map(file => ({path: `tests/${file}`, content: fs.readFileSync(inRoot(`tests/${file}`), 'utf8')}));
        const config = fs.readFileSync(inRoot(options.config), 'utf8');
        for (const [name, files] of Object.entries(splitTests(testFiles, shards))) {
            fs.writeFileSync(inRoot(`phpunit.shard-${name}.xml`), selectedPhpunitConfig(config, files));
            process.stdout.write(`shard ${name}: ${files.length} test files\n`);
        }

        return;
    }
    if (command !== 'merge') {
        throw new Error(`Unknown command ${command}`);
    }

    const map = mergeMaps(shardNames(shards).map(name => JSON.parse(fs.readFileSync(inRoot(`test-impact-map-${name}.json`), 'utf8'))));
    fs.writeFileSync(inRoot(options.map), JSON.stringify(map, null, 4));

    const {covered, total} = lineCoverage(shardNames(shards).map(name => fs.readFileSync(inRoot(`coverage-${name}.xml`), 'utf8')));
    fs.appendFileSync(options.summary, `Line coverage: ${(100 * covered / total).toFixed(2)}% (${covered}/${total})\n\n`);
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    main();
}
