// @vitest-environment node
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';
import {
    ABSENT, ALREADY_FAILING, bisect, combineRuns, commitProbe, CULPRIT, filterPattern, NOT_ALONE, UNRESOLVED, UNSTABLE,
} from './bisect.mjs';
import {FAILED, PASSED} from './junit.mjs';

const COMMITS = ['green', ...Array.from({length: 47}, (_, index) => `c${index + 1}`)];
const FOO = 'Tests\\Unit\\FooTest::foo';
const BAR = 'Tests\\Unit\\BarTest::bar';

/**
 * @param {Object<string, (index: number) => string>} outcomes
 */
function run(outcomes, {minutesPerProbe = 0, deadlineMinutes = 12, commits = COMMITS} = {}) {
    let clock = 0;
    const probe = vi.fn((sha, tests) => {
        clock += minutesPerProbe;

        return new Map(tests.map(test => [test, outcomes[test](commits.indexOf(sha))]));
    });
    const verdicts = bisect({commits, tests: Object.keys(outcomes), probe, now: () => clock, deadline: deadlineMinutes});

    return {verdicts, probed: probe.mock.calls.map(([sha]) => sha)};
}

const brokenAt = commit => index => index >= commit ? FAILED : PASSED;

describe('bisect', () => {
    it.each([1, 2, 23, 46, 47])('names commit %i of 47 as the culprit within 8 commits tested', commit => {
        const {verdicts, probed} = run({[FOO]: brokenAt(commit)});

        expect(verdicts).toEqual({[FOO]: {kind: CULPRIT, sha: `c${commit}`}});
        expect(probed.length).toBeLessThanOrEqual(8);
    });

    it('names a culprit per test and tests every commit once', () => {
        const {verdicts, probed} = run({[FOO]: brokenAt(5), [BAR]: brokenAt(40)});

        expect(verdicts).toEqual({[FOO]: {kind: CULPRIT, sha: 'c5'}, [BAR]: {kind: CULPRIT, sha: 'c40'}});
        expect(new Set(probed).size).toBe(probed.length);
    });

    it('names the commit that added the test when it never passed', () => {
        const {verdicts} = run({[FOO]: index => index >= 12 ? FAILED : ABSENT});

        expect(verdicts[FOO]).toEqual({kind: CULPRIT, sha: 'c12'});
    });

    it('tests nothing more once the test passes on its own at the failing commit', () => {
        const {verdicts, probed} = run({[FOO]: () => PASSED});

        expect(verdicts[FOO]).toEqual({kind: NOT_ALONE});
        expect(probed).toEqual(['c47']);
    });

    it('names nobody when the test also fails on the green commit', () => {
        const {verdicts, probed} = run({[FOO]: () => FAILED});

        expect(verdicts[FOO]).toEqual({kind: ALREADY_FAILING});
        expect(probed).toEqual(['c47', 'green']);
    });

    it('names nobody when two runs on one commit disagree', () => {
        const {verdicts} = run({[FOO]: index => index === 23 ? UNSTABLE : brokenAt(30)(index)});

        expect(verdicts[FOO]).toEqual({kind: NOT_ALONE});
    });

    it('stops before a step that would pass the deadline and keeps the range it reached', () => {
        const {verdicts, probed} = run({[FOO]: brokenAt(5)}, {minutesPerProbe: 3, deadlineMinutes: 12});

        expect(probed).toEqual(['c47', 'green', 'c23', 'c11']);
        expect(verdicts[FOO]).toEqual({kind: UNRESOLVED, from: 'green', to: 'c11'});
    });

    it('keeps the range when a commit cannot be tested', () => {
        const stderr = vi.spyOn(process.stderr, 'write').mockReturnValue(true);
        const {verdicts} = run({
            [FOO]: index => {
                if (index === 23) {
                    throw new Error('composer install failed');
                }

                return brokenAt(30)(index);
            },
        });

        expect(verdicts[FOO]).toEqual({kind: UNRESOLVED, from: 'green', to: 'c47'});
        expect(stderr).toHaveBeenCalledWith(expect.stringContaining('c23'));
    });
});

