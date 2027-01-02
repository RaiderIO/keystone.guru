// @vitest-environment node
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import {afterEach, beforeEach, describe, expect, it, vi} from 'vitest';
import {
    ABSENT, ADDED, combineRuns, commitProbe, CULPRIT, filterPattern, findCulprits, NOT_ALONE, SAME_COMMIT, UNRESOLVED, UNSTABLE,
} from './culprits.mjs';
import {FAILED, PASSED, SKIPPED} from './junit.mjs';

const COMMITS = ['c0', ...Array.from({length: 12}, (_, index) => `c${index + 1}`)];
const FOO = 'Tests\\Unit\\FooTest::foo';
const BAR = 'Tests\\Unit\\BarTest::bar';

/**
 * @param {Object<string, (index: number, attempt: number) => string>} outcomes
 */
function run(outcomes, {minutesPerProbe = 0, deadlineMinutes = 12, starts = {}, known = {}} = {}) {
    let clock = 0;
    const attempts = {};
    const probe = vi.fn((sha, tests) => {
        clock += minutesPerProbe;
        attempts[sha] = (attempts[sha] ?? 0) + 1;

        return new Map(tests.map(test => [test, outcomes[test](COMMITS.indexOf(sha), attempts[sha])]));
    });
    const verdicts = findCulprits({
        commits: COMMITS,
        starts: Object.fromEntries(Object.keys(outcomes).map(test => [test, starts[test] ?? 0])),
        known, probe, now: () => clock, deadline: deadlineMinutes,
    });

    return {verdicts, probed: probe.mock.calls.map(([sha]) => sha)};
}

const brokenAt = commit => index => index >= commit ? FAILED : PASSED;

describe('findCulprits', () => {
    it.each([1, 2, 7, 12])('names commit %i of 12 as the culprit', commit => {
        expect(run({[FOO]: brokenAt(commit)}).verdicts).toEqual({[FOO]: {kind: CULPRIT, to: `c${commit}`, head: 'c12'}});
    });

    it('names the last break of a test that was broken, fixed and broken again', () => {
        const {verdicts} = run({[FOO]: index => (index >= 3 && index < 7) || index >= 10 ? FAILED : PASSED});

        expect(verdicts[FOO]).toEqual({kind: CULPRIT, to: 'c10', head: 'c12'});
    });

    it('tests no commit before the one the test last passed on', () => {
        const {probed} = run({[FOO]: brokenAt(9)}, {starts: {[FOO]: 8}});

        expect([...new Set(probed)]).toEqual(['c12', 'c8', 'c11', 'c10', 'c9']);
    });

    it('searches tests with their own start and tests a shared commit once for all of them', () => {
        const {verdicts, probed} = run({[FOO]: brokenAt(5), [BAR]: brokenAt(11)}, {starts: {[BAR]: 9}});

        expect(verdicts).toEqual({[FOO]: {kind: CULPRIT, to: 'c5', head: 'c12'}, [BAR]: {kind: CULPRIT, to: 'c11', head: 'c12'}});
        expect(probed.filter(sha => sha === 'c12')).toHaveLength(1);
    });

    it('says so when the failing test was added by the commit', () => {
        const {verdicts} = run({[FOO]: index => index >= 8 ? FAILED : ABSENT});

        expect(verdicts[FOO]).toEqual({kind: ADDED, to: 'c8', head: 'c12'});
    });

    it('tests nothing more once the test passes on its own at the failing commit', () => {
        const {verdicts, probed} = run({[FOO]: () => PASSED});

        expect(verdicts[FOO].kind).toBe(NOT_ALONE);
        expect(probed).toEqual(['c12']);
    });

    it('names nobody when the test also fails on the commit it last passed on', () => {
        const {verdicts, probed} = run({[FOO]: () => FAILED});

        expect(verdicts[FOO].kind).toBe(SAME_COMMIT);
        expect(probed).toEqual(['c12', 'c0']);
    });

    it.each([
        ['when two runs on one commit disagree', index => index === 9 ? UNSTABLE : brokenAt(6)(index), NOT_ALONE],
        ['when the failure does not come back', (index, attempt) => index === 6 && attempt > 1 ? PASSED : brokenAt(6)(index), NOT_ALONE],
        ['when the pass does not come back', (index, attempt) => index === 5 && attempt > 1 ? FAILED : brokenAt(6)(index), NOT_ALONE],
        ['when a commit in between skips the test', index => index === 9 ? SKIPPED : brokenAt(6)(index), UNRESOLVED],
        ['when a commit in between leaves no outcome', index => index === 9 ? undefined : brokenAt(6)(index), UNRESOLVED],
    ])('names nobody %s', (_, outcome, kind) => {
        expect(run({[FOO]: outcome}).verdicts[FOO].kind).toBe(kind);
    });

    it('stops before a step that would pass the deadline and keeps how far it came', () => {
        const {verdicts, probed} = run({[FOO]: brokenAt(5)}, {minutesPerProbe: 3});

        expect(probed).toEqual(['c12', 'c0', 'c11', 'c10']);
        expect(verdicts[FOO]).toEqual({kind: UNRESOLVED, to: 'c10', head: 'c12'});
    });

    it('names nobody when the time is up before the outcome is confirmed', () => {
        const {verdicts, probed} = run({[FOO]: brokenAt(11)}, {minutesPerProbe: 3});

        expect(probed).toEqual(['c12', 'c0', 'c11', 'c10']);
        expect(verdicts[FOO]).toEqual({kind: UNRESOLVED, to: 'c11', head: 'c12'});
    });

    describe('after an earlier night', () => {
        const known = (kind, to, head) => ({known: {[FOO]: {kind, to, head}}});

        it('tests the new commits and goes on where that night stopped', () => {
            const {verdicts, probed} = run({[FOO]: brokenAt(3)}, known(UNRESOLVED, 'c5', 'c10'));

            expect([...new Set(probed)]).toEqual(['c12', 'c0', 'c11', 'c10', 'c4', 'c3', 'c2']);
            expect(verdicts[FOO]).toEqual({kind: CULPRIT, to: 'c3', head: 'c12'});
        });

        it('goes on where that night stopped when no commit landed since', () => {
            const {verdicts, probed} = run({[FOO]: brokenAt(3)}, known(UNRESOLVED, 'c5', 'c12'));

            expect([...new Set(probed)]).toEqual(['c12', 'c0', 'c4', 'c3', 'c2']);
            expect(verdicts[FOO].to).toBe('c3');
        });

        it.each([CULPRIT, ADDED])('keeps its %s once every new commit fails too', kind => {
            const {verdicts, probed} = run({[FOO]: brokenAt(3)}, known(kind, 'c3', 'c10'));

            expect(probed).toEqual(['c12', 'c0', 'c11', 'c10']);
            expect(verdicts[FOO]).toEqual({kind, to: 'c3', head: 'c12'});
        });

        it('names the new break instead of its culprit when a new commit passes', () => {
            const {verdicts} = run({[FOO]: index => (index >= 3 && index < 11) || index === 12 ? FAILED : PASSED}, known(CULPRIT, 'c3', 'c10'));

            expect(verdicts[FOO]).toEqual({kind: CULPRIT, to: 'c12', head: 'c12'});
        });
    });

    it('stops at a commit that cannot be tested', () => {
        const stderr = vi.spyOn(process.stderr, 'write').mockReturnValue(true);
        const {verdicts} = run({
            [FOO]: index => {
                if (index === 9) {
                    throw new Error('composer install failed');
                }

                return brokenAt(3)(index);
            },
        });

        expect(verdicts[FOO]).toEqual({kind: UNRESOLVED, to: 'c10', head: 'c12'});
        expect(stderr).toHaveBeenCalledWith(expect.stringContaining('c9'));
    });
});

