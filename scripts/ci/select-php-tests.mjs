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

export const MAP_VERSION = 3;
// Lists no rendered views, so it answers for every change but one to a view.
export const MAP_VERSION_WITHOUT_VIEWS = 2;
export const MAX_MAP_AGE_DAYS = 3;

export const MODE_FULL = 'full';
export const MODE_SELECTED = 'selected';
export const MODE_NONE = 'none';

// Changes every test can observe without executing a covered line: framework boot, the schema and
// seeded data the test database is provisioned from, and the workflows, composite action and scripts the
// PHP test jobs run through. VIEW_PATTERN is tested first, so `resources/views/` covers what is no template.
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
    /^app\/Providers\//,
    /^tests\/(TestCase|Bootstrap|Shutdown)\.php$/,
];

// PHP the coverage run records, so the map knows which tests executed it.
const MAP_BACKED_PATTERN = /^(app|lang|database\/factories|tests)\/.+\.php$/;

// Templates, for which the map lists the tests that created them (tests/Ci/RecordingViewFactory.php).
const VIEW_PATTERN = /^resources\/views\/.+\.blade\.php$/;

// A test that names one of these reads templates without creating them as a view.
const VIEW_DIRECTORY_READ_PATTERN = /view\.(paths|finder)|getFinder\(\)|view:cache/;

