// Names the commit since which a test the nightly run saw failing fails, by running only the failing tests on
// the commits before it, newest first, back to the last night the test passed.
//
// Usage: node scripts/ci/nightly/culprits.mjs --plan <plan.json> --output <verdicts.json> --minutes <budget>
import {execFileSync} from 'node:child_process';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
import {selectedPhpunitConfig, testClassToFile} from '../select-php-tests.mjs';
import {FAILED, isComplete, parseJunit, PASSED} from './junit.mjs';

export const ABSENT = 'absent';
export const UNSTABLE = 'unstable';
const UNKNOWN = 'unknown';

export const CULPRIT = 'culprit';
export const ADDED = 'added';
export const NOT_ALONE = 'not-alone';
export const SAME_COMMIT = 'same-commit';
export const UNRESOLVED = 'unresolved';
export const KINDS = [CULPRIT, ADDED, NOT_ALONE, SAME_COMMIT, UNRESOLVED];

// Verdicts that say on which commits the test fails.
export const RESUMABLE = [CULPRIT, ADDED, UNRESOLVED];

// The paths the seeded database is built from: the key of the "Restore seeded database dump" step in
// .github/actions/php-ci-setup/action.yml.
const DATABASE_INPUTS = [
    'database/migrations', 'database/migrations_combatlog', 'database/schema', 'database/seeders', 'database/data',
    'lang', 'app/SeederHelpers', 'config/database.php', 'config/laratrust_seeder.php', '.env.ci.example',
    'docker-compose.ci.yml', '.github/actions/php-ci-setup/action.yml',
];

/**
 * @typedef {{kind: string, to: string, head: string}} Verdict
 *     The test failed on its own on every commit from `to` up to and including `head`, the commit of the night
 *     that was searched. For a culprit, and for the commit that added the test, `to` is that commit.
 */

/**
 * Walks back one commit at a time rather than halving the range: a test that was broken, fixed and broken again
 * would let a bisection end on the first break, whose author already fixed it.
 *
 * @param {{
 *     commits: string[],
 *     starts: Object<string, number>,
 *     known: Object<string, Verdict>,
 *     probe: (sha: string, tests: string[]) => Map<string, string>,
 *     now: () => number,
 *     deadline: number,
 * }} input `commits` is oldest first and ends with the failing one; `starts` holds, per test, the index of the
 *     commit it last passed on; `known` is what an earlier night found, of a kind in RESUMABLE. `probe` returns each
 *     test's outcome.
 * @returns {Object<string, Verdict>}
 */
