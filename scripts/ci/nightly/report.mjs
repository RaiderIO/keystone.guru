// Reports a red nightly run of the whole PHP suite (php-coverage.yml) in one GitHub issue, and closes that
// issue on the first green night. Everything written is public: test names and links, never output of a test.
//
// Usage: node scripts/ci/nightly/report.mjs plan --run <id> --output <plan.json>
//        node scripts/ci/nightly/report.mjs report --run <id> --conclusion <job result> [--dry-run true]
//
// Reads GITHUB_REPOSITORY and GH_TOKEN; appends to GITHUB_OUTPUT and GITHUB_STEP_SUMMARY when they are set.
import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
import {testClassToFile} from '../select-php-tests.mjs';
import {classifyRun} from './evidence.mjs';
import {createGithub} from './github.mjs';
import {
    changeComment, currentIssue, currentVerdicts, ISSUE_MARKER, ISSUE_TITLE, lastPassedAt, MAX_LISTED_TESTS, planSearch, readState,
    readVerdicts, renderIssue, selectionMisses, selectionMissLine,
} from './issue.mjs';
import {failingTests} from './junit.mjs';

const MAX_PULL_REQUEST_RUNS = 60;
// The issue has to be written within the job's 10 minutes, whatever is known by then.
const MAX_EVIDENCE_MINUTES = 5;

/**
 * The commits a failing test can have broken on, and per test where to start.
 *
 * @returns {{base: ?string, commits: string[], total: number, starts: Object<string, number>}} `commits` without the base
 */
function searchRange({github, run, lastGreen, failing}) {
    if (lastGreen === null) {
        return {base: null, commits: [], total: 0, starts: {}};
    }
    const {base, commits, total} = github.commitsBetween(lastGreen.sha, run.sha);
    if (failing.length === 0 || commits.length !== total) {
        return {base, commits, total, starts: {}};
    }
    const nights = github.nightsBetween(lastGreen, run)
        .map(({id, sha}) => ({sha, outcomes: orUnknown(() => github.nightlyResults(id).outcomes) ?? new Map()}));

    return {base, commits, total, starts: lastPassedAt({failing, nights, commits: [base, ...commits]})};
}

function planFrom({failing, range, verdicts}) {
    if (failing.length > 0 && Object.keys(range.starts).length === 0) {
        return {starts: {}, known: {}, reason: range.base === null ? 'there is no green run to compare with' : `${range.total} commits since the last green run are too many`};
    }

    return planSearch({failing, commits: [range.base, ...range.commits], starts: range.starts, verdicts});
}

/**
 * What the job that looks for culprits needs. Kept apart from the report, which has the token that writes
 * issues and therefore never runs application code.
 */
export function plan({github, runId}) {
    const run = github.run(runId);
    const failing = failingTests(github.nightlyResults(runId).outcomes);
    const lastGreen = github.lastGreenRun(run);
    const range = searchRange({github, run, lastGreen, failing});
    const issue = currentIssue(github.reportIssues(ISSUE_MARKER), lastGreen);

    return {commits: [range.base, ...range.commits], ...planFrom({failing, range, verdicts: readState(issue?.body).verdicts})};
}

/**
 * @returns {{action: string, body: ?string, comment: ?string, summary: string}}
 */
