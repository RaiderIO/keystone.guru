// Picks the PHPUnit test files a pull request needs from the test impact map that the nightly
// php-coverage run writes (tests/Ci/TestImpactMapExtension.php). Anything the map cannot vouch for
// runs the whole suite; the whole suite also always runs on release tags (release-deploy.yml).
//
// Usage: node scripts/ci/select-php-tests.mjs --changed <file> --map <map.json> [--base <ref>]
//            [--phpunit-config <out.xml>] [--github-output <file>] [--summary <file>]
import {execFileSync} from 'node:child_process';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import {fileURLToPath} from 'node:url';
import {compareProviderBindings, parseProvider} from './provider-bindings.mjs';

export const MAP_VERSION = 2;
export const MAX_MAP_AGE_DAYS = 3;

export const MODE_FULL = 'full';
export const MODE_SELECTED = 'selected';
export const MODE_NONE = 'none';

// Changes every test can observe without executing a covered line: framework boot, the schema and
// seeded data the test database is provisioned from, views (compiled outside the coverage filter), and
// the workflows, composite action and scripts the PHP test jobs run through.
const FULL_SUITE_PATTERNS = [
    /^composer\.(json|lock)$/,
    /^phpunit\.xml$/,
    /^artisan$/,
    /^\.env\.ci\.example$/,
    /^docker-compose\.ci\.yml$/,
    /^\.github\/workflows\/(php-tests|php-coverage|ci-db-warm)\.yml$/,
    /^\.github\/actions\/php-ci-setup\//,
    /^scripts\/ci\//,
    /^bootstrap\//,
    /^config\//,
    /^routes\//,
    /^database\/(?!factories\/)/,
    /^resources\/views\//,
    /^tests\/(TestCase|Bootstrap|Shutdown)\.php$/,
];

// A provider runs in every test, so the map cannot narrow a change to one. A change to its plain interface
// bindings only is narrowed to the tests around the bound classes instead (see selectBindingChanges).
const PROVIDER_PATTERN = /^app\/Providers\//;

// Resolves every binding of the application's own providers, so it joins every selection a provider change makes.
const CONTAINER_BINDINGS_TEST = 'tests/Feature/App/Providers/ContainerBindingsTest.php';

// PHP the coverage run records, so the map knows which tests executed it.
const MAP_BACKED_PATTERN = /^(app|lang|database\/factories|tests)\/.+\.php$/;

// app/ files Laravel discovers by location: a new one is wired in without any changed caller.
const AUTO_DISCOVERED_APP_PATTERNS = [
    /^app\/Console\/Commands\//,
    /^app\/Listeners\//,
    /^app\/Policies\//,
    /^app\/Observers\//,
];

// Files PHPUnit never loads. A test that reads one by path is still selected (see testsMentioning), and
// so is one that walks its directory (see testsWalking). FULL_SUITE_PATTERNS is tested first, so a
// directory listed here covers only what that list leaves over.
const NO_PHP_IMPACT_PATTERNS = [
    /\.md$/,
    /^docs\//,
    /^\.claude\//,
    /^\.(ai|junie)\//,
    /^\.mcp\.json$/,
    /^\.impeccable\//,
    /^\.github\/(workflows|ISSUE_TEMPLATE)\//,
    /^\.github\/(dependabot|FUNDING)\.yml$/,
    /^resources\/assets\//,
    /^scripts\/build\//,
    /^sh\//,
    /^docker-compose\//,
    /^docker-compose(\.worktree)?\.yml$/,
    /^package(-lock)?\.json$/,
    /^vitest\.config\.js$/,
    /^tsconfig(\.[\w-]+)?\.json$/,
    /^\.nvmrc$/,
    /^\.(editorconfig|editorinspections\.xml|editorcodestyle\.xml|gitignore|gitattributes|dockerignore|impeccable)$/,
    /^\.env(\.docker)?\.example$/,
    /^\.php-cs-fixer\.php$/,
    /^rector\.php$/,
    /^phpstan[\w.-]*\.neon$/,
    /^public\/(robots\.txt|favicon\.ico)$/,
    /^refresh_db_seed\.sh$/,
];