describe('combineRuns', () => {
    it('calls a test unstable when its runs differ', () => {
        const combined = combineRuns([FOO, BAR, 'Gone::test'], [
            new Map([[FOO, PASSED], [BAR, FAILED]]),
            new Map([[FOO, FAILED], [BAR, FAILED]]),
        ]);

        expect(Object.fromEntries(combined)).toEqual({[FOO]: UNSTABLE, [BAR]: FAILED, 'Gone::test': ABSENT});
    });
});

describe('filterPattern', () => {
    // PHP's `{...}su` as a JavaScript expression.
    const matches = (tests, name) => new RegExp(filterPattern(tests).slice(1, -3), 'su').test(name);

    it('matches a test and its data sets, not a test with a longer name', () => {
        expect(matches([FOO, BAR], FOO)).toBe(true);
        expect(matches([FOO, BAR], `${BAR} with data set "a\nb"`)).toBe(true);
        expect(matches([FOO, BAR], `${FOO}Bar`)).toBe(false);
        expect(matches([FOO, BAR], `Other${FOO}`)).toBe(false);
    });
});

describe('commitProbe', () => {
    let rootDir;
    let commands;
    let databaseInputs;
    let junit;
    const execute = (command, args) => {
        if (args[0] === 'ls-tree') {
            return databaseInputs[args[2]];
        }
        commands.push([command, ...args].join(' '));
        if (args.includes('--log-junit')) {
            if (junit !== null) {
                fs.writeFileSync(args[args.indexOf('--log-junit') + 1], junit);
            }
            throw new Error('PHPUnit exited with 1');
        }

        return '';
    };
    const seeds = () => commands.filter(command => command.includes('db:seed --database'));

    beforeEach(() => {
        rootDir = fs.mkdtempSync(path.join(os.tmpdir(), 'probe-'));
        commands = [];
        databaseInputs = {HEAD: 'new schema', old: 'old schema', older: 'old schema'};
        junit = '<testcase name="foo" class="Tests\\Unit\\FooTest"><failure>x</failure></testcase>';
        fs.mkdirSync(path.join(rootDir, 'tests/Unit'), {recursive: true});
        fs.writeFileSync(path.join(rootDir, 'tests/Unit/FooTest.php'), '');
        fs.writeFileSync(path.join(rootDir, '.env.ci.example'), 'A=1');
        fs.writeFileSync(path.join(rootDir, 'phpunit.xml'), '<testsuites></testsuites>');
    });

    afterEach(() => fs.rmSync(rootDir, {recursive: true, force: true}));

    it('reads the outcome of a red run, and calls a test absent when its file is not there', () => {
        const probe = commitProbe(rootDir, rootDir, execute);

        expect(Object.fromEntries(probe('HEAD', [FOO, BAR]))).toEqual({[FOO]: FAILED, [BAR]: ABSENT});
        expect(Object.fromEntries(probe('HEAD', [BAR]))).toEqual({[BAR]: ABSENT});
    });

    it('builds both schemas again only when what they are built from changed', () => {
        const probe = commitProbe(rootDir, rootDir, execute);

        probe('HEAD', [FOO]);
        expect(seeds()).toHaveLength(0);
        probe('old', [FOO]);
        probe('older', [FOO]);

        expect(seeds()).toHaveLength(1);
        const schemas = commands.filter(command => command.includes('DROP DATABASE')).map(command => command.match(/EXISTS `(.*?)`/)[1]);
        expect(schemas).toEqual(['keystone.guru.dev', 'keystone.guru.combatlog']);
        expect(commands.findIndex(command => command.includes('DROP DATABASE')))
            .toBeLessThan(commands.findIndex(command => command.includes('artisan migrate')));
    });

    it('fails when PHPUnit broke down instead of reporting', () => {
        junit = null;

        expect(() => commitProbe(rootDir, rootDir, execute)('HEAD', [FOO])).toThrow('bisect-junit.xml');
    });
});
