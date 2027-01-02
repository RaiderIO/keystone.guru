import {execFileSync} from 'node:child_process';
import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import {isComplete, parseJunit} from './junit.mjs';
import {shardNames, SHARDS} from './shards.mjs';

export const COVERAGE_WORKFLOW = 'php-coverage.yml';
export const COVERAGE_JOB = 'php-coverage';
const PR_WORKFLOW = 'php-tests.yml';
const JUNIT_ARTIFACT = 'phpunit-junit';
const VERDICTS_ARTIFACT = 'nightly-verdicts';
const READ_ATTEMPTS = 3;

/**
 * @typedef {{sha: string, pr: ?number, headSha: ?string}} Commit
 * @typedef {{id: number, sha: string, createdAt: string, url: string}} Run
 */

/**
 * Everything goes through `gh` with an argument array, never through a shell.
 */
function gh(args, input) {
    return execFileSync('gh', args, {encoding: 'utf8', input, maxBuffer: 256 * 1024 * 1024, stdio: ['pipe', 'pipe', 'pipe']});
}

export function createGithub(repository, execute = gh) {
    const root = `repos/${repository}`;

    const read = endpoint => {
        for (let attempt = 1; ; attempt++) {
            try {
                return JSON.parse(execute(['api', `${root}/${endpoint}`]));
            } catch (error) {
                if (attempt === READ_ATTEMPTS) {
                    throw error;
                }
            }
        }
    };
    const write = (method, endpoint, body) => JSON.parse(
        execute(['api', '--method', method, `${root}/${endpoint}`, '--input', '-'], JSON.stringify(body)),
    );
    const jobsOf = runId => read(`actions/runs/${Number(runId)}/jobs?per_page=100`).jobs;
    const toRun = run => ({id: run.id, sha: run.head_sha, createdAt: run.created_at, url: run.html_url});
    const artifactsOf = runId => read(`actions/runs/${Number(runId)}/artifacts?per_page=100`).artifacts;
    const hasArtifact = (runId, name) => artifactsOf(runId).some(artifact => artifact.name === name && !artifact.expired);
    const download = (runId, name) => {
        const directory = fs.mkdtempSync(path.join(os.tmpdir(), 'nightly-'));
        try {
            execute(['run', 'download', String(runId), '--repo', repository, '--name', name, '--dir', directory]);

            return fs.readdirSync(directory).map(name => ({name, content: fs.readFileSync(path.join(directory, name), 'utf8')}));
        } finally {
            fs.rmSync(directory, {recursive: true, force: true});
        }
    };
    const junitOf = runId => {
        const logs = download(runId, JUNIT_ARTIFACT);

        return {
            outcomes: parseJunit(logs.map(log => log.content).join('\n')),
            complete: logs.length > 0 && logs.every(log => isComplete(log.content)),
        };
    };
    const nightlyRuns = () => read(`actions/workflows/${COVERAGE_WORKFLOW}/runs?event=schedule&branch=master&per_page=100`).workflow_runs;

    return {
        run: runId => toRun(read(`actions/runs/${Number(runId)}`)),

        /**
         * The newest nightly run on master before `run` whose suite passed. A run that is red only because its
         * report failed still counts as green.
         *
         * @returns {?Run}
         */
        lastGreenRun: run => {
            const green = nightlyRuns().find(candidate => candidate.id !== run.id
                && candidate.created_at < run.createdAt
                && candidate.status === 'completed'
                && (candidate.conclusion === 'success'
                    || (candidate.conclusion === 'failure'
                        && jobsOf(candidate.id).some(job => job.name === COVERAGE_JOB && job.conclusion === 'success'))));

            return green === undefined ? null : toRun(green);
        },

        /**
         * The nightly runs between two others, newest first.
         *
         * @returns {Run[]}
         */
        nightsBetween: (from, to) => nightlyRuns()
            .filter(candidate => candidate.status === 'completed' && candidate.created_at > from.createdAt && candidate.created_at < to.createdAt)
            .map(toRun),

        newerNightlyRunExists: run => nightlyRuns().some(candidate => candidate.created_at > run.createdAt),

        /**
         * The step the coverage job stopped in, null when it cannot be told.
         *
         * @returns {?string}
         */
        failedStep: runId => jobsOf(runId)
            .find(job => job.name === COVERAGE_JOB)?.steps
            .find(step => !['success', 'skipped', null].includes(step.conclusion))?.name ?? null,

        /**
         * The commits after `base` up to and including `head`, oldest first.
         *
         * @returns {{base: string, commits: string[], total: number}}
         */
        commitsBetween: (base, head) => {
            const comparison = read(`compare/${base}...${head}?per_page=100`);
            const commits = comparison.commits.map(commit => commit.sha);
            for (let page = 2; commits.length < comparison.total_commits && page <= 5; page++) {
                commits.push(...read(`compare/${base}...${head}?per_page=100&page=${page}`).commits.map(commit => commit.sha));
            }

            return {base: comparison.merge_base_commit.sha, commits, total: comparison.total_commits};
        },

        /**
         * @returns {Commit}
         */
        commit: sha => {
            const pullRequest = read(`commits/${sha}/pulls`).find(candidate => candidate.merge_commit_sha === sha);

            return {sha, pr: pullRequest?.number ?? null, headSha: pullRequest?.head.sha ?? null};
        },

        /**
         * The last `php-tests` run of a pull request's head commit: without outcomes when it selected no test,
         * null when that cannot be told (no finished run, expired or incomplete results).
         *
         * @returns {?{id: number, outcomes: Map<string, string>}}
         */
        pullRequestRun: headSha => {
            const run = read(`actions/workflows/${PR_WORKFLOW}/runs?head_sha=${headSha}&per_page=20`).workflow_runs
                .find(candidate => ['success', 'failure'].includes(candidate.conclusion));
            if (run === undefined) {
                return null;
            }

            const artifact = artifactsOf(run.id)
                .find(candidate => candidate.name === JUNIT_ARTIFACT);
            if (artifact === undefined) {
                return run.conclusion === 'success' ? {id: run.id, outcomes: new Map()} : null;
            }

            if (artifact.expired) {
                return null;
            }
            const {outcomes, complete} = junitOf(run.id);

            return complete ? {id: run.id, outcomes} : null;
        },

        /**
         * What scripts/ci/select-php-tests.mjs decided in a `php-tests` run, and the commits its checkout merged.
         * Only the log has it: the step's output and summary are not in the API.
         *
         * @returns {?{mode: string, parents: string[]}}
         */
        selectionOf: runId => {
            const log = execute(['run', 'view', String(Number(runId)), '--repo', repository, '--log']);
            const mode = log.match(/Z (selected|full|none): /)?.[1];
            const parents = log.match(/Z HEAD is now at \S+ Merge ([0-9a-f]{40}) into ([0-9a-f]{40})/)?.slice(1);

            return mode === undefined ? null : {mode, parents: parents ?? []};
        },

        /**
         * @returns {?string} Null when the commit does not have the file
         */
        sourceAt: (sha, file) => {
            try {
                const {content} = JSON.parse(execute(['api', `${root}/contents/${file}?ref=${sha}`]));

                return Buffer.from(content, 'base64').toString('utf8');
            } catch (error) {
                if (String(error.stderr ?? '').includes('HTTP 404')) {
                    return null;
                }
                throw error;
            }
        },

        /**
         * The results of the nightly run itself; not complete when PHPUnit did not get to write all of them.
         *
         * @returns {{outcomes: Map<string, string>, complete: boolean, missingShards: string[]}} `missingShards` is
         *     empty when no shard left a log
         */
        nightlyResults: runId => {
            const logs = hasArtifact(runId, JUNIT_ARTIFACT) ? download(runId, JUNIT_ARTIFACT) : [];
            const hasResults = log => log !== undefined && isComplete(log.content) && parseJunit(log.content).size > 0;
            const shardLog = shard => logs.find(({name}) => name === `phpunit-junit-${shard}.xml`);
            const shards = shardNames(SHARDS);
            const missingShards = shards.some(shardLog) ? shards.filter(shard => !hasResults(shardLog(shard))) : [];

            return {
                outcomes: parseJunit(logs.map(log => log.content).join('\n')),
                complete: logs.length > 0 && logs.every(hasResults) && missingShards.length === 0,
                missingShards,
            };
        },

        /**
         * What the search for culprits found, null when it did not run or did not finish.
         *
         * @returns {?Object<string, import('./culprits.mjs').Verdict>}
         */
        nightlyVerdicts: runId => hasArtifact(runId, VERDICTS_ARTIFACT)
            ? JSON.parse(download(runId, VERDICTS_ARTIFACT)[0].content)
            : null,

        // Anybody can open an issue with the marker in it; only the workflow token posts as this account.
        reportIssues: marker => read('issues?creator=github-actions%5Bbot%5D&state=all&sort=created&direction=desc&per_page=100')
            .filter(issue => issue.pull_request === undefined && (issue.body ?? '').includes(marker))
            .map(issue => ({number: issue.number, state: issue.state, body: issue.body})),

        createIssue: issue => write('POST', 'issues', issue).number,
        updateIssue: (number, changes) => write('PATCH', `issues/${number}`, changes),
        comment: (number, body) => write('POST', `issues/${number}/comments`, {body}),
    };
}