// Directories a test walks as a whole: it names the directory, never the files in it. `extensions` are
// the kinds of file the walking tests read there; a change to any other kind selects none of them.
const WALKED_DIRECTORIES = [
    {directory: '.github', extensions: ['php', 'sh', 'yml', 'yaml']},
    {directory: 'app', extensions: ['php', 'sh', 'yml', 'yaml']},
    {directory: 'docker-compose/app', extensions: ['php', 'sh', 'yml', 'yaml']},
    {directory: 'sh', extensions: ['php', 'sh', 'yml', 'yaml']},
];

const TEST_FILE_PATTERN = /^tests\/(Feature|Unit)\/.+Test\.php$/;

// PHPUnit attributes coverage to a test only while its method runs: shared test code also runs in
// setUpBeforeClass, data providers and hooks, so its methods are not trusted with a narrower set.
const ATTRIBUTED_PER_FILE_PATTERN = /^tests\//;

/**
 * @typedef {{
 *     exists: (file: string) => boolean,
 *     testFiles: () => {path: string, content: string}[],
 *     sourceFiles: () => {path: string, content: string}[],
 *     unrecordedFiles: () => {path: string, content: string}[],
 *     baseContent: (file: string) => ?string,
 *     baseBlob: (file: string) => ?string,
 *     changedRanges: (file: string) => ?Array<[number, number]>,
 *     filesChangedSince: (commit: string) => ?string[],
 * }} Repository
 *
 * `unrecordedFiles` are the PHP files the coverage run does not record (views, routes, config);
 * `baseContent` and `baseBlob` are the content and the git blob id of the file before the change;
 * `changedRanges` are the line ranges of that version the change modifies, an insertion between lines n
 * and n+1 being [n, n+1]; `filesChangedSince` lists what changed between a commit and that base, null
 * when it cannot tell.
 *
 * @typedef {{mode: string, reason: string, tests: string[], reasons: Object<string, string[]>}} Selection
 */

/**
 * @param {{changedFiles: string[], map: ?Object, now: Date, repository: Repository}} input
 * @returns {Selection}
 */
