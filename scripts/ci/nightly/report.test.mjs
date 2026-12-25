// @vitest-environment node
import fs from 'node:fs';
import path from 'node:path';
import {describe, expect, it, vi} from 'vitest';
import {ALREADY_FAILING, CULPRIT, NOT_ALONE, UNRESOLVED} from './bisect.mjs';
import {createGithub} from './github.mjs';
import {ISSUE_MARKER, ISSUE_TITLE, planBisection, readState} from './issue.mjs';
import {FAILED, PASSED} from './junit.mjs';
import {plan, report} from './report.mjs';

const REPOSITORY_URL = 'https://github.com/RaiderIO/keystone.guru';
const FOO = 'Tests\\Unit\\FooTest::foo_givenBar_returnsBaz';
const BAR = 'Tests\\Feature\\BarTest::bar';
const sha = character => character.repeat(40);
const GREEN = {id: 100, sha: sha('0'), createdAt: '2026-12-23T03:10:00Z', url: `${REPOSITORY_URL}/actions/runs/100`};
const RED = {id: 200, sha: sha('b'), createdAt: '2026-12-24T03:10:00Z', url: `${REPOSITORY_URL}/actions/runs/200`};
const NEXT = {id: 300, sha: sha('b'), createdAt: '2026-12-25T03:10:00Z', url: `${REPOSITORY_URL}/actions/runs/300`};

/**
 * GitHub as the scripts see it, keeping the issues that are written so a next night can read them.
 */
function fakeGithub({runs = [GREEN, RED, NEXT], results = {}, verdicts = {}, prResults = {}, green = GREEN} = {}) {
    const issues = [];
    const comments = [];

    return {
        issues,
        comments,
        run: id => runs.find(run => run.id === id),
        lastGreenRun: () => green,
        newerNightlyRunExists: vi.fn(() => false),
        failedStep: () => 'Run PHPUnit with coverage',
        commitsBetween: () => ({base: GREEN.sha, commits: [sha('a'), sha('b')], total: 2}),
        commit: commitSha => ({sha: commitSha, pr: {a: 11, b: 12}[commitSha[0]], headSha: `head-${commitSha[0]}`}),
        pullRequestResults: headSha => {
            if (prResults[headSha] instanceof Error) {
                throw prResults[headSha];
            }

            return prResults[headSha] ?? null;
        },
        // A night without results left none, or an empty file.
        nightlyResults: id => ({outcomes: results[id] ?? new Map(), complete: results[id] !== undefined}),
        nightlyVerdicts: id => verdicts[id] ?? null,
        reportIssues: marker => [...issues].reverse().filter(issue => issue.body.includes(marker)),
        createIssue: vi.fn(issue => {
            issues.push({number: 7000 + issues.length, state: 'open', ...issue});

            return issues.at(-1).number;
        }),
        updateIssue: vi.fn((number, changes) => Object.assign(issues.find(issue => issue.number === number), changes)),
        comment: vi.fn((number, body) => comments.push({number, body})),
    };
}

const night = (github, runId, conclusion, options = {}) => report({
    github, runId, conclusion, dryRun: false, isNightlyOnly: () => false, repositoryUrl: REPOSITORY_URL, ...options,
});
const failed = (...tests) => new Map(tests.map(test => [test, FAILED]));
const rowOf = (body, text) => body.split('\n').find(line => line.startsWith('|') && line.includes(text));

