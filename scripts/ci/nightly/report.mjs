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
import {createGithub} from './github.mjs';
import {
    changeComment, currentIssue, ISSUE_MARKER, ISSUE_TITLE, planBisection, readState, renderIssue, selectionMisses, selectionMissLine,
} from './issue.mjs';
import {failingTests} from './junit.mjs';

const MAX_PULL_REQUEST_RUNS = 60;

/**
 * What the bisection job needs. Kept apart from the report, which has the token that writes issues and
 * therefore never runs application code.
 */
export function plan({github, runId}) {
    const run = github.run(runId);
    const failing = failingTests(github.nightlyResults(runId).outcomes);
    const lastGreen = github.lastGreenRun(run);
    if (lastGreen === null) {
        return {commits: [], tests: [], reason: 'there is no green run to compare with'};
    }

    const {base, commits, total} = github.commitsBetween(lastGreen.sha, run.sha);
    const issue = currentIssue(github.reportIssues(ISSUE_MARKER), lastGreen);

    return {commits: [base, ...commits], ...planBisection({failing, commits, total, verdicts: readState(issue?.body).verdicts})};
}

/**
 * @returns {{action: string, body: ?string, comment: ?string, summary: string}}
 */
export function report({github, runId, conclusion, dryRun, isNightlyOnly, repositoryUrl}) {
    const run = github.run(runId);
    if (!dryRun && github.newerNightlyRunExists(run)) {
        return {action: 'none', body: null, comment: null, summary: 'A newer nightly run exists, so this one reports nothing.'};
    }

    const issues = github.reportIssues(ISSUE_MARKER);
    const month = run.createdAt.slice(0, 7);
    const {outcomes, complete} = github.nightlyResults(runId);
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

    const verdicts = orUnknown(() => github.nightlyVerdicts(runId));
    const lastGreen = github.lastGreenRun(run);
    const range = lastGreen === null ? {commits: [], total: 0} : github.commitsBetween(lastGreen.sha, run.sha);
    const issue = currentIssue(issues, lastGreen);
    const previous = readState(issue?.body);
    // A test the run left no result for is not known to pass.
    const withoutResult = complete ? [] : previous.failing.filter(test => !outcomes.has(test));
    const failing = [...failingTests(outcomes), ...withoutResult].sort();

    const commits = range.commits.map(sha => orUnknown(() => github.commit(sha)) ?? {sha, pr: null, headSha: null});
    const resultsByCommit = new Map((failing.length === 0 ? [] : commits).slice(-MAX_PULL_REQUEST_RUNS)
        .map(({sha, headSha}) => [sha, headSha === null ? null : orUnknown(() => github.pullRequestResults(headSha))]));

    const bisection = planBisection({failing, commits: range.commits, total: range.total, verdicts: previous.verdicts});
    const {body, state} = renderIssue({
        run, conclusion, failing, lastGreen, commits, resultsByCommit, previous, repositoryUrl,
        failedStep: orUnknown(() => github.failedStep(runId)),
        complete, withoutResult,
        total: range.total,
        verdicts: verdicts ?? {},
        bisectionNote: bisection.tests.length === 0
            ? bisection.reason
            : (verdicts === null ? 'the bisection did not finish' : 'over the number of tests bisected in one night'),
        nightlyOnly: new Set(failing.filter(isNightlyOnly)),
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
        append(process.env.GITHUB_OUTPUT, `bisect=${planned.tests.length > 0}`);
        process.stdout.write(`${planned.reason}\n${planned.tests.join('\n')}\n`);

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