export function selectTests({changedFiles, map, now, repository}) {
    const mapProblem = validateMap(map, now);
    if (mapProblem !== null) {
        return full(mapProblem);
    }

    const changedOnMaster = repository.filesChangedSince(map.commit);
    if (changedOnMaster === null) {
        return full(`the test impact map's commit ${map.commit} cannot be compared with this pull request's base`);
    }

    /** @type {Map<string, Set<string>>} */
    const selected = new Map();
    const add = (testFile, reason) => {
        if (!repository.exists(testFile)) {
            return;
        }
        if (!selected.has(testFile)) {
            selected.set(testFile, new Set());
        }
        selected.get(testFile).add(reason);
    };
    const testClassNames = indexes => indexes.map(index => map.testClasses[index]);

    // A reader nothing executed either (an interface extending another) is followed to its own readers.
    const addReaderTests = (unexecutedFile, visited) => {
        for (const reader of filesReferencing(unexecutedFile, repository)) {
            if (visited.has(reader.path)) {
                continue;
            }
            visited.add(reader.path);

            const readerEntry = map.files[reader.path];
            if ((readerEntry?.tests ?? []).length === 0) {
                for (const testFile of testsReferencing(reader.path, repository)) {
                    add(testFile, `references ${reader.path}, which uses ${unexecutedFile}`);
                }
                addReaderTests(reader.path, visited);
                continue;
            }

            for (const testClass of testClassNames(testsExecutingUse(readerEntry, reader, unexecutedFile))) {
                add(testClassToFile(testClass), `executes ${reader.path}, which uses ${unexecutedFile}`);
            }
        }
    };
    // Whoever is handed the interface now gets another class, so its readers count even when the interface
    // itself ran (a constant in it).
    const addBindingTests = ({abstract, concretes}, reason) => {
        const abstractFile = classToAppFile(abstract);
        for (const file of [abstractFile, ...concretes.map(classToAppFile)]) {
            for (const testFile of testsReferencing(file, repository)) {
                add(testFile, `references ${file}, ${reason}`);
            }
            for (const testClass of testClassNames(map.files[file]?.tests ?? [])) {
                add(testClassToFile(testClass), `executes ${file}, ${reason}`);
            }
        }
        addReaderTests(abstractFile, new Set([abstractFile]));
    };
    const mapBackedChanges = [];

    for (const changedFile of [...new Set(changedFiles)].sort()) {
        if (TEST_FILE_PATTERN.test(changedFile)) {
            add(changedFile, `${changedFile} changed`);
            continue;
        }

        if (FULL_SUITE_PATTERNS.some(pattern => pattern.test(changedFile))) {
            return full(`${changedFile} can affect every test`);
        }

        if (PROVIDER_PATTERN.test(changedFile)) {
            const {problem, changes} = selectBindingChanges(changedFile, changedFiles, repository);
            if (problem !== undefined) {
                return full(`${changedFile} ${problem}`);
            }

            add(CONTAINER_BINDINGS_TEST, `resolves the bindings of ${changedFile}`);
            for (const change of changes) {
                addBindingTests(change, `whose binding in ${changedFile} changed`);
                mapBackedChanges.push(...[change.abstract, ...change.concretes].map(classToAppFile));
            }
            for (const testFile of testsReferencing(changedFile, repository)) {
                add(testFile, `references ${changedFile}`);
            }
            for (const testFile of testsWalking(changedFile, repository)) {
                add(testFile, `walks a directory that holds ${changedFile}`);
            }
            continue;
        }

        if (MAP_BACKED_PATTERN.test(changedFile)) {
            mapBackedChanges.push(changedFile);
            const entry = map.files[changedFile];
            if (entry === undefined
                && repository.exists(changedFile)
                && AUTO_DISCOVERED_APP_PATTERNS.some(pattern => pattern.test(changedFile))) {
                return full(`${changedFile} is new in a directory Laravel discovers by location`);
            }

            const executed = entry === undefined ? {tests: [], reason: ''} : testsExecutingChange(entry, changedFile, repository);
            for (const testClass of testClassNames(executed.tests)) {
                add(testClassToFile(testClass), executed.reason);
            }

            // No line of it ran last night: an interface, an enum or a constants holder, or a new file.
            // Its readers did run, so take theirs.
            if ((entry?.tests ?? []).length === 0) {
                addReaderTests(changedFile, new Set([changedFile]));
            }

            for (const testFile of testsReferencing(changedFile, repository)) {
                add(testFile, `references ${changedFile}`);
            }
            for (const testFile of testsWalking(changedFile, repository)) {
                add(testFile, `walks a directory that holds ${changedFile}`);
            }
            continue;
        }

        if (changedFile.startsWith('tests/')) {
            const readers = testsMentioning(changedFile, repository);
            if (readers.length === 0) {
                return full(`no test names ${changedFile}, so whichever reads it cannot be told apart`);
            }
            for (const testFile of readers) {
                add(testFile, `reads ${changedFile}`);
            }
            continue;
        }

        if (NO_PHP_IMPACT_PATTERNS.some(pattern => pattern.test(changedFile))) {
            for (const testFile of testsMentioning(changedFile, repository)) {
                add(testFile, `reads ${changedFile}`);
            }
            for (const testFile of testsWalking(changedFile, repository)) {
                add(testFile, `walks a directory that holds ${changedFile}`);
            }
            continue;
        }

        return full(`${changedFile} is not covered by the test impact map`);
    }

    // The map predates what master merged since: a new test, or a caller that now reaches a changed
    // file, is not in it yet.
    if (mapBackedChanges.length > 0) {
        for (const masterFile of changedOnMaster) {
            if (TEST_FILE_PATTERN.test(masterFile)) {
                add(masterFile, `${masterFile} changed on master since the test impact map was built`);
                continue;
            }

            const source = repository.sourceFiles().find(candidate => candidate.path === masterFile);
            if (source === undefined || !mapBackedChanges.some(changed => fileToClass(changed) !== null && referencesClass(source, changed))) {
                continue;
            }

            // Every test executes a provider: take the tests around the bindings that name a changed class
            const bindings = PROVIDER_PATTERN.test(masterFile) ? bindingsNaming(mapBackedChanges, source) : null;
            for (const binding of bindings ?? []) {
                addBindingTests(binding, `bound in ${masterFile}, which changed on master since the test impact map was built`);
            }
            for (const testClass of bindings === null ? testClassNames(map.files[masterFile]?.tests ?? []) : []) {
                add(testClassToFile(testClass), `executes ${masterFile}, which changed on master since the map and uses a changed file`);
            }
            for (const testFile of testsReferencing(masterFile, repository)) {
                add(testFile, `references ${masterFile}, which changed on master since the map and uses a changed file`);
            }
        }
    }

    const tests = [...selected.keys()].sort();
    const reasons = Object.fromEntries(tests.map(testFile => [testFile, [...selected.get(testFile)].sort()]));

    if (tests.length === 0) {
        return {mode: MODE_NONE, reason: 'no changed file is executed or read by any PHPUnit test', tests, reasons};
    }

    return {
        mode: MODE_SELECTED,
        reason: `${tests.length} test file(s) execute, reference or read the changed files`,
        tests,
        reasons,
    };
}