describe('report', () => {
    it('opens one issue that names the culprit and its selection miss', () => {
        const github = fakeGithub({
            results: {200: new Map([[FOO, FAILED], [BAR, PASSED]])},
            verdicts: {200: {[FOO]: {kind: CULPRIT, sha: sha('a')}}},
            prResults: {'head-a': new Map([[BAR, PASSED]]), 'head-b': new Map([[FOO, PASSED]])},
        });

        const {action} = night(github, 200, 'failure');

        expect(action).toBe('create');
        expect(github.issues).toHaveLength(1);
        const {title, body} = github.issues[0];
        expect(title).toBe(ISSUE_TITLE);
        expect(rowOf(body, FOO)).toBe(`| 1 | \`${FOO}\` | #11 in [aaaaaaaaaa](${REPOSITORY_URL}/commit/${sha('a')}) | not selected: a selection miss |`);
        expect(rowOf(body, '`#11`')).toContain('| - | - | 1 |');
        expect(rowOf(body, '`#12`')).toContain('| 1 | - | - |');
        expect(body).toContain('Selection misses in 2026-12: 1 ');
        expect(body).not.toContain(BAR);
    });

    it('updates that issue on the next red night, keeps the culprit and comments only on a change', () => {
        const github = fakeGithub({
            results: {200: failed(FOO), 300: failed(FOO)},
            verdicts: {200: {[FOO]: {kind: CULPRIT, sha: sha('a')}}},
            prResults: {'head-a': new Map()},
        });

        night(github, 200, 'failure');
        const second = night(github, 300, 'failure');

        expect(second.action).toBe('update');
        expect(github.issues).toHaveLength(1);
        expect(github.issues[0].body).toContain('red since 2026-12-24 (2 night(s))');
        expect(rowOf(github.issues[0].body, FOO)).toContain('#11 in ');
        expect(github.issues[0].body).toContain('Selection misses in 2026-12: 1 ');
        expect(github.comments).toEqual([]);
    });

    it('comments which tests started and stopped failing', () => {
        const github = fakeGithub({results: {200: failed(FOO), 300: failed(BAR)}});

        night(github, 200, 'failure');
        night(github, 300, 'failure');

        expect(github.comments).toEqual([{
            number: 7000,
            body: `Failing since last night:\n\n- \`${BAR}\`\n\nNo longer failing:\n\n- \`${FOO}\``,
        }]);
    });

    it('counts a night once when its run is started again', () => {
        const github = fakeGithub({results: {200: failed(FOO)}});

        night(github, 200, 'failure');
        night(github, 200, 'failure');

        expect(readState(github.issues[0].body).nights).toEqual([{date: '2026-12-24', runId: 200}]);
    });

    it('closes the issue on a green night, and a later red night opens a new one', () => {
        const github = fakeGithub({results: {200: failed(FOO), 300: new Map([[FOO, PASSED]]), 400: failed(FOO)}, runs: [GREEN, RED, NEXT, {...NEXT, id: 400}]});

        night(github, 200, 'failure');
        const green = night(github, 300, 'success');
        github.lastGreenRun = () => NEXT;
        const red = night(github, 400, 'failure');

        expect(green.action).toBe('close');
        expect(github.issues[0].state).toBe('closed');
        expect(github.comments[0].body).toContain('Green again');
        expect(red.action).toBe('create');
        expect(github.issues).toHaveLength(2);
    });

    it('reopens an issue somebody closed while the run stayed red', () => {
        const github = fakeGithub({results: {200: failed(FOO), 300: failed(FOO)}});

        night(github, 200, 'failure');
        github.issues[0].state = 'closed';
        const {action} = night(github, 300, 'failure');

        expect(action).toBe('reopen');
        expect(github.issues).toHaveLength(1);
        expect(github.issues[0].state).toBe('open');
    });

    it('writes nothing on a green night without an open issue', () => {
        const github = fakeGithub({results: {200: new Map([[FOO, PASSED]])}});

        const {action, summary} = night(github, 200, 'success');

        expect(action).toBe('none');
        expect(summary).toContain('The nightly run is green');
        expect(github.updateIssue).not.toHaveBeenCalled();
        expect(github.comment).not.toHaveBeenCalled();
    });

    it('reports a run without test results and leaves the known failures of the night before alone', () => {
        const github = fakeGithub({results: {200: failed(FOO)}, verdicts: {200: {[FOO]: {kind: CULPRIT, sha: sha('a')}}}});

        night(github, 200, 'failure');
        night(github, 300, 'cancelled');

        const {body} = github.issues[0];
        expect(body).toContain('No complete test results: the job ended as "cancelled" in the step "Run PHPUnit with coverage"');
        expect(rowOf(body, FOO)).toContain('no result tonight');
        expect(rowOf(body, FOO)).toContain('#11 in ');
        expect(readState(github.issues[0].body)).toMatchObject({failing: [FOO], verdicts: {[FOO]: {kind: CULPRIT}}});
        expect(github.comments).toEqual([]);
    });

    it('closes nothing when a green night left no complete results', () => {
        const github = fakeGithub({results: {200: failed(FOO)}});

        night(github, 200, 'failure');

        expect(() => night(github, 300, 'success')).toThrow('without complete test results');
        expect(github.issues[0].state).toBe('open');
        expect(github.comments).toEqual([]);
    });

    it('says why nobody is named', () => {
        const tests = ['A', 'B', 'C', 'D'].map(name => `Tests\\Unit\\${name}Test::x`);
        const github = fakeGithub({
            results: {200: failed(...tests)},
            verdicts: {
                200: {
                    [tests[0]]: {kind: NOT_ALONE},
                    [tests[1]]: {kind: ALREADY_FAILING},
                    [tests[2]]: {kind: UNRESOLVED, from: sha('0'), to: sha('b')},
                },
            },
        });

        const {body} = night(github, 200, 'failure');

        expect(rowOf(body, 'ATest')).toContain('it passes when run on its own');
        expect(rowOf(body, 'BTest')).toContain('it also fails on the last green commit');
        expect(rowOf(body, 'CTest')).toContain('not narrowed down further than after [0000000000]');
        expect(rowOf(body, 'DTest')).toContain('not bisected: over the number of tests');
    });

    it('says the bisection did not finish when it left no verdicts', () => {
        const github = fakeGithub({results: {200: failed(FOO)}});

        expect(rowOf(night(github, 200, 'failure').body, FOO)).toContain('not bisected: the bisection did not finish');
    });

    it('does not call a test of the Nightly group a selection miss', () => {
        const github = fakeGithub({
            results: {200: failed(FOO)},
            verdicts: {200: {[FOO]: {kind: CULPRIT, sha: sha('a')}}},
            prResults: {'head-a': new Map()},
        });

        const {body} = night(github, 200, 'failure', {isNightlyOnly: () => true});

        expect(rowOf(body, FOO)).toContain('never runs there');
        expect(body).toContain('Selection misses in 2026-12: 0 ');
    });

    it('still writes the issue when a pull request\'s results cannot be read', () => {
        vi.spyOn(process.stderr, 'write').mockReturnValue(true);
        const github = fakeGithub({results: {200: failed(FOO)}, prResults: {'head-a': new Error('HTTP 502')}});

        const {body} = night(github, 200, 'failure');

        expect(github.issues).toHaveLength(1);
        expect(rowOf(body, '`#11`')).toContain('unknown');
    });

    it.each(['createIssue', 'nightlyResults', 'lastGreenRun', 'reportIssues'])('fails when %s fails', method => {
        const github = fakeGithub({results: {200: failed(FOO)}});
        github[method] = () => {
            throw new Error(`${method} broke`);
        };

        expect(() => night(github, 200, 'failure')).toThrow(`${method} broke`);
    });

    it('reads but writes nothing in a dry run', () => {
        const github = fakeGithub({results: {200: failed(FOO)}});

        const {action, body} = night(github, 200, 'failure', {dryRun: true});

        expect(action).toBe('create');
        expect(body).toContain(FOO);
        expect(github.issues).toEqual([]);
    });

    it('leaves the issue to a newer nightly run', () => {
        const github = fakeGithub({results: {200: failed(FOO)}});
        github.newerNightlyRunExists.mockReturnValue(true);

        expect(night(github, 200, 'failure').action).toBe('none');
        expect(github.issues).toEqual([]);
    });

    it('stays under GitHub\'s body limit with hundreds of failures and commits', () => {
        const tests = Array.from({length: 400}, (_, index) => `Tests\\Feature\\App\\Service\\Some\\Deep\\Name${index}Test::${'x'.repeat(120)}`);
        const github = fakeGithub({results: {200: failed(...tests)}});
        github.commitsBetween = () => ({
            base: GREEN.sha, commits: Array.from({length: 300}, (_, index) => String(index).padStart(40, 'c')), total: 300,
        });

        expect(night(github, 200, 'failure').body.length).toBeLessThan(65_536);
    });
});

