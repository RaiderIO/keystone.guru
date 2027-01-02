import {MAX_MAP_AGE_DAYS} from '../select-php-tests.mjs';
import {ADDED, CULPRIT, KINDS, NOT_ALONE, RESUMABLE, SAME_COMMIT, UNRESOLVED} from './culprits.mjs';
import {NIGHTLY_GROUP, NOT_SELECTED, NOT_THERE_YET, UNKNOWN, WHOLE_SUITE} from './evidence.mjs';
import {FAILED, PASSED} from './junit.mjs';

export const ISSUE_TITLE = 'Nightly PHP test run is red on master';
export const ISSUE_MARKER = '<!-- nightly-php-coverage';

export const MAX_SEARCHED_TESTS = 5;

export const MAX_LISTED_TESTS = 25;
const MAX_LISTED_COMMITS = 100;
const MAX_LISTED_NIGHTS = 14;
// GitHub refuses a body over 65,536 characters.
const MAX_RECORDED_TESTS = 100;
const SELECTION_MISS_TARGET = 1;

/**
 * @typedef {import('./culprits.mjs').Verdict} Verdict
 * @typedef {import('./github.mjs').Commit} Commit
 * @typedef {{date: string, runId: number}} Night
 * @typedef {{month: string, pr: number, test: string}} Miss
 * @typedef {{nights: Night[], verdicts: Object<string, Verdict>, misses: Miss[], failing: string[]}} State
 */

/**
 * @param {?string} body
 * @returns {State} What an earlier night recorded in the issue, empty when there is nothing readable in it
 */
export function readState(body) {
    const match = (body ?? '').match(/<!-- nightly-php-coverage (\{.*\}) -->/);
    let state;
    try {
        state = JSON.parse(match?.[1] ?? '{}');
    } catch {
        state = {};
    }
    const listOf = (value, isValid) => Array.isArray(value) ? value.filter(isValid) : [];

    return {
        nights: listOf(state.nights, night => /^\d{4}-\d\d-\d\d$/.test(night?.date) && Number.isInteger(night.runId)),
        verdicts: readVerdicts(state.verdicts),
        misses: listOf(state.misses, miss => /^\d{4}-\d\d$/.test(miss?.month) && Number.isInteger(miss.pr) && isTest(miss.test)),
        failing: listOf(state.failing, isTest),
    };
}

function isTest(value) {
    return typeof value === 'string' && /^[\p{L}\p{N}_\\:]+$/u.test(value);
}

/**
 * The verdicts in a file or an issue that have a known kind and name commits; whether those are in the range is
 * up to `holds()`.
 *
 * @returns {Object<string, Verdict>}
 */
export function readVerdicts(value) {
    const isCommit = sha => typeof sha === 'string' && /^[0-9a-f]{40}$/.test(sha);

    return Object.fromEntries(Object.entries(value ?? {})
        .filter(([, verdict]) => KINDS.includes(verdict?.kind) && isCommit(verdict.to) && isCommit(verdict.head))
        .map(([test, {kind, to, head}]) => [test, {kind, to, head}]));
}

function writeState(state) {
    // An escaped hyphen cannot end the HTML comment.
    return `${ISSUE_MARKER} ${JSON.stringify(state).replaceAll('-', '\\u002d')} -->`;
}

/**
 * Where the search for a test starts: the commit of the last night it passed on, else the last green one.
 *
 * @param {{failing: string[], nights: {sha: string, outcomes: Map<string, string>}[], commits: string[]}} input
 *     `nights` holds the red nights since the last green one, newest first; `commits` starts with the green commit.
 * @returns {Object<string, number>} Test => index in `commits`
 */
export function lastPassedAt({failing, nights, commits}) {
    return Object.fromEntries(failing.map(test => {
        const passed = nights.find(night => night.outcomes.get(test) === PASSED && commits.includes(night.sha));

        return [test, passed === undefined ? 0 : commits.indexOf(passed.sha)];
    }));
}

/**
 * What an earlier night found still holds only when the test has not passed on a night since.
 */
function holds(verdict, start, commits) {
    const to = commits.indexOf(verdict?.to);

    return start < to && to <= commits.indexOf(verdict.head);
}

/**
 * Which tests to search the culprit of, or why there is nothing to search.
 *
 * @param {{failing: string[], commits: string[], starts: Object<string, number>, verdicts: Object<string, Verdict>}} input
 * @returns {{starts: Object<string, number>, known: Object<string, Verdict>, reason: string}}
 */
