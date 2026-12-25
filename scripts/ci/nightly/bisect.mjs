// Names the commit that broke a test the nightly run saw failing, by running only the failing tests on
// commits between the last green nightly run and this one.
//
// Usage: node scripts/ci/nightly/bisect.mjs --plan <plan.json> --output <verdicts.json> --minutes <budget>
import {execFileSync} from 'node:child_process';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
import {selectedPhpunitConfig, testClassToFile} from '../select-php-tests.mjs';
import {FAILED, parseJunit, PASSED} from './junit.mjs';

export const ABSENT = 'absent';
export const UNSTABLE = 'unstable';

export const CULPRIT = 'culprit';
export const NOT_ALONE = 'not-alone';
export const ALREADY_FAILING = 'already-failing';
export const UNRESOLVED = 'unresolved';

// The paths the seeded database is built from: the key of the "Restore seeded database dump" step in
// .github/actions/php-ci-setup/action.yml.
const DATABASE_INPUTS = [
    'database/migrations', 'database/migrations_combatlog', 'database/schema', 'database/seeders', 'database/data',
    'lang', 'app/SeederHelpers', 'config/database.php', 'config/laratrust_seeder.php', '.env.ci.example',
    'docker-compose.ci.yml', '.github/actions/php-ci-setup/action.yml',
];

/**
 * @typedef {{kind: string, sha?: string, from?: string, to?: string}} Verdict
 *     `sha` is the culprit; `from` and `to` are the last commit known to pass and the first known to fail.
 */

/**
 * @param {{
 *     commits: string[],
 *     tests: string[],
 *     probe: (sha: string, tests: string[]) => Map<string, string>,
 *     now: () => number,
 *     deadline: number,
 * }} input `commits` runs from the last green commit up to the failing one. `probe` returns each test's outcome.
 * @returns {Object<string, Verdict>}
 */
export function bisect({commits, tests, probe, now, deadline}) {
    const verdicts = {};
    const ranges = new Map(tests.map(test => [test, {low: 0, high: commits.length - 1}]));
    const settle = (test, verdict) => {
        verdicts[test] = verdict;
        ranges.delete(test);
    };
    const giveUp = test => {
        const {low, high} = ranges.get(test);
        settle(test, {kind: UNRESOLVED, from: commits[low], to: commits[high]});
    };

    let longestProbe = 0;
    // Null when the time is up or the commit cannot be tested: neither says anything about a test.
    const probeWithinBudget = (index, probedTests) => {
        const startedAt = now();
        if (startedAt + longestProbe > deadline) {
            return null;
        }
        try {
            return probe(commits[index], probedTests);
        } catch (error) {
            process.stderr.write(`Could not test ${commits[index]}: ${error.message}\n`);

            return null;
        } finally {
            longestProbe = Math.max(longestProbe, now() - startedAt);
        }
    };

    const atFailing = probeWithinBudget(commits.length - 1, tests);
    for (const test of tests) {
        const outcome = atFailing?.get(test);
        if (outcome === PASSED || outcome === UNSTABLE) {
            settle(test, {kind: NOT_ALONE});
        } else if (outcome !== FAILED) {
            giveUp(test);
        }
    }

    if (ranges.size > 0) {
        const atGreen = probeWithinBudget(0, [...ranges.keys()]);
        for (const test of [...ranges.keys()]) {
            const outcome = atGreen?.get(test);
            if (outcome === FAILED) {
                settle(test, {kind: ALREADY_FAILING});
            } else if (outcome === UNSTABLE) {
                settle(test, {kind: NOT_ALONE});
            } else if (outcome !== PASSED && outcome !== ABSENT) {
                giveUp(test);
            }
        }
    }

    while (ranges.size > 0) {
        for (const [test, {low, high}] of [...ranges]) {
            if (high - low === 1) {
                settle(test, {kind: CULPRIT, sha: commits[high]});
            }
        }
        if (ranges.size === 0) {
            break;
        }

        const [, widest] = [...ranges].sort(([, a], [, b]) => (b.high - b.low) - (a.high - a.low))[0];
        const middle = Math.floor((widest.low + widest.high) / 2);
        const probed = [...ranges].filter(([, {low, high}]) => low < middle && middle < high).map(([test]) => test);
        const outcomes = probeWithinBudget(middle, probed);
        for (const test of probed) {
            const outcome = outcomes?.get(test);
            if (outcome === FAILED) {
                ranges.get(test).high = middle;
            } else if (outcome === PASSED || outcome === ABSENT) {
                ranges.get(test).low = middle;
            } else if (outcome === UNSTABLE) {
                settle(test, {kind: NOT_ALONE});
            } else {
                giveUp(test);
            }
        }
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
        const outcomes = [...new Set(runs.map(run => run.get(test) ?? ABSENT))];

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
export function commitProbe(rootDir, workDir, execute = execFileSync) {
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

        const files = [...new Set(tests.map(test => testClassToFile(test.split('::')[0])))]
            .filter(file => fs.existsSync(path.join(rootDir, file)));
        if (files.length === 0) {
            return new Map(tests.map(test => [test, ABSENT]));
        }

        const config = path.join(rootDir, 'phpunit.selected.xml');
        fs.writeFileSync(config, selectedPhpunitConfig(fs.readFileSync(path.join(rootDir, 'phpunit.xml'), 'utf8'), files));

        return combineRuns(tests, [1, 2].map(() => {
            const junit = path.join(workDir, 'bisect-junit.xml');
            fs.rmSync(junit, {force: true});
            try {
                run('php', ['./vendor/bin/phpunit', '--configuration', config, '--filter', filterPattern(tests), '--log-junit', junit,
                    '--do-not-fail-on-empty-test-suite']);
            } catch {
                // PHPUnit exits non-zero on a failing test; a run that broke down leaves no log, which throws below.
            }

            return parseJunit(fs.readFileSync(junit, 'utf8'));
        }));
    };
}

function main() {
    const options = Object.fromEntries(process.argv.slice(2).join('\n').matchAll(/^--([\w-]+)\n(.*)$/gm).map(match => [match[1], match[2]]));
    const plan = JSON.parse(fs.readFileSync(options.plan, 'utf8'));
    const rootDir = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..', '..');

    const verdicts = bisect({
        commits: plan.commits,
        tests: plan.tests,
        probe: commitProbe(rootDir, path.dirname(path.resolve(options.output))),
        now: Date.now,
        deadline: Date.now() + Number(options.minutes) * 60_000,
    });

    fs.writeFileSync(options.output, JSON.stringify(verdicts));
    process.stdout.write(`${JSON.stringify(verdicts, null, 4)}\n`);
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    main();
}