/**
 * The interfaces a provider change binds, unbinds or binds to another class, or why it needs the whole
 * suite: anything but plain bindings of application interfaces, and an interface that code the map does
 * not follow asks the container for.
 *
 * @returns {{problem?: string, changes?: import('./provider-bindings.mjs').BindingChange[]}}
 */
function selectBindingChanges(provider, changedFiles, repository) {
    const base = repository.baseContent(provider);
    const head = repository.sourceFiles().find(source => source.path === provider)?.content ?? null;
    if (base === null || head === null) {
        return {problem: 'is a new or deleted provider'};
    }
    if (!repository.exists(CONTAINER_BINDINGS_TEST)) {
        return {problem: `changed without ${CONTAINER_BINDINGS_TEST} to resolve its bindings`};
    }

    const comparison = compareProviderBindings(base, head);
    if ('problem' in comparison) {
        return comparison;
    }

    for (const {abstract, concretes} of comparison.changes) {
        for (const boundClass of [abstract, ...concretes]) {
            const file = classToAppFile(boundClass);
            if (file === null || !(repository.exists(file) || changedFiles.includes(file))) {
                return {problem: `binds ${boundClass}, which has no file under app/`};
            }
        }

        const abstractFile = classToAppFile(abstract);
        const abstractContent = repository.sourceFiles().find(source => source.path === abstractFile)?.content
            ?? repository.baseContent(abstractFile) ?? '';
        if (!new RegExp(`^interface\\s+${path.posix.basename(abstractFile, '.php')}\\b`, 'm').test(abstractContent)) {
            return {problem: `binds ${abstract}, which is not an interface`};
        }

        const otherUser = [
            ...repository.sourceFiles().filter(source => PROVIDER_PATTERN.test(source.path) && source.path !== provider),
            ...repository.unrecordedFiles(),
        ].find(source => mentionsClass(source.content, abstract));
        if (otherUser !== undefined) {
            return {problem: `changes the binding of ${abstract}, which ${otherUser.path} uses`};
        }
    }

    return {changes: comparison.changes};
}

/**
 * The plain bindings of a provider that name one of the files; null when one of them is named elsewhere in
 * it, or bound to or from a class outside the application.
 *
 * @returns {?import('./provider-bindings.mjs').BindingChange[]}
 */
function bindingsNaming(files, provider) {
    const parsed = parseProvider(provider.content);
    const classes = files.map(fileToClass);
    if (parsed === null || classes.some(name => parsed.restNames.has(name))) {
        return null;
    }

    const bindings = [...parsed.bindings.values()]
        .filter(({abstract, concrete}) => classes.includes(abstract) || classes.includes(concrete));
    if (bindings.some(({abstract, concrete}) => classToAppFile(abstract) === null || classToAppFile(concrete) === null)) {
        return null;
    }

    return bindings.map(({abstract, concrete}) => ({abstract, concretes: [concrete]}));
}

/**
 * The tests that executed the changed methods when every change lies inside a method of the version
 * the map was built from; otherwise every test that executed the file.
 *
 * @returns {{tests: number[], reason: string}}
 */
export function testsExecutingChange(entry, changedFile, repository) {
    const wholeFile = {tests: entry.tests, reason: `executes ${changedFile}`};
    if (ATTRIBUTED_PER_FILE_PATTERN.test(changedFile) || repository.baseBlob(changedFile) !== entry.blob) {
        return wholeFile;
    }

    const ranges = repository.changedRanges(changedFile);
    if (ranges === null || ranges.length === 0) {
        return wholeFile;
    }

    const tests = new Set();
    const methods = [];
    for (const [start, end] of ranges) {
        const method = entry.functions.find(([methodStart, methodEnd]) => methodStart <= start && end <= methodEnd);
        if (method === undefined) {
            return wholeFile;
        }
        method[2].forEach(test => tests.add(test));
        methods.push(`${method[0]}-${method[1]}`);
    }

    return {
        tests: [...tests],
        reason: `executes the changed method(s) of ${changedFile} (lines ${[...new Set(methods)].join(', ')})`,
    };
}