describe('plan', () => {
    it('hands the bisection the green commit and the ones after it, and skips a test an earlier night settled', () => {
        const github = fakeGithub({
            results: {200: failed(FOO), 300: failed(FOO, BAR)},
            verdicts: {200: {[FOO]: {kind: CULPRIT, sha: sha('a')}}},
        });

        expect(plan({github, runId: 200})).toMatchObject({commits: [sha('0'), sha('a'), sha('b')], tests: [FOO]});
        night(github, 200, 'failure');
        expect(plan({github, runId: 300}).tests).toEqual([BAR]);
    });
});

describe('planBisection', () => {
    const commits = count => ({commits: Array.from({length: count}, (_, index) => `c${index}`), total: count, verdicts: {}});

    it('takes five tests, from different classes first', () => {
        const failing = ['ATest::1', 'ATest::2', 'ATest::3', 'ATest::4', 'ATest::5', 'BTest::1', 'CTest::1'];

        expect(planBisection({failing, ...commits(3)}).tests).toEqual(['ATest::1', 'BTest::1', 'CTest::1', 'ATest::2', 'ATest::3']);
    });

    it('takes 63 commits and refuses 64', () => {
        expect(planBisection({failing: [FOO], ...commits(63)}).tests).toEqual([FOO]);
        expect(planBisection({failing: [FOO], ...commits(64)}).tests).toEqual([]);
    });

    it('refuses when nothing landed since the green run', () => {
        expect(planBisection({failing: [FOO], ...commits(0)})).toEqual({tests: [], reason: 'no commit landed since the last green run'});
    });
});

