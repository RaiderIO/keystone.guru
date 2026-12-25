import {MAX_MAP_AGE_DAYS} from '../select-php-tests.mjs';
import {ALREADY_FAILING, CULPRIT, NOT_ALONE, UNRESOLVED} from './bisect.mjs';
import {FAILED, PASSED} from './junit.mjs';

export const ISSUE_TITLE = 'Nightly PHP test run is red on master';
export const ISSUE_MARKER = '<!-- nightly-php-coverage';

export const MAX_BISECTED_TESTS = 5;
export const MAX_BISECTED_COMMITS = 63;

const MAX_LISTED_TESTS = 25;
const MAX_LISTED_COMMITS = 100;
const MAX_LISTED_NIGHTS = 14;
// GitHub refuses a body over 65,536 characters.
const MAX_RECORDED_TESTS = 100;
const SELECTION_MISS_TARGET = 1;

const EMPTY_STATE = {nights: [], verdicts: {}, misses: [], failing: []};

/**
 * @typedef {import('./bisect.mjs').Verdict} Verdict
 * @typedef {import('./github.mjs').Commit} Commit
 * @typedef {{date: string, runId: number}} Night
 * @typedef {{month: string, pr: number}} Miss
 * @typedef {{nights: Night[], verdicts: Object<string, Verdict>, misses: Miss[], failing: string[]}} State
 */

/**
 * @param {?string} body
 * @returns {State} What an earlier night recorded in the issue, empty when there is nothing readable in it
 */
export function readState(body) {
    const match = (body ?? '').match(/<!-- nightly-php-coverage (\{.*\}) -->/);
    try {
        return {...EMPTY_STATE, ...JSON.parse(match?.[1] ?? '{}')};
    } catch {
        return EMPTY_STATE;
    }
}

function writeState(state) {
    // An escaped hyphen cannot end the HTML comment.
    return `${ISSUE_MARKER} ${JSON.stringify(state).replaceAll('-', '\\u002d')} -->`;
}

/**
 * What to run the bisection on, or why there is nothing to run it on.
 *
 * @param {{failing: string[], commits: string[], total: number, verdicts: Object<string, Verdict>}} input
 * @returns {{tests: string[], reason: string}}
 */
export function planBisection({failing, commits, total, verdicts}) {
    const open = failing.filter(test => [undefined, UNRESOLVED].includes(verdicts[test]?.kind));
    if (open.length === 0) {
        return {tests: [], reason: failing.length === 0 ? 'no failing test is known' : 'an earlier night already settled every failing test'};
    }
    if (total === 0) {
        return {tests: [], reason: 'no commit landed since the last green run'};
    }
    if (total > MAX_BISECTED_COMMITS || commits.length !== total) {
        return {tests: [], reason: `${total} commits since the last green run, the bisection takes at most ${MAX_BISECTED_COMMITS}`};
    }

    // One test per class first: tests of one class usually fail for one reason.
    const seen = new Map();
    const rank = new Map(open.map(test => {
        const testClass = test.split('::')[0];
        const position = seen.get(testClass) ?? 0;
        seen.set(testClass, position + 1);

        return [test, position];
    }));
    const tests = [...open].sort((a, b) => rank.get(a) - rank.get(b)).slice(0, MAX_BISECTED_TESTS);

    return {tests, reason: `${tests.length} of ${failing.length} failing test(s) over ${total} commit(s)`};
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
 *     withoutResult: string[], The failing tests that are listed only because they failed the night before
 *     lastGreen: ?import('./github.mjs').Run,
 *     commits: Commit[],
 *     total: number,
 *     verdicts: Object<string, Verdict>,
 *     bisectionNote: string,
 *     resultsByCommit: Map<string, ?Map<string, string>>,
 *     nightlyOnly: Set<string>,
 *     previous: State,
 *     otherStates: State[],
 *     repositoryUrl: string,
 * }} night
 * @returns {{body: string, state: State}}
 */