export function planSearch({failing, commits, starts, verdicts}) {
    if (failing.length === 0) {
        return {starts: {}, known: {}, reason: 'no failing test is known'};
    }
    const head = commits.length - 1;
    const searched = failing.filter(test => holds(verdicts[test], starts[test], commits));
    const isSettled = test => searched.includes(test) && verdicts[test].head === commits[head] && verdicts[test].kind !== UNRESOLVED;
    const open = failing.filter(test => starts[test] < head && !isSettled(test));
    if (open.length === 0) {
        return {starts: {}, known: {}, reason: 'no failing test has commits left to search'};
    }

    // Tests nobody searched yet first, and one per class: tests of one class usually fail for one reason.
    const seen = new Map();
    const rank = new Map(open.map(test => {
        const testClass = test.split('::')[0];
        const position = seen.get(testClass) ?? 0;
        seen.set(testClass, position + 1);

        return [test, position + (searched.includes(test) ? open.length : 0)];
    }));
    const tests = [...open].sort((a, b) => rank.get(a) - rank.get(b)).slice(0, MAX_SEARCHED_TESTS);

    return {
        starts: Object.fromEntries(tests.map(test => [test, starts[test]])),
        known: Object.fromEntries(tests.filter(test => searched.includes(test) && RESUMABLE.includes(verdicts[test].kind))
            .map(test => [test, verdicts[test]])),
        reason: `${tests.length} of ${failing.length} failing test(s), over at most ${head - Math.min(...tests.map(test => starts[test]))} commit(s)`,
    };
}

/**
 * What is known about each failing test after tonight's search.
 *
 * @param {{
 *     failing: string[], commits: string[], starts: Object<string, number>,
 *     found: Object<string, Verdict>, earlier: Object<string, Verdict>,
 * }} input
 * @returns {Object<string, Verdict>}
 */
export function currentVerdicts({failing, commits, starts, found, earlier}) {
    const head = commits.at(-1);
    const verdicts = {};
    for (const test of failing) {
        if (starts[test] === undefined) {
            continue;
        }
        const usable = holds(earlier[test], starts[test], commits)
            && (earlier[test].head === head || RESUMABLE.includes(earlier[test].kind));
        const isFound = holds(found[test], starts[test], commits) && found[test].head === head;
        const isNarrower = usable && isFound && commits.indexOf(earlier[test].to) < commits.indexOf(found[test].to);
        if (commits[starts[test]] === head) {
            verdicts[test] = {kind: SAME_COMMIT, to: head, head};
        } else if (isFound && !(found[test].kind === UNRESOLVED && isNarrower)) {
            verdicts[test] = found[test];
        } else if (usable) {
            verdicts[test] = earlier[test];
        }
    }

    return verdicts;
}

/**
 * The issue this night belongs to: the open one, or one somebody closed while the run stayed red.
 */
export function currentIssue(issues, lastGreen) {
    return issues.find(issue => issue.state === 'open')
        ?? issues.find(issue => lastGreen !== null && readState(issue.body).nights.some(night => night.runId > lastGreen.id))
        ?? null;
}

/**
 * Distinct pull requests that broke a test their own run had not selected.
 */
export function selectionMisses(states, month) {
    return new Set(states.flatMap(state => state.misses).filter(miss => miss.month === month).map(miss => miss.pr)).size;
}

export function selectionMissLine(count, month) {
    return `Selection misses in ${month}: ${count} (accepted: at most ${SELECTION_MISS_TARGET} a month). A miss is a pull request that broke a test its own run had not selected.`;
}

/**
 * @param {{
 *     run: import('./github.mjs').Run,
 *     conclusion: string,
 *     failedStep: ?string,
 *     failing: string[],
 *     complete: boolean,
 *     missingShards: string[],
 *     withoutResult: string[], The failing tests that are listed only because they failed the night before
 *     lastGreen: ?import('./github.mjs').Run,
 *     commits: Commit[],
 *     total: number,
 *     base: ?string, The commit before the first of `commits`
 *     verdicts: Object<string, Verdict>,
 *     starts: Object<string, number>,
 *     searchNote: (test: string) => string,
 *     resultsByCommit: Map<string, ?Map<string, string>>, Per commit what evidence.mjs says of each failing test
 *     previous: State,
 *     otherStates: State[],
 *     repositoryUrl: string,
 * }} night
 * @returns {{body: string, state: State}}
 */