/**
 * Unified diff hunks (`git diff -U0`) => changed line ranges of the old file.
 */
export function changedRangesFromDiff(diff) {
    const ranges = [];
    for (const match of diff.matchAll(/^@@ -(\d+)(?:,(\d+))? \+\d+(?:,\d+)? @@/gm)) {
        const start = Number(match[1]);
        const count = match[2] === undefined ? 1 : Number(match[2]);
        ranges.push(count === 0 ? [start, start + 1] : [start, start + count - 1]);
    }

    return ranges;
}

/**
 * @returns {?string} Why the map cannot be used, or null when it can
 */
export function validateMap(map, now) {
    if (map === null || typeof map !== 'object' || typeof map.files !== 'object' || map.files === null
        || !Array.isArray(map.testClasses)) {
        return 'no test impact map is available';
    }
    if (map.version !== MAP_VERSION) {
        return `the test impact map has version ${map.version}, expected ${MAP_VERSION}`;
    }

    const generatedAt = Date.parse(map.generatedAt);
    if (Number.isNaN(generatedAt)) {
        return 'the test impact map has no generation date';
    }

    const ageDays = (now.getTime() - generatedAt) / 86_400_000;
    if (ageDays > MAX_MAP_AGE_DAYS) {
        return `the test impact map is ${Math.floor(ageDays)} days old (max ${MAX_MAP_AGE_DAYS})`;
    }

    return null;
}

/**
 * `Tests\Feature\Foo\BarTest` => `tests/Feature/Foo/BarTest.php` (PSR-4, composer.json).
 */
export function testClassToFile(testClass) {
    return `tests/${testClass.replace(/^Tests\\/, '').replaceAll('\\', '/')}.php`;
}

/**
 * `app/Foo/Bar.php` => `App\Foo\Bar`, `tests/Fixtures/Baz.php` => `Tests\Fixtures\Baz` (PSR-4, composer.json);
 * null for a file that declares no class (a translation file).
 */
export function fileToClass(file) {
    const roots = [['app/', 'App\\'], ['tests/', 'Tests\\'], ['database/factories/', 'Database\\Factories\\']];
    for (const [directory, namespace] of roots) {
        if (file.startsWith(directory)) {
            return `${namespace}${file.slice(directory.length).replace(/\.php$/, '').replaceAll('/', '\\')}`;
        }
    }

    return null;
}

/**
 * `App\Foo\Bar` => `app/Foo/Bar.php`; null for a class outside the application.
 */
function classToAppFile(className) {
    return className.startsWith('App\\') ? `app/${className.slice('App\\'.length).replaceAll('\\', '/')}.php` : null;
}

function filesReferencing(changedFile, repository) {
    if (fileToClass(changedFile) === null) {
        return [];
    }

    return repository.sourceFiles()
        .filter(candidate => candidate.path !== changedFile
            // A provider binding an interface runs for every test without exercising the interface
            && !PROVIDER_PATTERN.test(candidate.path)
            && referencesClass(candidate, changedFile));
}

/**
 * The tests that executed the methods of `reader` naming the class in `changedFile`; every test that
 * executed `reader` when it differs from the version the map was built from, or names the class
 * outside a method (a property type, a constant, an attribute).
 *
 * @returns {number[]}
 */
export function testsExecutingUse(entry, reader, changedFile) {
    if (entry === undefined) {
        return [];
    }
    if (ATTRIBUTED_PER_FILE_PATTERN.test(reader.path) || gitBlobHash(reader.content) !== entry.blob) {
        return entry.tests;
    }

    const names = namesOfClass(reader.content, reader.path, changedFile);
    const tests = new Set();
    const lines = reader.content.split('\n');
    for (let index = 0; index < lines.length; index++) {
        const line = lines[index];
        if (/^\s*(use|namespace)\s/.test(line) || !names.some(name => name.test(line))) {
            continue;
        }

        const lineNumber = index + 1;
        const method = entry.functions.find(([start, end]) => start <= lineNumber && lineNumber <= end);
        if (method === undefined) {
            return entry.tests;
        }
        method[2].forEach(test => tests.add(test));
    }

    return [...tests];
}