export function findCulprits({commits, starts, known, probe, now, deadline}) {
    const head = commits.length - 1;
    const verdicts = {};
    const failingFrom = new Map(Object.keys(starts).map(test => [test, head]));
    const open = tests => tests.filter(test => failingFrom.has(test));
    const settle = (test, kind) => {
        verdicts[test] = {kind, to: commits[failingFrom.get(test)], head: commits[head]};
        failingFrom.delete(test);
    };

    // Takes over the commits an earlier night tested, once the ones since then are known to fail as well.
    const failsAt = (test, index) => {
        failingFrom.set(test, index);
        const earlier = known[test];
        if (earlier !== undefined && commits[index] === earlier.head) {
            failingFrom.set(test, commits.indexOf(earlier.to));
            if (earlier.kind !== UNRESOLVED) {
                settle(test, earlier.kind);
            }
        }
    };

    let longestProbe = 0;
    // An empty map when the time is up or the commit cannot be tested: neither says anything about a test.
    const outcomesAt = (index, tests) => {
        const startedAt = now();
        if (tests.length === 0 || startedAt + longestProbe > deadline) {
            return new Map();
        }
        try {
            return probe(commits[index], tests);
        } catch (error) {
            process.stderr.write(`Could not test ${commits[index]}: ${error.message}\n`);

            return new Map();
        } finally {
            longestProbe = Math.max(longestProbe, now() - startedAt);
        }
    };
    // Settles every test whose outcome is not one of the expected ones.
    const expectAt = (index, tests, expected, otherwise = {}) => {
        const outcomes = outcomesAt(index, tests);
        for (const test of tests) {
            const outcome = outcomes.get(test);
            if (!expected.includes(outcome)) {
                settle(test, outcome === UNSTABLE ? NOT_ALONE : (otherwise[outcome] ?? UNRESOLVED));
            }
        }

        return outcomes;
    };

    expectAt(head, open(Object.keys(starts)), [FAILED], {[PASSED]: NOT_ALONE});
    const atStart = new Map();
    for (const start of new Set(open(Object.keys(starts)).map(test => starts[test]))) {
        const tests = open(Object.keys(starts)).filter(test => starts[test] === start);
        expectAt(start, tests, [PASSED, ABSENT], {[FAILED]: SAME_COMMIT}).forEach((outcome, test) => atStart.set(test, outcome));
    }

    open(Object.keys(starts)).forEach(test => failsAt(test, head));

    while (failingFrom.size > 0) {
        const index = Math.max(...failingFrom.values()) - 1;
        const tests = [...failingFrom.keys()].filter(test => failingFrom.get(test) - 1 === index);
        const outcomes = expectAt(index, tests.filter(test => starts[test] !== index), [FAILED, PASSED, ABSENT]);
        const outcomeOf = test => starts[test] === index ? atStart.get(test) : outcomes.get(test);

        const boundary = open(tests).filter(test => outcomeOf(test) !== FAILED);
        open(tests).filter(test => !boundary.includes(test)).forEach(test => failsAt(test, index));

        // Once more on both sides: a test that fails now and then would otherwise put it on a random commit.
        expectAt(index + 1, boundary, [FAILED], {[PASSED]: NOT_ALONE});
        const confirmed = open(boundary);
        confirmed.filter(test => outcomeOf(test) === ABSENT).forEach(test => settle(test, ADDED));
        expectAt(index, open(confirmed), [PASSED], {[FAILED]: NOT_ALONE});
        open(confirmed).forEach(test => settle(test, CULPRIT));
    }

    return verdicts;
}

/**
 * Two runs of the same tests on one commit => one outcome each; a test the runs disagree on is unstable.
 *
 * @param {string[]} tests
 * @param {Map<string, string>[]} runs
 * @returns {Map<string, string>}
 */
export function combineRuns(tests, runs) {
    return new Map(tests.map(test => {
        const outcomes = [...new Set(runs.map(run => run.get(test) ?? UNKNOWN))];

        return [test, outcomes.length === 1 ? outcomes[0] : UNSTABLE];
    }));
}

export function filterPattern(tests) {
    const names = tests.map(test => test.replace(/[^\p{L}\p{N}_:]/gu, '\\$&'));

    return `{^(?:${names.join('|')})(?: with data set .*)?$}su`;
}

/**
 * Tests run in the checkout this script was started from, which moves from commit to commit.
 */