describe('combineRuns', () => {
    it('calls a test unstable when its runs differ', () => {
        const combined = combineRuns([FOO, BAR, 'Gone::test'], [
            new Map([[FOO, PASSED], [BAR, FAILED]]),
            new Map([[FOO, FAILED], [BAR, FAILED]]),
        ]);

        expect(Object.fromEntries(combined)).toEqual({[FOO]: UNSTABLE, [BAR]: FAILED, 'Gone::test': 'unknown'});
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
        junit = '<testsuites><testcase name="foo" class="Tests\\Unit\\FooTest"><failure>x</failure></testcase></testsuites>';
        fs.mkdirSync(path.join(rootDir, 'tests/Unit'), {recursive: true});
        fs.writeFileSync(path.join(rootDir, 'tests/Unit/FooTest.php'), 'public function foo(): void');
        fs.writeFileSync(path.join(rootDir, '.env.ci.example'), 'A=1');
        fs.writeFileSync(path.join(rootDir, 'phpunit.xml'), '<testsuites></testsuites>');
    });

    afterEach(() => fs.rmSync(rootDir, {recursive: true, force: true}));

    it('reads the outcome of a red run, and calls a test absent when its file is not there', () => {
        const probe = commitProbe(rootDir, rootDir, [FOO, BAR], execute);

        expect(Object.fromEntries(probe('HEAD', [FOO, BAR]))).toEqual({[FOO]: FAILED, [BAR]: ABSENT});
        expect(Object.fromEntries(probe('HEAD', [BAR]))).toEqual({[BAR]: ABSENT});
    });

    it('builds both schemas again only when what they are built from changed', () => {
        const probe = commitProbe(rootDir, rootDir, [FOO, BAR], execute);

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

    it.each([['no log', null], ['an empty log', ''], ['half a log', '<testsuites><testcase name="foo"']])('fails when PHPUnit left %s', (_, log) => {
        junit = log;

        expect(() => commitProbe(rootDir, rootDir, [FOO, BAR], execute)('HEAD', [FOO])).toThrow('PHPUnit did not finish');
    });

    it('calls a test absent only when its code is, not when its class never got to run it', () => {
        junit = '<testsuites/>';
        const file = path.join(rootDir, 'tests/Unit/FooTest.php');
        const probe = commitProbe(rootDir, rootDir, [FOO], execute);

        expect(probe('HEAD', [FOO]).get(FOO)).toBe('unknown');
        fs.writeFileSync(file, 'public function fooBar(): void');
        expect(probe('HEAD', [FOO]).get(FOO)).toBe(ABSENT);
        // Inherited: the file of the class never held it.
        expect(commitProbe(rootDir, rootDir, [FOO], execute)('HEAD', [FOO]).get(FOO)).toBe('unknown');
    });
});