/**
 * The patterns the class in `changedFile` goes by inside `content`: its fully qualified name, its
 * short name when imported or in the same namespace, and an import alias.
 */
function namesOfClass(content, contentPath, changedFile) {
    const fqcn = fileToClass(changedFile);
    const escapedFqcn = fqcn.replaceAll('\\', '\\\\');
    const shortName = path.posix.basename(changedFile, '.php');
    const names = [new RegExp(`${escapedFqcn}(?![\\w\\\\])`)];

    const importMatch = content.match(new RegExp(`^use\\s+\\\\?${escapedFqcn}(?:\\s+as\\s+(\\w+))?\\s*;`, 'm'));
    if (importMatch !== null) {
        names.push(new RegExp(`\\b${importMatch[1] ?? shortName}\\b`));
    } else if (path.posix.dirname(contentPath) === path.posix.dirname(changedFile)) {
        names.push(new RegExp(`\\b${shortName}\\b`));
    }

    return names;
}

function gitBlobHash(content) {
    const buffer = Buffer.from(content, 'utf8');

    return crypto.createHash('sha1').update(`blob ${buffer.length}\0`).update(buffer).digest('hex');
}

function testsReferencing(changedFile, repository) {
    const fqcn = fileToClass(changedFile);
    if (fqcn === null) {
        return [];
    }

    return repository.testFiles()
        .filter(candidate => mentionsClass(candidate.content, fqcn))
        .map(candidate => candidate.path);
}

/**
 * A fully qualified class name not followed by more of a longer name (`Foo` must not match `FooBar`).
 */
function mentionsClass(content, fqcn) {
    const escaped = fqcn.replaceAll('\\', '\\\\');

    return new RegExp(`${escaped}(?![\\w\\\\])`).test(content);
}

/**
 * A file references a class by its fully qualified name (`use` or inline), or by its short name from
 * within the same namespace, which needs no import.
 */
function referencesClass(candidate, changedFile) {
    if (mentionsClass(candidate.content, fileToClass(changedFile))) {
        return true;
    }
    if (path.posix.dirname(candidate.path) !== path.posix.dirname(changedFile)) {
        return false;
    }

    const shortName = path.posix.basename(changedFile, '.php');

    return new RegExp(`\\b${shortName}\\b`).test(candidate.content);
}

/**
 * Tests that read a file by path name it relative to some base (`resource_path('assets/js/...')`), so
 * match on the last two path segments rather than the repository-relative path.
 */
function testsMentioning(changedFile, repository) {
    const tail = changedFile.split('/').slice(-2).join('/');

    return repository.testFiles()
        .filter(candidate => candidate.content.includes(tail))
        .map(candidate => candidate.path);
}

/**
 * Tests that name, as a string of its own, a walked directory the changed file lies in, when it is of a
 * kind they read there.
 */
function testsWalking(changedFile, repository) {
    const extension = path.posix.extname(changedFile).slice(1);
    const walked = WALKED_DIRECTORIES.find(({directory, extensions}) => changedFile.startsWith(`${directory}/`) && extensions.includes(extension));
    if (walked === undefined) {
        return [];
    }

    return repository.testFiles()
        .filter(candidate => [`'${walked.directory}'`, `"${walked.directory}"`].some(literal => candidate.content.includes(literal)))
        .map(candidate => candidate.path);
}

function full(reason) {
    return {mode: MODE_FULL, reason, tests: [], reasons: {}};
}

/**
 * Rewrites phpunit.xml's test suites into a single suite of the selected files, leaving every other
 * setting (bootstrap, env, source) as it is.
 */
export function selectedPhpunitConfig(phpunitXml, tests) {
    const files = tests.map(testFile => `            <file>./${testFile}</file>`).join('\n');
    const testsuites = `<testsuites>\n        <testsuite name="Selected">\n${files}\n        </testsuite>\n    </testsuites>`;
    const replaced = phpunitXml.replace(/<testsuites>[\s\S]*?<\/testsuites>/, testsuites);
    if (replaced === phpunitXml) {
        throw new Error('phpunit.xml has no <testsuites> element to replace');
    }

    return replaced;
}