export function report({github, runId, conclusion, dryRun, isNightlyOnly, repositoryUrl, now = Date.now}) {
    const run = github.run(runId);
    if (!dryRun && github.newerNightlyRunExists(run)) {
        return {action: 'none', body: null, comment: null, summary: 'A newer nightly run exists, so this one reports nothing.'};
    }

    const issues = github.reportIssues(ISSUE_MARKER);
    const month = run.createdAt.slice(0, 7);
    const {outcomes, complete, missingShards} = github.nightlyResults(runId);
    if (conclusion === 'success') {
        if (!complete) {
            throw new Error('The nightly run ended green without complete test results');
        }

        const open = issues.filter(issue => issue.state === 'open');
        const comment = `Green again: [the run of ${run.createdAt.slice(0, 10)}](${run.url}) on ${run.sha}.`;
        if (!dryRun) {
            for (const {number} of open) {
                github.updateIssue(number, {state: 'closed', state_reason: 'completed'});
                github.comment(number, comment);
            }
        }

        return {
            action: open.length === 0 ? 'none' : 'close',
            body: null,
            comment: open.length === 0 ? null : comment,
            summary: `The nightly run is green. ${selectionMissLine(selectionMisses(issues.map(issue => readState(issue.body)), month), month)}`,
        };
    }

    const verdictsFile = orUnknown(() => github.nightlyVerdicts(runId));
    const lastGreen = github.lastGreenRun(run);
    const issue = currentIssue(issues, lastGreen);
    const previous = readState(issue?.body);
    // A test the run left no result for is not known to pass.
    const withoutResult = complete ? [] : previous.failing.filter(test => !outcomes.has(test));
    const failing = [...failingTests(outcomes), ...withoutResult].sort();
    const range = searchRange({github, run, lastGreen, failing});

    const commits = range.commits.map(sha => orUnknown(() => github.commit(sha)) ?? {sha, pr: null, headSha: null});
    const verdicts = currentVerdicts({
        failing, commits: [range.base, ...range.commits], starts: range.starts, found: readVerdicts(verdictsFile), earlier: previous.verdicts,
    });
    // The issue lists only so many; the ones something is known about come first.
    failing.sort((a, b) => Number(b in verdicts) - Number(a in verdicts));
    const sourceAt = memoize(github.sourceAt);
    const evidenceDeadline = now() + MAX_EVIDENCE_MINUTES * 60_000;
    const evidenceOf = headSha => {
        if (now() > evidenceDeadline) {
            return null;
        }
        const ownRun = github.pullRequestRun(headSha);

        return ownRun === null ? null : classifyRun({
            run: ownRun, tests: failing.slice(0, MAX_LISTED_TESTS), isNightlyOnly, sourceAt, nightlySha: run.sha,
            selectionOf: id => orUnknown(() => github.selectionOf(id)),
        });
    };
    const resultsByCommit = new Map((failing.length === 0 ? [] : commits).slice(-MAX_PULL_REQUEST_RUNS).reverse()
        .map(({sha, headSha}) => [sha, headSha === null ? null : orUnknown(() => evidenceOf(headSha))]));

    const search = planFrom({failing, range, verdicts: previous.verdicts});
    const searchNote = test => {
        if (Object.keys(search.starts).length === 0) {
            return search.reason;
        }

        return test in search.starts ? 'the search did not finish' : 'over the number of tests searched in one night';
    };
    const {body, state} = renderIssue({
        run, conclusion, failing, lastGreen, commits, resultsByCommit, previous, repositoryUrl,
        failedStep: orUnknown(() => github.failedStep(runId)),
        complete, missingShards, withoutResult,
        total: range.total,
        base: range.base,
        starts: range.starts,
        verdicts,
        searchNote,
        otherStates: issues.filter(other => other.number !== issue?.number).map(other => readState(other.body)),
    });

    const comment = issue === null ? null : changeComment(previous, state);
    let action = 'create';
    if (issue !== null) {
        action = issue.state === 'open' ? 'update' : 'reopen';
    }

    let number = issue?.number;
    if (!dryRun) {
        if (issue === null) {
            number = github.createIssue({title: ISSUE_TITLE, body, type: 'Bug', labels: ['unit testing']});
        } else {
            github.updateIssue(number, {body, state: 'open'});
            if (comment !== null) {
                github.comment(number, comment);
            }
        }
    }

    return {action, body, comment, summary: `The nightly run is red: ${action} issue ${number === undefined ? '' : `#${number}`}\n\n${body}`};
}

/**
 * Evidence that cannot be read is shown as unknown; it does not keep the issue from being written.
 */
function orUnknown(read) {
    try {
        return read();
    } catch (error) {
        process.stderr.write(`${error.message}\n`);

        return null;
    }
}

function memoize(read) {
    const known = new Map();

    return (...key) => {
        const id = key.join(' ');
        if (!known.has(id)) {
            known.set(id, read(...key));
        }

        return known.get(id);
    };
}

export function isNightlyOnlyIn(rootDir) {
    return test => {
        try {
            return /#\[Group\(['"]Nightly['"]\)\]/.test(fs.readFileSync(path.join(rootDir, testClassToFile(test.split('::')[0])), 'utf8'));
        } catch {
            return false;
        }
    };
}

function main() {
    const [command, ...rest] = process.argv.slice(2);
    const options = {};
    for (let i = 0; i < rest.length; i += 2) {
        options[rest[i].replace(/^--/, '')] = rest[i + 1];
    }

    const repository = process.env.GITHUB_REPOSITORY;
    const github = createGithub(repository);
    const append = (file, text) => file && fs.appendFileSync(file, `${text}\n`);

    if (command === 'plan') {
        const planned = plan({github, runId: options.run});
        fs.writeFileSync(options.output, JSON.stringify(planned));
        append(process.env.GITHUB_OUTPUT, `search=${Object.keys(planned.starts).length > 0}`);
        process.stdout.write(`${planned.reason}\n${Object.keys(planned.starts).join('\n')}\n`);

        return;
    }
    if (command !== 'report') {
        throw new Error(`Unknown command ${command}`);
    }

    const {action, body, comment, summary} = report({
        github,
        runId: options.run,
        conclusion: options.conclusion,
        dryRun: options['dry-run'] === 'true',
        isNightlyOnly: isNightlyOnlyIn(path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..', '..')),
        repositoryUrl: `https://github.com/${repository}`,
    });
    append(process.env.GITHUB_STEP_SUMMARY, `${options['dry-run'] === 'true' ? 'Dry run, nothing written.\n\n' : ''}${summary}`);
    process.stdout.write(`action: ${action}\n\n${body ?? ''}${comment === null ? '' : `\ncomment:\n${comment}\n`}`);
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    main();
}
