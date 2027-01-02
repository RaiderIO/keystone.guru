// @vitest-environment node
import {execFileSync} from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import {describe, expect, it} from 'vitest';
import {lineCoverage, mergeMaps, shardNames, SHARDS, splitTests} from './shards.mjs';

const MAP = {
    version: 2,
    commit: 'abc',
    generatedAt: '2026-12-24T03:41:09+00:00',
    testClasses: ['Tests\\Feature\\ATest', 'Tests\\Feature\\BTest', 'Tests\\Unit\\CTest', 'Tests\\Unit\\DTest'],
    files: {
        'app/Everywhere.php': {blob: '111', tests: [0, 1, 2, 3], functions: [[3, 9, [0, 1, 2, 3]], [11, 20, [1, 3]]]},
        'app/Nowhere.php': {blob: '222', tests: [], functions: [[5, 6, []]]},
        'lang/en_US/js.php': {blob: '333', tests: [2], functions: []},
    },
};

/**
 * The map a process that ran only `testClasses` writes.
 */
function partOf(map, testClasses) {
    const own = tests => tests.map(test => testClasses.indexOf(map.testClasses[test])).filter(index => index !== -1);
    const files = Object.entries(map.files).map(([file, entry]) => [file, {
        blob: entry.blob,
        tests: own(entry.tests),
        functions: entry.functions.map(([start, end, tests]) => [start, end, own(tests)]),
    }]);

    return {
        ...map,
        testClasses,
        files: Object.fromEntries(files),
        ...(map.views === undefined ? {} : {views: Object.fromEntries(Object.entries(map.views).map(([view, tests]) => [view, own(tests)]))}),
    };
}

describe('mergeMaps', () => {
    const [a, b, c, d] = MAP.testClasses;

    it('gives the map of one process back, byte for byte', () => {
        const merged = mergeMaps([partOf(MAP, [b, d]), partOf(MAP, [c]), partOf(MAP, [a])]);

        expect(JSON.stringify(merged)).toBe(JSON.stringify(MAP));
    });

    it('merges the views too', () => {
        const map = {...MAP, views: {'resources/views/a.blade.php': [0, 3], 'resources/views/b.blade.php': [1]}};

        expect(mergeMaps([partOf(map, [a, b]), partOf(map, [c, d])])).toEqual(map);
    });

    it('takes a class that ran in two processes once', () => {
        expect(mergeMaps([partOf(MAP, [a, b, c]), partOf(MAP, [c, d])])).toEqual(MAP);
    });

    it('dates the map by its oldest part', () => {
        const merged = mergeMaps([{...partOf(MAP, [a, b]), generatedAt: '2026-12-24T03:59:00+00:00'}, partOf(MAP, [c, d])]);

        expect(merged.generatedAt).toBe(MAP.generatedAt);
    });

    it.each([
        ['of another commit', map => ({...map, commit: 'def'}), 'version and commit'],
        ['with a changed file', map => ({...map, files: {...map.files, 'app/Nowhere.php': {...map.files['app/Nowhere.php'], blob: '999'}}}), 'app/Nowhere.php'],
        ['without one of the files', map => ({...map, files: {'app/Nowhere.php': map.files['app/Nowhere.php']}}), 'app/Everywhere.php'],
        ['without tests', map => partOf(map, []), 'no test at all'],
        ['with a part nothing here merges', map => ({...map, routes: {}}), 'routes'],
    ])('refuses a map %s', (_, change, message) => {
        expect(() => mergeMaps([partOf(MAP, [a, b]), change(partOf(MAP, [c, d]))])).toThrow(message);
    });
});

describe('splitTests', () => {
    const files = Array.from({length: 11}, (_, index) => ({path: `tests/Unit/T${String(index).padStart(2, '0')}Test.php`, content: ''}));

    it('puts every file in one shard and keeps the shards even', () => {
        const split = splitTests(files, 4);

        expect(Object.values(split).flat().sort()).toEqual(files.map(file => file.path));
        expect(Object.values(split).map(shard => shard.length)).toEqual([3, 3, 3, 2, 0]);
    });

    it('keeps the tests that hold a table lock for the serial shard', () => {
        const split = splitTests([...files, {path: 'tests/Feature/LockTest.php', content: "#[Group('HoldsTableLock')]\nclass"}], 4);

        expect(split.serial).toEqual(['tests/Feature/LockTest.php']);
    });
});

describe('lineCoverage', () => {
    it('counts a statement once, covered when any shard ran it', () => {
        const report = counts => `<file name="/app/A.php"><line num="3" type="method" name="a" count="1"/>
            ${counts.map((count, index) => `<line num="${index + 4}" type="stmt" count="${count}"/>`).join('')}</file>
            <file name="/app/B.php"><line num="4" type="stmt" count="0"/></file>`;

        expect(lineCoverage([report([1, 0, 0]), report([0, 12, 0])])).toEqual({covered: 2, total: 4});
    });
});

describe('php-coverage.yml', () => {
    it('runs as many shards as the report expects', () => {
        const workflow = fs.readFileSync(path.join(import.meta.dirname, '../../../.github/workflows/php-coverage.yml'), 'utf8');
        const counts = [...workflow.matchAll(/--shards (\d+)|run-shards\.sh (\d+)|parallel-schemas: '(\d+)'/g)]
            .map(match => Number(match.slice(1).find(Boolean)));

        expect(counts).toEqual([SHARDS, SHARDS, SHARDS, SHARDS]);
    });

    it('keeps the output of every shard, also of a run that was stopped', () => {
        const workflow = fs.readFileSync(path.join(import.meta.dirname, '../../../.github/workflows/php-coverage.yml'), 'utf8');
        const steps = workflow.split(/^ {6}- name: /m);

        expect(steps.find(step => step.includes('path: phpunit-output-*.txt')) ?? '').toContain('if: always()');
        // Within the job's own limit, which would leave the steps after it five minutes at most.
        expect(steps.find(step => step.includes('run-shards.sh'))).toMatch(/timeout-minutes: 45$/m);
    });
});

describe('run-shards.sh', () => {
    // A `php` that writes what it was started with and fails the shard it is told to.
    const run = failing => {
        const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'shards-'));
        try {
            fs.writeFileSync(path.join(directory, 'php'), `#!/bin/bash
echo "token=[$TEST_TOKEN] map=$TEST_IMPACT_MAP_OUTPUT"
[ "$TEST_IMPACT_MAP_OUTPUT" != "test-impact-map-${failing}.json" ]
`, {mode: 0o755});
            const options = {cwd: directory, encoding: 'utf8', env: {PATH: `${directory}:${process.env.PATH}`}};
            try {
                return {code: 0, output: execFileSync(path.join(import.meta.dirname, 'run-shards.sh'), ['3'], options)};
            } catch (error) {
                return {code: error.status, output: error.stdout};
            }
        } finally {
            fs.rmSync(directory, {recursive: true, force: true});
        }
    };

    it('gives each shard its own token and map, and the serial one no token', () => {
        const {code, output} = run('none');

        expect(code).toBe(0);
        for (const name of shardNames(3)) {
            expect(output).toContain(`token=[${name === 'serial' ? '' : name}] map=test-impact-map-${name}.json`);
        }
    });

    it.each(['1', '3', 'serial'])('exits 1 when shard %s fails, after running the others', name => {
        const {code, output} = run(name);

        expect(code).toBe(1);
        expect(output).toContain(`Failed shards: ${name}`);
        expect(output).toContain('map=test-impact-map-serial.json');
    });
});