export function renderIssue(night) {
    const {run, failing, lastGreen, commits, total, repositoryUrl} = night;
    const date = run.createdAt.slice(0, 10);
    const verdicts = Object.fromEntries(failing
        .map(test => [test, night.verdicts[test] ?? night.previous.verdicts[test]])
        .filter(([, verdict]) => verdict !== undefined));

    const pullRequestOf = sha => commits.find(commit => commit.sha === sha)?.pr ?? null;
    const missed = failing.filter(test => verdicts[test]?.kind === CULPRIT
        && ownRun(test, verdicts[test].sha, night) === OWN_RUN_NOT_SELECTED
        && pullRequestOf(verdicts[test].sha) !== null);
    const misses = [...night.previous.misses];
    for (const pr of new Set(missed.map(test => pullRequestOf(verdicts[test].sha)))) {
        if (!misses.some(miss => miss.pr === pr)) {
            misses.push({month: date.slice(0, 7), pr});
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
        lines.push(`No complete test results: the job ended as "${night.conclusion}"${step}. Tests that failed the night before stay listed until a run has a result for them.`, '');
    } else if (failing.length === 0) {
        lines.push(`No test failed: the job ended as "${night.conclusion}"${step}.`);
    }
    if (failing.length > 0) {
        lines.push('| # | Test | Broken by | Its own pull request run |', '|---|---|---|---|');
        failing.slice(0, MAX_LISTED_TESTS).forEach((test, index) => {
            const verdict = verdicts[test];
            const pr = verdict?.kind === CULPRIT ? pullRequestOf(verdict.sha) : null;
            const culprit = verdict?.kind === CULPRIT
                ? `${pr === null ? '' : `#${pr} in `}${commitLink(verdict.sha)}`
                : describeVerdict(verdict, night.bisectionNote, commitLink);
            const own = verdict?.kind === CULPRIT ? ownRun(test, verdict.sha, night) : '-';
            const name = night.withoutResult.includes(test) ? `\`${test}\` (no result tonight)` : `\`${test}\``;
            lines.push(`| ${index + 1} | ${name} | ${culprit} | ${own} |`);
        });
        if (failing.length > MAX_LISTED_TESTS) {
            lines.push('', `And ${failing.length - MAX_LISTED_TESTS} more, in the \`phpunit-junit\` artifact of the run.`);
        }
        lines.push('', 'The bisection names the first commit a test fails on, so a failure two pull requests cause together is put on the later one.');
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
            const numbers = accept => failing.slice(0, MAX_LISTED_TESTS)
                .flatMap((test, index) => accept(results.get(test), test) ? [index + 1] : []).join(', ') || '-';
            let cells = [];
            if (failing.length > 0) {
                cells = results === null ? ['unknown', 'unknown', 'unknown'] : [
                    numbers(outcome => outcome === PASSED),
                    numbers(outcome => outcome === FAILED),
                    numbers((outcome, test) => outcome === undefined && !night.nightlyOnly.has(test)),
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

const OWN_RUN_NOT_SELECTED = 'not selected: a selection miss';

function ownRun(test, sha, night) {
    if (night.nightlyOnly.has(test)) {
        return 'never runs there: `Nightly` group';
    }
    const results = night.resultsByCommit.get(sha) ?? null;
    if (results === null) {
        return 'unknown';
    }

    const outcome = results.get(test);
    if (outcome === undefined) {
        return OWN_RUN_NOT_SELECTED;
    }

    return outcome === PASSED ? 'passed there: it broke together with an earlier merge' : `${outcome} there`;
}

function describeVerdict(verdict, bisectionNote, commitLink) {
    switch (verdict?.kind) {
        case NOT_ALONE:
            return 'nobody named: it passes when run on its own, so it is flaky or depends on the tests before it';
        case ALREADY_FAILING:
            return 'nobody named: it also fails on the last green commit, so it is flaky or depends on the environment';
        case UNRESOLVED:
            return verdict.from === undefined || verdict.to === undefined
                ? 'not narrowed down'
                : `not narrowed down further than after ${commitLink(verdict.from)}, up to ${commitLink(verdict.to)}`;
        default:
            return `not bisected: ${bisectionNote}`;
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