export function commitProbe(rootDir, workDir, allTests, execute = execFileSync) {
    const run = (command, args) => execute(command, args, {cwd: rootDir, stdio: ['ignore', 'inherit', 'inherit']});
    const output = (command, args) => execute(command, args, {cwd: rootDir, encoding: 'utf8', maxBuffer: 64 * 1024 * 1024});
    // Not `migrate:fresh`: it cannot drop the tables of a schema with dots in its name.
    const recreateSchema = (service, schema) => run('docker', [
        'compose', '-f', 'docker-compose.ci.yml', 'exec', '-T', service, 'mysql', '-uroot', '-proot', '-e',
        `DROP DATABASE IF EXISTS \`${schema}\`; `
            + `CREATE DATABASE \`${schema}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; `
            + `GRANT ALL PRIVILEGES ON \`${schema}\`.* TO 'homestead'@'%'`,
    ]);
    const databaseInputs = sha => crypto.createHash('sha1')
        .update(output('git', ['ls-tree', '-r', sha, '--', ...DATABASE_INPUTS])).digest('hex');

    const fileOf = test => testClassToFile(test.split('::')[0]);
    const declares = test => {
        const file = path.join(rootDir, fileOf(test));

        return fs.existsSync(file) && new RegExp(`function\\s+${test.split('::')[1]}\\b`, 'u').test(fs.readFileSync(file, 'utf8'));
    };
    // An inherited test is not in the file of its class, so there its absence shows nothing.
    const declaredInFile = new Set(allTests.filter(declares));
    // A test without an outcome is only known to be absent when its code is; a class whose set-up broke has none either.
    const isAbsent = test => !fs.existsSync(path.join(rootDir, fileOf(test))) || (declaredInFile.has(test) && !declares(test));

    // php-ci-setup seeded the database from the commit this job checked out.
    let seededFrom = databaseInputs('HEAD');

    return (sha, tests) => {
        run('git', ['fetch', '--quiet', '--no-tags', '--depth=1', 'origin', sha]);
        run('git', ['checkout', '--quiet', '--force', '--detach', sha]);
        run('composer', ['install', '--no-interaction', '--prefer-dist', '--optimize-autoloader', '--quiet']);
        fs.copyFileSync(path.join(rootDir, '.env.ci.example'), path.join(rootDir, '.env'));
        run('php', ['artisan', 'key:generate', '--force']);
        fs.appendFileSync(path.join(rootDir, '.env'), '\nAPP_ENV=testing\n');
        for (const cache of ['/tmp/phpunit_cache', '/tmp/phpunit_services.php']) {
            fs.rmSync(cache, {recursive: true, force: true});
        }

        const inputs = databaseInputs(sha);
        if (inputs !== seededFrom) {
            seededFrom = '';
            recreateSchema('db', 'keystone.guru.dev');
            recreateSchema('db-combatlog', 'keystone.guru.combatlog');
            run('php', ['artisan', 'migrate', '--database=migrate', '--force', '--quiet']);
            run('php', ['artisan', 'migrate', '--database=combatlog_migrate', '--path=database/migrations_combatlog',
                '--schema-path=database/schema/combatlog-schema.dump', '--force', '--quiet']);
            run('php', ['artisan', 'db:seed', '--database=migrate', '--force', '--quiet']);
            run('php', ['artisan', 'db:seed', '--class=LaratrustSeeder', '--database=migrate', '--force', '--quiet']);
            seededFrom = inputs;
        }

        const present = tests.filter(test => !isAbsent(test));
        const absent = tests.filter(isAbsent).map(test => [test, ABSENT]);
        if (present.length === 0) {
            return new Map(absent);
        }
        const files = [...new Set(present.map(fileOf))];

        const config = path.join(rootDir, 'phpunit.selected.xml');
        fs.writeFileSync(config, selectedPhpunitConfig(fs.readFileSync(path.join(rootDir, 'phpunit.xml'), 'utf8'), files));

        return new Map([...absent, ...combineRuns(present, [1, 2].map(() => {
            const junit = path.join(workDir, 'culprits-junit.xml');
            fs.rmSync(junit, {force: true});
            try {
                run('php', ['./vendor/bin/phpunit', '--configuration', config, '--filter', filterPattern(present), '--log-junit', junit,
                    '--do-not-fail-on-empty-test-suite']);
            } catch {
                // PHPUnit exits non-zero on a failing test; a run that broke down shows in its log below.
            }

            const xml = fs.existsSync(junit) ? fs.readFileSync(junit, 'utf8') : '';
            if (!isComplete(xml)) {
                throw new Error('PHPUnit did not finish');
            }

            return parseJunit(xml);
        }))]);
    };
}

function main() {
    const options = Object.fromEntries(process.argv.slice(2).join('\n').matchAll(/^--([\w-]+)\n(.*)$/gm).map(match => [match[1], match[2]]));
    const plan = JSON.parse(fs.readFileSync(options.plan, 'utf8'));
    const rootDir = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..', '..');

    const verdicts = findCulprits({
        commits: plan.commits,
        starts: plan.starts,
        known: plan.known,
        probe: commitProbe(rootDir, path.dirname(path.resolve(options.output)), Object.keys(plan.starts)),
        now: Date.now,
        deadline: Date.now() + Number(options.minutes) * 60_000,
    });

    fs.writeFileSync(options.output, JSON.stringify(verdicts));
    process.stdout.write(`${JSON.stringify(verdicts, null, 4)}\n`);
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    main();
}
