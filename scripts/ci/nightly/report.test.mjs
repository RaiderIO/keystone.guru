// @vitest-environment node
import fs from 'node:fs';
import path from 'node:path';
import {describe, expect, it, vi} from 'vitest';
import {ADDED, CULPRIT, NOT_ALONE, SAME_COMMIT, UNRESOLVED} from './culprits.mjs';
import {createGithub} from './github.mjs';
import {ISSUE_MARKER, ISSUE_TITLE, planSearch, readState, readVerdicts} from './issue.mjs';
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
        nightsBetween: (from, to) => runs.filter(run => from.id < run.id && run.id < to.id).reverse(),
        newerNightlyRunExists: vi.fn(() => false),
        failedStep: () => 'Run PHPUnit with coverage',
        commitsBetween: () => ({base: GREEN.sha, commits: [sha('a'), sha('b')], total: 2}),
        commit: commitSha => ({sha: commitSha, pr: {a: 11, b: 12}[commitSha[0]], headSha: `head-${commitSha[0]}`}),
        pullRequestRun: headSha => {
            if (prResults[headSha] instanceof Error) {
                throw prResults[headSha];
            }

            return prResults[headSha] === undefined ? null : {id: headSha, outcomes: prResults[headSha]};
        },
        selectionOf: () => ({mode: 'selected', parents: ['head', 'base']}),
        sourceAt: () => 'function foo_givenBar_returnsBaz() function bar()',
        // A night without results left none, or an empty file.
        nightlyResults: id => ({outcomes: results[id] ?? new Map(), complete: results[id] !== undefined, missingShards: []}),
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
            verdicts: {200: {[FOO]: {kind: CULPRIT, to: sha('a'), head: sha('b')}}},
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
            verdicts: {200: {[FOO]: {kind: CULPRIT, to: sha('a'), head: sha('b')}}},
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
        const github = fakeGithub({results: {200: failed(FOO)}, verdicts: {200: {[FOO]: {kind: CULPRIT, to: sha('a'), head: sha('b')}}}});

        night(github, 200, 'failure');
        night(github, 300, 'cancelled');

        const {body} = github.issues[0];
        expect(body).toContain('No complete test results: the job ended as "cancelled" in the step "Run PHPUnit with coverage"');
        expect(rowOf(body, FOO)).toContain('no result tonight');
        expect(rowOf(body, FOO)).toContain('#11 in ');
        expect(readState(github.issues[0].body)).toMatchObject({failing: [FOO], verdicts: {[FOO]: {kind: CULPRIT}}});
        expect(github.comments).toEqual([]);
    });

    it('names the shard that left no results and keeps what it failed the night before', () => {
        const github = fakeGithub({results: {200: failed(FOO), 300: failed(BAR)}});
        const results = github.nightlyResults;
        github.nightlyResults = id => ({...results(id), ...(id === 300 ? {complete: false, missingShards: ['3']} : {})});

        night(github, 200, 'failure');
        const {body} = night(github, 300, 'failure');

        expect(body).toContain('Shard 3 left no results, so that part of the suite is missing here: the job ended as "failure"');
        expect(body).not.toContain('No complete test results');
        expect(rowOf(body, FOO)).toContain('(no result tonight)');
        expect(rowOf(body, BAR)).not.toContain('(no result tonight)');
    });

    it('closes nothing when a green night left no complete results', () => {
        const github = fakeGithub({results: {200: failed(FOO)}});

        night(github, 200, 'failure');

        expect(() => night(github, 300, 'success')).toThrow('without complete test results');
        expect(github.issues[0].state).toBe('open');
        expect(github.comments).toEqual([]);
    });

    it('says why nobody is named', () => {
        const tests = ['A', 'B', 'C', 'D', 'E', 'F'].map(name => `Tests\\Unit\\${name}Test::x`);
        const github = fakeGithub({
            results: {200: failed(...tests)},
            verdicts: {
                200: {
                    [tests[0]]: {kind: NOT_ALONE, to: sha('b'), head: sha('b')},
                    [tests[1]]: {kind: SAME_COMMIT, to: sha('b'), head: sha('b')},
                    [tests[2]]: {kind: UNRESOLVED, to: sha('b'), head: sha('b')},
                },
            },
        });

        const {body} = night(github, 200, 'failure');

        expect(rowOf(body, 'ATest')).toContain('it passes when run on its own');
        expect(rowOf(body, 'BTest')).toContain('it both passed and failed on one commit');
        expect(rowOf(body, 'CTest')).toContain('not narrowed down further than after [0000000000]');
        expect(rowOf(body, 'DTest')).toContain('not searched: the search did not finish');
        expect(rowOf(body, 'FTest')).toContain('not searched: over the number of tests');
    });

    it('says the search did not finish when it left no verdicts', () => {
        const github = fakeGithub({results: {200: failed(FOO)}});

        expect(rowOf(night(github, 200, 'failure').body, FOO)).toContain('not searched: the search did not finish');
    });

    it('does not call a test of the Nightly group a selection miss', () => {
        const github = fakeGithub({
            results: {200: failed(FOO)},
            verdicts: {200: {[FOO]: {kind: CULPRIT, to: sha('a'), head: sha('b')}}},
            prResults: {'head-a': new Map()},
        });

        const {body} = night(github, 200, 'failure', {isNightlyOnly: () => true});

        expect(rowOf(body, FOO)).toContain('never runs there');
        expect(body).toContain('Selection misses in 2026-12: 0 ');
    });

    it.each([
        ['ran the whole suite', {selectionOf: () => ({mode: 'full', parents: ['head', 'base']})}, 'ran the whole suite'],
        ['did not have the test yet', {sourceAt: ref => ref === sha('b') ? 'function foo_givenBar_returnsBaz()' : null}, 'did not exist there yet'],
        ['left no readable log', {selectionOf: () => null}, 'unknown'],
    ])('counts no selection miss when the pull request\'s run %s', (_, changes, text) => {
        const github = fakeGithub({
            results: {200: failed(FOO)},
            verdicts: {200: {[FOO]: {kind: CULPRIT, to: sha('a'), head: sha('b')}}},
            prResults: {'head-a': new Map()},
        });

        const {body} = night(Object.assign(github, changes), 200, 'failure');

        expect(rowOf(body, FOO)).toContain(text);
        expect(body).toContain('Selection misses in 2026-12: 0 ');
    });

    it('keeps the outcomes of a pull request whose log cannot be read', () => {
        vi.spyOn(process.stderr, 'write').mockReturnValue(true);
        const github = fakeGithub({results: {200: failed(FOO, BAR)}, prResults: {'head-a': new Map([[BAR, PASSED]])}});
        github.selectionOf = () => {
            throw new Error('HTTP 410');
        };

        expect(rowOf(night(github, 200, 'failure').body, '`#11`')).toContain('| 1 | - | unknown: 2 |');
    });

    it('stops looking at pull requests after five minutes and still writes the issue', () => {
        const github = fakeGithub({results: {200: failed(FOO)}, prResults: {'head-a': failed(FOO), 'head-b': failed(FOO)}});
        const times = [0, 299_000, 301_000];

        const {body} = night(github, 200, 'failure', {now: () => times.shift()});

        expect(rowOf(body, '`#12`')).toContain('| - | 1 | - |');
        expect(rowOf(body, '`#11`')).toContain('| unknown |');
        expect(github.issues).toHaveLength(1);
    });

    it('lists a named test first, however many others fail', () => {
        const others = Array.from({length: 40}, (_, index) => `Tests\\Feature\\A${index}Test::x`);
        const github = fakeGithub({
            results: {200: failed(FOO, ...others)}, verdicts: {200: {[FOO]: {kind: CULPRIT, to: sha('a'), head: sha('b')}}},
        });

        expect(night(github, 200, 'failure').body).toContain(`| 1 | \`${FOO}\` |`);
    });

    it('takes a selection miss back when its pull request is no longer named', () => {
        const github = fakeGithub({
            results: {200: failed(FOO), 300: failed(FOO)},
            verdicts: {200: {[FOO]: {kind: CULPRIT, to: sha('a'), head: sha('b')}}, 300: {[FOO]: {kind: NOT_ALONE, to: sha('b'), head: sha('b')}}},
            prResults: {'head-a': new Map()},
        });

        expect(night(github, 200, 'failure').body).toContain('Selection misses in 2026-12: 1 ');
        expect(night(github, 300, 'failure').body).toContain('Selection misses in 2026-12: 0 ');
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

describe('a test that stays red over several nights', () => {
    const night_ = (id, character, day) => ({id, sha: sha(character), createdAt: `2026-12-${day}T03:10:00Z`, url: `${REPOSITORY_URL}/actions/runs/${id}`});
    // The history the search has to get right: broken by 3, fixed by 7, broken again by a.
    const NIGHTS = [GREEN, night_(200, '5', 24), night_(300, '8', 25), night_(400, 'c', 26), night_(500, 'd', 27)];
    const COMMITS = [...'123456789abcd'].map(sha);
    const setUp = results => {
        const github = fakeGithub({runs: NIGHTS, results});
        github.commitsBetween = (base, head) => {
            const commits = COMMITS.slice(0, COMMITS.indexOf(head) + 1);

            return {base: GREEN.sha, commits, total: commits.length};
        };
        github.commit = commitSha => ({sha: commitSha, pr: 100 + COMMITS.indexOf(commitSha) + 1, headSha: null});

        return github;
    };

    it('is searched from the last night it passed on, while others stayed red', () => {
        const github = setUp({200: failed(FOO, BAR), 300: new Map([[FOO, PASSED], [BAR, FAILED]]), 400: failed(FOO, BAR)});

        const {commits, starts} = plan({github, runId: 400});

        expect(commits[starts[FOO]]).toBe(sha('8'));
        expect(commits[starts[BAR]]).toBe(GREEN.sha);
    });

    it('does not take a night without a result for the test as one it passed on', () => {
        const github = setUp({200: failed(FOO), 300: failed(BAR), 400: failed(FOO)});

        expect(plan({github, runId: 400}).starts[FOO]).toBe(0);
    });

    it.each([CULPRIT, ADDED, UNRESOLVED, NOT_ALONE])('loses an earlier %s verdict once it passed on a night after it', kind => {
        const github = setUp({200: failed(FOO, BAR), 300: new Map([[FOO, PASSED], [BAR, FAILED]]), 400: failed(FOO, BAR)});
        const verdict = {kind, to: sha('3'), head: sha('5')};
        github.nightlyVerdicts = id => id === 200 ? {[FOO]: verdict, [BAR]: verdict} : null;

        night(github, 200, 'failure');
        // The night of 25 December was not reported, so the issue still holds what 24 December found.
        const {body} = night(github, 400, 'failure');

        expect(readState(body).verdicts[FOO]).toBeUndefined();
        expect(rowOf(body, FOO)).toContain('not searched');
        expect(readState(body).verdicts[BAR]?.to).toBe(kind === NOT_ALONE ? undefined : sha('3'));
    });

    it('is searched again on a new commit, and until then its culprit is dated', () => {
        const github = setUp({200: failed(FOO), 300: failed(FOO)});
        github.nightlyVerdicts = id => id === 200 ? {[FOO]: {kind: CULPRIT, to: sha('3'), head: sha('5')}} : null;

        expect(rowOf(night(github, 200, 'failure').body, FOO)).not.toContain('as of');
        expect(Object.keys(plan({github, runId: 300}).starts)).toEqual([FOO]);
        expect(rowOf(night(github, 300, 'failure').body, FOO)).toContain('#103 in ');
        expect(rowOf(github.issues[0].body, FOO)).toContain(`as of [5555555555](${REPOSITORY_URL}/commit/${sha('5')}); the commits after that are not searched`);
    });

    it('hands the search what earlier nights found', () => {
        const github = setUp({200: failed(FOO, BAR), 300: failed(FOO, BAR)});
        const found = {kind: UNRESOLVED, to: sha('3'), head: sha('5')};
        github.nightlyVerdicts = id => id === 200 ? {[FOO]: found, [BAR]: {kind: NOT_ALONE, to: sha('5'), head: sha('5')}} : null;

        night(github, 200, 'failure');

        expect(plan({github, runId: 300})).toMatchObject({starts: {[FOO]: 0, [BAR]: 0}});
        expect(plan({github, runId: 300}).known).toEqual({[FOO]: found});
    });

    it.each([
        ['a wider range', {kind: UNRESOLVED, to: sha('7'), head: sha('8')}, '3'],
        ['a narrower range', {kind: UNRESOLVED, to: sha('2'), head: sha('8')}, '2'],
        ['a verdict', {kind: NOT_ALONE, to: sha('8'), head: sha('8')}, '8'],
    ])('keeps the narrowest range when the next night finds %s', (_, second, expected) => {
        const github = setUp({200: failed(FOO), 300: failed(FOO)});
        github.nightlyVerdicts = id => ({[FOO]: id === 200 ? {kind: UNRESOLVED, to: sha('3'), head: sha('5')} : second});

        night(github, 200, 'failure');

        expect(readState(night(github, 300, 'failure').body).verdicts[FOO].to).toBe(sha(expected));
    });

    it('is not searched when it passed the night before on the same commit', () => {
        const same = [GREEN, night_(200, '5', 24), night_(300, '5', 25)];
        const github = setUp({200: new Map([[FOO, PASSED], [BAR, FAILED]]), 300: failed(FOO)});
        github.run = id => same.find(run => run.id === id);
        github.nightsBetween = () => [same[1]];

        expect(plan({github, runId: 300}).starts).toEqual({});
        expect(rowOf(night(github, 300, 'failure').body, FOO)).toContain('it both passed and failed on one commit');
    });

    it('is searched further back when an earlier night cannot be read', () => {
        vi.spyOn(process.stderr, 'write').mockReturnValue(true);
        const github = setUp({200: failed(FOO), 400: failed(FOO)});
        const results = github.nightlyResults;
        github.nightlyResults = id => {
            if (id === 300) {
                throw new Error('HTTP 502');
            }

            return results(id);
        };

        expect(() => plan({github, runId: 400})).not.toThrow();
        expect(plan({github, runId: 400}).starts[FOO]).toBe(0);
    });
});

describe('planSearch', () => {
    const commits = ['c0', 'c1', 'c2'];
    const search = (failing, verdicts = {}, starts = {}) => planSearch({
        failing, commits, verdicts, starts: Object.fromEntries(failing.map(test => [test, starts[test] ?? 0])),
    });

    it('takes five tests, from different classes first', () => {
        const failing = ['ATest::1', 'ATest::2', 'ATest::3', 'ATest::4', 'ATest::5', 'BTest::1', 'CTest::1'];

        expect(Object.keys(search(failing).starts)).toEqual(['ATest::1', 'BTest::1', 'CTest::1', 'ATest::2', 'ATest::3']);
    });

    it('takes tests nobody searched yet before the ones an earlier night did', () => {
        const failing = ['ATest::1', 'BTest::1', 'CTest::1', 'DTest::1', 'ETest::1', 'FTest::1'];
        const verdicts = {'ATest::1': {kind: CULPRIT, to: 'c1', head: 'c1'}};

        expect(Object.keys(search(failing, verdicts).starts)).toEqual(failing.slice(1));
    });

    it('leaves a test alone whose verdict is on tonight\'s commit already', () => {
        expect(search([FOO], {[FOO]: {kind: CULPRIT, to: 'c1', head: 'c2'}}).starts).toEqual({});
    });

    it('goes on with an unfinished search on the same commit', () => {
        expect(search([FOO], {[FOO]: {kind: UNRESOLVED, to: 'c1', head: 'c2'}}).starts).toEqual({[FOO]: 0});
    });

    it('has nothing to do when no commit landed since the test passed', () => {
        expect(search([FOO], {}, {[FOO]: 2}).starts).toEqual({});
    });
});

describe('readState', () => {
    it('survives a body without a readable state', () => {
        expect(readState(null).nights).toEqual([]);
        expect(readState(`${ISSUE_MARKER} {broken} -->`).nights).toEqual([]);
    });

    it('keeps what has the right shape and leaves out the rest', () => {
        const state = {
            nights: [{date: '2026-12-24', runId: 200}, {date: 'yesterday', runId: 1}, {date: '2026-12-24', runId: '2'}, null],
            misses: [{month: '2026-12', pr: 11, test: FOO}, {month: '2026-12', pr: '11', test: FOO}, {month: 12, pr: 11, test: FOO}],
            verdicts: {[FOO]: {kind: CULPRIT, to: sha('a'), head: sha('b')}, [BAR]: {kind: 'other', to: sha('a'), head: sha('b')}},
            failing: [FOO, 7, 'some text'],
        };

        expect(readState(`${ISSUE_MARKER} ${JSON.stringify(state)} -->`)).toEqual({
            nights: [{date: '2026-12-24', runId: 200}],
            misses: [{month: '2026-12', pr: 11, test: FOO}],
            verdicts: {[FOO]: {kind: CULPRIT, to: sha('a'), head: sha('b')}},
            failing: [FOO],
        });
    });

    it.each(['nights', 'misses', 'failing'])('reads %s of another type as none', key => {
        expect(readState(`${ISSUE_MARKER} ${JSON.stringify({[key]: {length: 1}})} -->`)[key]).toEqual([]);
    });
});

describe('readVerdicts', () => {
    it.each([
        ['an unknown kind', {kind: 'other', to: sha('a'), head: sha('b')}],
        ['no kind', {to: sha('a'), head: sha('b')}],
        ['a short commit', {kind: CULPRIT, to: 'aaaa', head: sha('b')}],
        ['a night that is no commit', {kind: CULPRIT, to: sha('a'), head: 'master'}],
        ['a list for a commit', {kind: CULPRIT, to: [sha('a')], head: sha('b')}],
        ['nothing', null],
    ])('leaves out a verdict with %s', (_, verdict) => {
        expect(readVerdicts({[FOO]: verdict, [BAR]: {kind: CULPRIT, to: sha('a'), head: sha('b'), more: 1}}))
            .toEqual({[BAR]: {kind: CULPRIT, to: sha('a'), head: sha('b')}});
    });

    it.each([[null], ['text'], [[1]]])('reads %j as no verdicts', value => {
        expect(readVerdicts(value)).toEqual({});
    });
});

describe('a verdict of tonight\'s search', () => {
    it.each([
        ['is about a commit outside the range', {kind: CULPRIT, to: sha('f'), head: sha('b')}],
        ['is about the commit the test passed on', {kind: CULPRIT, to: GREEN.sha, head: sha('b')}],
        ['is about another night', {kind: CULPRIT, to: sha('a'), head: sha('a')}],
        ['has an unknown kind', {kind: 'other', to: sha('a'), head: sha('b')}],
    ])('is not used when it %s', (_, verdict) => {
        const github = fakeGithub({results: {200: failed(FOO)}, verdicts: {200: {[FOO]: verdict}}});

        const {body} = night(github, 200, 'failure');

        expect(rowOf(body, FOO)).toContain('not searched: the search did not finish');
        expect(readState(body).verdicts).toEqual({});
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

        expect(createGithub('o/r', respond(responses)).pullRequestRun('abc')).toEqual({id: 9, outcomes: new Map()});
        responses['actions/workflows/php-tests.yml/runs'].workflow_runs[0].conclusion = 'failure';
        expect(createGithub('o/r', respond(responses)).pullRequestRun('abc')).toBeNull();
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

    describe('of a night in shards', () => {
        const LOG = '<testsuites><testcase name="a" class="B"/></testsuites>';
        const resultsWith = changes => {
            const files = {...Object.fromEntries(['1', '2', '3', '4', 'serial'].map(name => [name, LOG])), ...changes};
            const answer = respond({'actions/runs/5/artifacts': {artifacts: [{name: 'phpunit-junit'}]}});
            const execute = args => {
                if (args[0] === 'api') {
                    return answer(args);
                }
                Object.entries(files).filter(([, content]) => content !== null)
                    .forEach(([name, content]) => fs.writeFileSync(path.join(args.at(-1), `phpunit-junit-${name}.xml`), content));

                return '';
            };

            return createGithub('o/r', execute).nightlyResults(5);
        };

        it('is complete when every shard left its results', () => {
            expect(resultsWith({})).toMatchObject({complete: true, missingShards: []});
        });

        it.each([
            ['an empty log', {3: ''}, ['3']],
            ['half a log', {3: '<testsuites><testcase name="a" class="B"/>'}, ['3']],
            ['a log without tests', {serial: '<testsuites/>'}, ['serial']],
            ['no log', {1: null, serial: null}, ['1', 'serial']],
        ])('names the shards that left %s and keeps the results of the others', (_, changes, missingShards) => {
            const results = resultsWith(changes);

            expect(results).toMatchObject({complete: false, missingShards});
            expect(results.outcomes.get('B::a')).toBe(PASSED);
        });
    });

    it('does not take an incomplete pull request run as one that selected fewer tests', () => {
        const answer = respond({
            'actions/workflows/php-tests.yml/runs': {workflow_runs: [{id: 9, conclusion: 'failure'}]},
            'actions/runs/9/artifacts': {artifacts: [{name: 'phpunit-junit', expired: false}]},
        });
        const execute = args => args[0] === 'api' ? answer(args) : fs.writeFileSync(path.join(args.at(-1), 'phpunit-junit.xml'), '') ?? '';

        expect(createGithub('o/r', execute).pullRequestRun('abc')).toBeNull();
    });

    // Lines of run 51493907235.
    const LOG = `php-tests\tUNKNOWN STEP\t2026-12-24T02:43:13.5164567Z HEAD is now at 1c86a50 Merge ${sha('c')} into ${sha('d')}
php-tests\tUNKNOWN STEP\t2026-12-24T02:43:15.5153365Z selected: 73 test file(s) execute, reference or read the changed files
php-tests\tUNKNOWN STEP\t2026-12-24T02:50:00.0000000Z full: printed by a test`;

    it.each([
        ['a selection', LOG, {mode: 'selected', parents: [sha('c'), sha('d')]}],
        ['a run that is no pull request\'s', '2026Z HEAD is now at 1c86a50 #1 Merge it\n2026Z full: a workflow_dispatch run', {mode: 'full', parents: []}],
        ['a run that stopped before it', '2026Z HEAD is now at 1c86a50', null],
    ])('reads the log of %s', (_, log, selection) => {
        expect(createGithub('o/r', () => log).selectionOf(9)).toEqual(selection);
    });

    it('tells a file that is not there from one it could not read', () => {
        const failWith = stderr => () => {
            throw Object.assign(new Error('gh failed'), {stderr});
        };

        expect(createGithub('o/r', () => JSON.stringify({content: 'PD9waHA='})).sourceAt('abc', 'a.php')).toBe('<?php');
        const missing = () => createGithub('o/r', failWith('gh: Not Found (HTTP 404)')).sourceAt('abc', 'a.php');
        expect(missing).not.toThrow();
        expect(missing()).toBeNull();
        expect(() => createGithub('o/r', failWith('HTTP 502')).sourceAt('abc', 'a.php')).toThrow('gh failed');
    });

    it('writes an issue once, whatever happens to the response', () => {
        const execute = vi.fn(() => {
            throw new Error('timeout');
        });

        expect(() => createGithub('o/r', execute).createIssue({title: 'x'})).toThrow('timeout');
        expect(execute).toHaveBeenCalledTimes(1);
    });
});