// PHPUnit loads no extension in the child process such a test runs in, so its views are not recorded.
const SEPARATE_PROCESS_PATTERN = /\bRun(Tests|Class)?InSeparateProcess(es)?\b/;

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
 *     viewFiles: () => {path: string, content: string}[],
 *     baseBlob: (file: string) => ?string,
 *     changedRanges: (file: string) => ?Array<[number, number]>,
 *     filesChangedSince: (commit: string) => ?string[],
 *     contentAt: (commit: string, file: string) => ?string,
 * }} Repository
 *
 * `baseBlob` is the git blob id of the file before the change; `changedRanges` are the line ranges of
 * that version the change modifies, an insertion between lines n and n+1 being [n, n+1];
 * `filesChangedSince` lists what changed between a commit and that base, null when it cannot tell.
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
    const renderingTests = view => testClassNames(map.views?.[view] ?? []).map(testClassToFile).filter(repository.exists);

    const mapBackedChanges = [];
    // Changed views, and views that name a changed class.
    const affectedViews = [];
    /** @type {?string} */
    let unrenderedReader = null;

    // Coverage records no line for a constant or an enum case a view uses, so the views are searched.
    const addViewReaderTests = file => {
        for (const view of viewsUsing(file, repository)) {
            const testFiles = renderingTests(view.path);
            if (testFiles.length === 0) {
                unrenderedReader ??= `no test renders ${view.path}, which uses ${file}`;
            }
            affectedViews.push(view.path);
            for (const testFile of testFiles) {
                add(testFile, `renders ${view.path}, which uses ${file}`);
            }
        }
    };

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
                addViewReaderTests(reader.path);
                addReaderTests(reader.path, visited);
                continue;
            }

            for (const testClass of testClassNames(testsExecutingUse(readerEntry, reader, unexecutedFile))) {
                add(testClassToFile(testClass), `executes ${reader.path}, which uses ${unexecutedFile}`);
            }
        }
    };

    for (const changedFile of [...new Set(changedFiles)].sort()) {
        if (TEST_FILE_PATTERN.test(changedFile)) {
            add(changedFile, `${changedFile} changed`);
            continue;
        }

        if (VIEW_PATTERN.test(changedFile)) {
            if (map.version === MAP_VERSION_WITHOUT_VIEWS) {
                return full(`the test impact map predates the recording of rendered views, and ${changedFile} changed`);
            }
            // A lookup that found nothing, or another file, is not in the map: `view()->first()`, an error
            // page, an override of a package's view.
            if (!repository.exists(changedFile) || repository.baseBlob(changedFile) === null) {
                return full(`${changedFile} is new or deleted, which can change what any view name resolves to`);
            }

            const testFiles = renderingTests(changedFile);
            if (testFiles.length === 0) {
                return full(`no test renders ${changedFile}`);
            }

            affectedViews.push(changedFile);
            for (const testFile of testFiles) {
                add(testFile, `renders ${changedFile}`);
            }
            const readsView = viewReaderPredicate(changedFile);
            for (const testFile of repository.testFiles().filter(readsView)) {
                add(testFile.path, `reads ${changedFile} or a directory that holds it`);
            }
            for (const reader of repository.sourceFiles().filter(readsView)) {
                for (const testClass of testClassNames(map.files[reader.path]?.tests ?? [])) {
                    add(testClassToFile(testClass), `executes ${reader.path}, which reads ${changedFile} or a directory that holds it`);
                }
            }
            for (const testFile of repository.testFiles().filter(({content}) => SEPARATE_PROCESS_PATTERN.test(content))) {
                add(testFile.path, 'runs in a separate process, where rendered views are not recorded');
            }
            continue;
        }

        if (FULL_SUITE_PATTERNS.some(pattern => pattern.test(changedFile))) {
            return full(`${changedFile} can affect every test`);
        }

        if (MAP_BACKED_PATTERN.test(changedFile)) {
            mapBackedChanges.push(changedFile);
            const entry = map.files[changedFile];
            if (entry === undefined
                && repository.exists(changedFile)
                && AUTO_DISCOVERED_APP_PATTERNS.some(pattern => pattern.test(changedFile))) {
                return full(`${changedFile} is new in a directory Laravel discovers by location`);
            }

            const executed = entry === undefined ? {tests: [], reason: '', insideMethods: false} : testsExecutingChange(entry, changedFile, repository);
            for (const testClass of testClassNames(executed.tests)) {
                add(testClassToFile(testClass), executed.reason);
            }

            // No line of it ran last night: an interface, an enum or a constants holder, or a new file.
            // Its readers did run, so take theirs.
            if ((entry?.tests ?? []).length === 0) {
                addReaderTests(changedFile, new Set([changedFile]));
            }
            if (!executed.insideMethods) {
                addViewReaderTests(changedFile);
            }
            if (unrenderedReader !== null) {
                return full(unrenderedReader);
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
    if (mapBackedChanges.length > 0 || affectedViews.length > 0) {
        const leadsToAffectedView = affectedViewPredicate(affectedViews, map.commit, repository);
        for (const masterFile of changedOnMaster) {
            if (TEST_FILE_PATTERN.test(masterFile)) {
                add(masterFile, `${masterFile} changed on master since the test impact map was built`);
                continue;
            }

            const renderer = [...repository.sourceFiles(), ...repository.viewFiles()].find(candidate => candidate.path === masterFile);
            if (renderer !== undefined
                && !NOT_A_READER_PATTERN.test(masterFile)
                && leadsToAffectedView(renderer)) {
                const executing = (map.files[masterFile]?.tests ?? []).concat(map.views[masterFile] ?? []);
                const users = masterFile.startsWith('tests/') ? testsReferencing(masterFile, repository) : [];
                if (executing.length === 0 && users.length === 0) {
                    return full(`${masterFile} leads to an affected view and is not in the test impact map yet`);
                }
                for (const testFile of users) {
                    add(testFile, `references ${masterFile}, which changed on master since the map and leads to an affected view`);
                }
                for (const testClass of testClassNames(executing)) {
                    add(testClassToFile(testClass), `executes ${masterFile}, which changed on master since the map and leads to an affected view`);
                }
            }

            const source = repository.sourceFiles().find(candidate => candidate.path === masterFile);
            if (source === undefined || !mapBackedChanges.some(changed => fileToClass(changed) !== null && referencesClass(source, changed))) {
                continue;
            }
            for (const testClass of testClassNames(map.files[masterFile]?.tests ?? [])) {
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
 * The tests that executed the changed methods when every change lies inside a method of the version
 * the map was built from; otherwise every test that executed the file.
 *
 * @returns {{tests: number[], reason: string, insideMethods: boolean}}
 */
export function testsExecutingChange(entry, changedFile, repository) {
    const wholeFile = {tests: entry.tests, reason: `executes ${changedFile}`, insideMethods: false};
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
        insideMethods: true,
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
    if (map.version !== MAP_VERSION && map.version !== MAP_VERSION_WITHOUT_VIEWS) {
        return `the test impact map has version ${map.version}, expected ${MAP_VERSION}`;
    }
    if (map.version === MAP_VERSION && (typeof map.views !== 'object' || map.views === null)) {
        return 'the test impact map has no views';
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

// A provider binding an interface runs for every test without exercising the interface.
const NOT_A_READER_PATTERN = /^app\/Providers\//;

function filesReferencing(changedFile, repository) {
    if (fileToClass(changedFile) === null) {
        return [];
    }

    return repository.sourceFiles()
        .filter(candidate => candidate.path !== changedFile
            && !NOT_A_READER_PATTERN.test(candidate.path)
            && referencesClass(candidate, changedFile));
}

/**
 * The views that use the class in a changed app/ file. An import or a docblock alone is no use: most
 * views document their variables with the models they get.
 */
function viewsUsing(changedFile, repository) {
    if (!changedFile.startsWith('app/')) {
        return [];
    }

    const shortName = path.posix.basename(changedFile, '.php');

    return repository.viewFiles().filter(({content}) => content.includes(shortName)).filter(({path: viewPath, content}) => {
        const code = content.replace(/\/\*\*[\s\S]*?\*\/|^\s*use\s[^;]*;/gm, '');

        return namesOfClass(content, viewPath, changedFile).some(name => name.test(code));
    });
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

    const importMatch = content.match(new RegExp(`^\\s*use\\s+\\\\?${escapedFqcn}(?:\\s+as\\s+(\\w+))?\\s*;`, 'm'));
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

/**
 * Whether a file reads the view without creating it as one: it names its last two path segments (see
 * testsMentioning), a directory it lies in, or the start of its path completed at runtime
 * (`resource_path(sprintf('views/common/%s', ...))`), or it asks for the view directories some other way.
 *
 * @returns {(candidate: {content: string}) => boolean}
 */
function viewReaderPredicate(changedView) {
    const tail = changedView.split('/').slice(-2).join('/');
    const pathInViews = changedView.slice('resources/views'.length);
    const viewPathPattern = /(?:resources\/|resource_path\(\s*(?:sprintf\(\s*)?['"]\/?)views((?:\/[^'"%{$]*)?)(['"]\s*\.|['"%{$])/g;
    const namesPath = content => [...content.matchAll(viewPathPattern)].some(([, start, end]) => pathInViews.startsWith(
        /^['"]$/.test(end) ? `${start.replace(/\/$/, '')}/` : start,
    ));

    return ({content}) => content.includes(tail)
        || /['"/]resources\/?['"]|resource_path\(\s*\)/.test(content)
        || namesPath(content)
        || VIEW_DIRECTORY_READ_PATTERN.test(content);
}

/**
 * Whether a file changed since the map's commit names one of the views, or started to name a view that
 * leads to one of them through the views it includes. An older name of that kind does not count: a layout
 * leads to almost every partial, and the map holds what those tests render.
 *
 * @returns {(candidate: {path: string, content: string}) => boolean}
 */
function affectedViewPredicate(affectedViews, mapCommit, repository) {
    const reached = new Set(affectedViews);
    const direct = [...reached].map(viewNamePattern);
    const indirect = [];
    for (const view of reached) {
        const pattern = viewNamePattern(view);
        if (!affectedViews.includes(view)) {
            indirect.push(pattern);
        }
        for (const candidate of repository.viewFiles()) {
            if (!reached.has(candidate.path) && pattern.test(candidate.content)) {
                reached.add(candidate.path);
            }
        }
    }

    return ({path: file, content}) => {
        if (direct.some(pattern => pattern.test(content))) {
            return true;
        }
        const named = indirect.filter(pattern => pattern.test(content));
        if (named.length === 0) {
            return false;
        }
        const contentInMap = repository.contentAt(mapCommit, file) ?? '';

        return named.some(pattern => !pattern.test(contentInMap));
    };
}

/**
 * Matches content that names the view (`common.general.modal`, `mail::button`, `<x-card>`), or its directory
 * as the start of a name completed at runtime (`common.general.%s`).
 */
function viewNamePattern(view) {
    const segments = view.replace(/^resources\/views\//, '').replace(/\.blade\.php$/, '').split('/');
    const name = segments.pop();
    const separators = '[./]';
    const directory = segments.map(segment => `${escapeRegExp(segment)}${separators}`).join('');
    const patterns = [`(?<![\\w-])${directory}(?:${escapeRegExp(name)}(?![\\w-])${directory === '' ? '' : `|['"%{$]`})`];
    if (segments[0] === 'vendor' && segments.length > 1) {
        patterns.push(`${escapeRegExp(segments[1])}::`);
    }
    if (segments[0] === 'components') {
        patterns.push(`<x-(?:${escapeRegExp([...segments.slice(1), name].join('.').replace(/\.index$/, ''))}(?![\\w-])|dynamic-component)`);
    }

    return new RegExp(patterns.join('|'));
}

function escapeRegExp(text) {
    return text.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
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
        viewFiles: () => phpFilesUnder('resources/views'),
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
        contentAt: (commit, file) => {
            try {
                return git(['show', `${commit}:${file}`]);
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