export function renderIssue(night) {
    const {run, failing, lastGreen, commits, total, verdicts, repositoryUrl} = night;
    const date = run.createdAt.slice(0, 10);

    const pullRequestOf = sha => commits.find(commit => commit.sha === sha)?.pr ?? null;
    // Named tonight, on every commit up to tonight's.
    const isNamed = test => [CULPRIT, ADDED].includes(verdicts[test]?.kind) && verdicts[test].head === run.sha;
    const ownRun = (test, sha) => night.resultsByCommit.get(sha)?.get(test) ?? UNKNOWN;
    const missed = failing.filter(test => isNamed(test)
        && ownRun(test, verdicts[test].to) === NOT_SELECTED
        && pullRequestOf(verdicts[test].to) !== null);
    // Only a pull request that is still named for the test keeps its miss.
    const misses = night.previous.misses
        .filter(miss => !failing.includes(miss.test) || pullRequestOf(verdicts[miss.test]?.to) === miss.pr);
    for (const test of missed) {
        const pr = pullRequestOf(verdicts[test].to);
        if (!misses.some(miss => miss.pr === pr && miss.test === test)) {
            misses.push({month: date.slice(0, 7), pr, test});
        }
    }

    const state = {
        nights: [...night.previous.nights.filter(({runId}) => runId !== run.id), {date, runId: run.id}],
        misses,
        verdicts,
        failing: failing.slice(0, MAX_RECORDED_TESTS),
    };

    const commitLink = sha => `[${sha.slice(0, 10)}](${repositoryUrl}/commit/${sha})`;
    const runLink = ({date: day, runId}) => `[${day}](${repositoryUrl}/actions/runs/${runId})`;
    const lines = [
        `The nightly run of the whole PHP suite on master is red since ${state.nights[0].date} (${state.nights.length} night(s)). This issue is updated every night and closes itself when the run is green again.`,
        '',
        `- Latest run: ${runLink({date, runId: run.id})} on ${commitLink(run.sha)}`,
        `- Last green run: ${lastGreen === null ? 'none found' : `${runLink({date: lastGreen.createdAt.slice(0, 10), runId: lastGreen.id})} on ${commitLink(lastGreen.sha)}`}`,
        `- A red run writes no test impact map. Once the last one is ${MAX_MAP_AGE_DAYS} days old, every pull request runs the whole suite.`,
        '',
        '### Failing tests',
        '',
    ];

    const step = night.failedStep === null ? '' : ` in the step "${night.failedStep.replace(/[^\w .,:()-]/g, '')}"`;
    if (!night.complete) {
        const missing = night.missingShards.length === 0
            ? 'No complete test results'
            : `Shard ${night.missingShards.join(', ')} left no results, so that part of the suite is missing here`;
        lines.push(`${missing}: the job ended as "${night.conclusion}"${step}. Tests that failed the night before stay listed until a run has a result for them.`, '');
    } else if (failing.length === 0) {
        lines.push(`No test failed: the job ended as "${night.conclusion}"${step}.`);
    }
    if (failing.length > 0) {
        lines.push('| # | Test | Broken by | Its own pull request run |', '|---|---|---|---|');
        failing.slice(0, MAX_LISTED_TESTS).forEach((test, index) => {
            const culprit = describeVerdict(verdicts[test], {
                pullRequestOf, commitLink, note: night.searchNote(test), head: run.sha, start: commits[night.starts[test] - 1]?.sha ?? night.base,
            });
            const own = isNamed(test) ? OWN_RUN[ownRun(test, verdicts[test].to)] ?? 'skipped there' : '-';
            const name = night.withoutResult.includes(test) ? `\`${test}\` (no result tonight)` : `\`${test}\``;
            lines.push(`| ${index + 1} | ${name} | ${culprit} | ${own} |`);
        });
        if (failing.length > MAX_LISTED_TESTS) {
            lines.push('', `And ${failing.length - MAX_LISTED_TESTS} more, in the \`phpunit-junit\` artifact of the run.`);
        }
        lines.push('', 'A pull request is named when the test, run on its own, fails on its commit and on every commit after it, and passes on the one before. A failure two pull requests cause together is put on the later one. Check it by hand before acting on it.');
    }

    lines.push('', `### Commits since the last green run (${total})`, '');
    if (commits.length === 0) {
        lines.push(lastGreen === null ? 'Unknown: there is no green run to compare with.' : 'None: the same code was green before, so the cause is a flaky test or the environment.');
    } else {
        const compare = `[Compare](${repositoryUrl}/compare/${lastGreen.sha}...${run.sha}).`;
        lines.push(...(failing.length === 0
            ? [compare, '', '| Commit | Pull request |', '|---|---|']
            : [`${compare} The numbers are the tests above, as the last run of each pull request had them.`, '',
                '| Commit | Pull request | Passed there | Failed there | Not selected |', '|---|---|---|---|---|']));
        for (const commit of [...commits].reverse().slice(0, MAX_LISTED_COMMITS)) {
            const results = night.resultsByCommit.get(commit.sha) ?? null;
            const numbers = kind => failing.slice(0, MAX_LISTED_TESTS)
                .flatMap((test, index) => results.get(test) === kind ? [index + 1] : []).join(', ');
            let cells = [];
            if (failing.length > 0) {
                cells = results === null ? ['unknown', 'unknown', 'unknown'] : [
                    numbers(PASSED) || '-',
                    numbers(FAILED) || '-',
                    [numbers(NOT_SELECTED), numbers(UNKNOWN) && `unknown: ${numbers(UNKNOWN)}`].filter(Boolean).join('; ') || '-',
                ];
            }
            // In backticks: a plain reference would leave a mention on every pull request of the range.
            lines.push(`| ${[commitLink(commit.sha), commit.pr === null ? '-' : `\`#${commit.pr}\``, ...cells].join(' | ')} |`);
        }
        if (total > MAX_LISTED_COMMITS) {
            lines.push('', `And ${total - MAX_LISTED_COMMITS} older.`);
        }
    }

    const month = date.slice(0, 7);
    lines.push('', '### Red nights', '', state.nights.slice(-MAX_LISTED_NIGHTS).reverse().map(runLink).join(', '), '',
        selectionMissLine(selectionMisses([state, ...night.otherStates], month), month), '', writeState(state));

    return {body: `${lines.join('\n')}\n`, state};
}

const OWN_RUN = {
    [PASSED]: 'passed there: it broke together with an earlier merge',
    [FAILED]: 'failed there',
    [NOT_SELECTED]: 'not selected: a selection miss',
    [WHOLE_SUITE]: 'ran the whole suite, without this test',
    [NOT_THERE_YET]: 'the test did not exist there yet',
    [NIGHTLY_GROUP]: 'never runs there: `Nightly` group',
    [UNKNOWN]: 'unknown',
};

function describeVerdict(verdict, {pullRequestOf, commitLink, note, head, start}) {
    const commit = sha => `${pullRequestOf(sha) === null ? '' : `#${pullRequestOf(sha)} in `}${commitLink(sha)}`;
    const asOf = verdict?.head === head ? '' : `, as of ${verdict === undefined ? '' : commitLink(verdict.head)}; the commits after that are not searched`;
    switch (verdict?.kind) {
        case CULPRIT:
            return `${commit(verdict.to)}${asOf}`;
        case ADDED:
            return `fails since it was added in ${commit(verdict.to)}${asOf}`;
        case NOT_ALONE:
            return 'nobody named: it passes when run on its own, or not every time, so it is flaky or depends on the tests before it';
        case SAME_COMMIT:
            return 'nobody named: it both passed and failed on one commit, so it is flaky or depends on the environment';
        case UNRESOLVED:
            return `not narrowed down further than after ${commitLink(start)}, up to ${commitLink(verdict.to)}${asOf}`;
        default:
            return `not searched: ${note}`;
    }
}

/**
 * The comment for a night whose failing tests differ from the night before; null when they are the same, or too
 * many to compare.
 */
export function changeComment(previous, state) {
    const added = state.failing.filter(test => !previous.failing.includes(test));
    const gone = previous.failing.filter(test => !state.failing.includes(test));
    const truncated = [previous, state].some(({failing}) => failing.length === MAX_RECORDED_TESTS);
    if (truncated || (added.length === 0 && gone.length === 0)) {
        return null;
    }

    const section = (title, tests) => tests.length === 0 ? [] : [
        `${title}:`, '', ...tests.slice(0, MAX_LISTED_TESTS).map(test => `- \`${test}\``),
        ...(tests.length > MAX_LISTED_TESTS ? [`- and ${tests.length - MAX_LISTED_TESTS} more`] : []), '',
    ];

    return [...section('Failing since last night', added), ...section('No longer failing', gone)].join('\n').trim();
}