describe('readState', () => {
    it('survives a body without a readable state', () => {
        expect(readState(null).nights).toEqual([]);
        expect(readState(`${ISSUE_MARKER} {broken} -->`).nights).toEqual([]);
    });
});

describe('createGithub', () => {
    const scheduled = (id, conclusion, created) => ({
        id, conclusion, status: 'completed', created_at: created, head_sha: sha('1'), html_url: `${REPOSITORY_URL}/actions/runs/${id}`,
    });
    const respond = (responses, calls = []) => args => {
        calls.push(args);
        const endpoint = args[1].replace('repos/o/r/', '').split('?')[0];
        if (responses[endpoint] === undefined) {
            throw new Error(`unexpected ${endpoint}`);
        }

        return JSON.stringify(responses[endpoint]);
    };

    it('takes a night whose report alone failed as green', () => {
        const github = createGithub('o/r', respond({
            'actions/workflows/php-coverage.yml/runs': {
                workflow_runs: [
                    scheduled(4, 'failure', '2026-12-24T03:00:00Z'),
                    scheduled(3, 'failure', '2026-12-23T03:00:00Z'),
                    scheduled(2, 'failure', '2026-12-22T03:00:00Z'),
                    scheduled(1, 'success', '2026-12-21T03:00:00Z'),
                ],
            },
            'actions/runs/3/jobs': {jobs: [{name: 'php-coverage', conclusion: 'failure'}, {name: 'report', conclusion: 'success'}]},
            'actions/runs/2/jobs': {jobs: [{name: 'php-coverage', conclusion: 'success'}, {name: 'report', conclusion: 'failure'}]},
        }));

        expect(github.lastGreenRun({id: 4, createdAt: '2026-12-24T03:00:00Z'}).id).toBe(2);
    });

    it('reads only issues the workflow token opened', () => {
        const calls = [];
        createGithub('o/r', respond({issues: []}, calls)).reportIssues(ISSUE_MARKER);

        expect(calls[0][1]).toContain('creator=github-actions%5Bbot%5D');
    });

    it('takes a green pull request run without results as one that selected no test', () => {
        const responses = {
            'actions/workflows/php-tests.yml/runs': {workflow_runs: [{id: 9, conclusion: 'success'}]},
            'actions/runs/9/artifacts': {artifacts: []},
        };

        expect(createGithub('o/r', respond(responses)).pullRequestResults('abc')).toEqual(new Map());
        responses['actions/workflows/php-tests.yml/runs'].workflow_runs[0].conclusion = 'failure';
        expect(createGithub('o/r', respond(responses)).pullRequestResults('abc')).toBeNull();
    });

    it.each([
        ['no artifact', [], {}],
        ['an empty log', [{name: 'phpunit-junit'}], {'phpunit-junit.xml': ''}],
        ['a log that stops halfway', [{name: 'phpunit-junit'}], {'phpunit-junit.xml': '<testsuites><testcase name="a" class="B"/>'}],
        ['a log without tests', [{name: 'phpunit-junit'}], {'phpunit-junit.xml': '<testsuites/>'}],
        ['a finished log', [{name: 'phpunit-junit'}], {'phpunit-junit.xml': '<testsuites><testcase name="a" class="B"/></testsuites>'}],
    ])('reads the results of a night with %s', (description, artifacts, files) => {
        const answer = respond({'actions/runs/5/artifacts': {artifacts}});
        const execute = args => {
            if (args[0] === 'api') {
                return answer(args);
            }
            Object.entries(files).forEach(([file, content]) => fs.writeFileSync(path.join(args.at(-1), file), content));

            return '';
        };

        expect(createGithub('o/r', execute).nightlyResults(5).complete).toBe(description === 'a finished log');
    });

    it('does not take an incomplete pull request run as one that selected fewer tests', () => {
        const answer = respond({
            'actions/workflows/php-tests.yml/runs': {workflow_runs: [{id: 9, conclusion: 'failure'}]},
            'actions/runs/9/artifacts': {artifacts: [{name: 'phpunit-junit', expired: false}]},
        });
        const execute = args => args[0] === 'api' ? answer(args) : fs.writeFileSync(path.join(args.at(-1), 'phpunit-junit.xml'), '') ?? '';

        expect(createGithub('o/r', execute).pullRequestResults('abc')).toBeNull();
    });

    it('writes an issue once, whatever happens to the response', () => {
        const execute = vi.fn(() => {
            throw new Error('timeout');
        });

        expect(() => createGithub('o/r', execute).createIssue({title: 'x'})).toThrow('timeout');
        expect(execute).toHaveBeenCalledTimes(1);
    });
});