export function summaryMarkdown(selection) {
    const lines = [
        '### PHPUnit test selection',
        '',
        `**Mode: ${selection.mode}** - ${selection.reason}`,
    ];
    if (selection.mode === MODE_SELECTED) {
        lines.push('', '<details><summary>Selected test files</summary>', '');
        for (const testFile of selection.tests) {
            lines.push(`- \`${testFile}\` - ${selection.reasons[testFile].join('; ')}`);
        }
        lines.push('', '</details>');
    }

    return `${lines.join('\n')}\n`;
}

function fileRepository(rootDir, base) {
    const cache = new Map();
    const phpFilesUnder = directory => {
        if (!cache.has(directory)) {
            const files = fs.readdirSync(path.join(rootDir, directory), {recursive: true})
                .filter(file => file.endsWith('.php'))
                .map(file => {
                    const relative = path.posix.join(directory, file.split(path.sep).join('/'));

                    return {path: relative, content: fs.readFileSync(path.join(rootDir, relative), 'utf8')};
                });
            cache.set(directory, files);
        }

        return cache.get(directory);
    };
    const git = args => execFileSync('git', args, {cwd: rootDir, encoding: 'utf8', stdio: ['ignore', 'pipe', 'ignore']});

    return {
        exists: file => fs.existsSync(path.join(rootDir, file)),
        testFiles: () => phpFilesUnder('tests').filter(file => TEST_FILE_PATTERN.test(file.path)),
        sourceFiles: () => [
            ...phpFilesUnder('app'),
            ...phpFilesUnder('database/factories'),
            ...phpFilesUnder('tests').filter(file => !TEST_FILE_PATTERN.test(file.path)),
        ],
        unrecordedFiles: () => ['bootstrap', 'config', 'database', 'resources/views', 'routes'].flatMap(phpFilesUnder)
            .filter(file => !MAP_BACKED_PATTERN.test(file.path)),
        baseContent: file => {
            try {
                return git(['show', `${base}:${file}`]);
            } catch {
                return null;
            }
        },
        baseBlob: file => {
            try {
                return git(['rev-parse', `${base}:${file}`]).trim();
            } catch {
                return null;
            }
        },
        changedRanges: file => {
            try {
                return changedRangesFromDiff(git(['diff', '-U0', '--no-renames', base, 'HEAD', '--', file]));
            } catch {
                return null;
            }
        },
        filesChangedSince: commit => {
            const diff = () => git(['diff', '--name-only', '--no-renames', commit, base]).split('\n').filter(Boolean);
            try {
                return diff();
            } catch {
                // The checkout is shallow: the map's commit has to be fetched before it can be diffed.
            }
            try {
                git(['fetch', '--quiet', '--no-tags', '--depth=1', 'origin', commit]);

                return diff();
            } catch {
                return null;
            }
        },
    };
}

function readMap(mapFile) {
    try {
        return JSON.parse(fs.readFileSync(mapFile, 'utf8'));
    } catch {
        return null;
    }
}

function parseArguments(argv) {
    const options = {};
    for (let i = 0; i < argv.length; i += 2) {
        options[argv[i].replace(/^--/, '')] = argv[i + 1];
    }

    return options;
}

function main() {
    const rootDir = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..');
    const options = parseArguments(process.argv.slice(2));

    const changedFiles = fs.readFileSync(options.changed, 'utf8').split('\n').map(line => line.trim()).filter(Boolean);
    const selection = selectTests({
        changedFiles,
        map: readMap(options.map),
        now: new Date(),
        repository: fileRepository(rootDir, options.base ?? 'HEAD^1'),
    });

    if (selection.mode === MODE_SELECTED && options['phpunit-config']) {
        const phpunitXml = fs.readFileSync(path.join(rootDir, 'phpunit.xml'), 'utf8');
        fs.writeFileSync(options['phpunit-config'], selectedPhpunitConfig(phpunitXml, selection.tests));
    }
    if (options['github-output']) {
        fs.appendFileSync(options['github-output'], `mode=${selection.mode}\n`);
    }
    if (options.summary) {
        fs.appendFileSync(options.summary, summaryMarkdown(selection));
    }

    process.stdout.write(`${selection.mode}: ${selection.reason}\n`);
    for (const testFile of selection.tests) {
        process.stdout.write(`  ${testFile}\n`);
    }
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    main();
}
