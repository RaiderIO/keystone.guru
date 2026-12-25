// @vitest-environment node
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import {describe, expect, it} from 'vitest';
import {
    changedRangesFromDiff,
    fileToClass,
    MODE_FULL,
    MODE_NONE,
    MODE_SELECTED,
    selectedPhpunitConfig,
    selectTests,
    summaryMarkdown,
    testClassToFile,
} from './select-php-tests.mjs';

const rootDir = path.resolve(import.meta.dirname, '..', '..');
const blobOf = content => crypto.createHash('sha1').update(`blob ${Buffer.byteLength(content)}\0`).update(content).digest('hex');
const NOW = new Date('2026-12-03T12:00:00Z');
const BLOB = 'b3d9bbc7f3711e882119cd6b3af051245d859d04';

const ROUTE_SERVICE = 'app/Service/DungeonRoute/DungeonRouteService.php';
const ROUTE_SERVICE_TEST = 'tests/Feature/Service/DungeonRoute/DungeonRouteServiceTest.php';
const ROUTE_CONTROLLER_TEST = 'tests/Feature/Controller/DungeonRouteControllerTest.php';
const PARSER_TEST = 'tests/Feature/Service/CombatLog/CombatLogParserTest.php';

/**
 * @param {Object<string, {tests: string[], functions?: Array<[number, number, string[]]>, blob?: string}>} files Test files instead of indexes
 * @param {string} generatedAt
 * @param {Object<string, string[]>} views Test files instead of indexes
 */
function makeMap(files, generatedAt = '2026-12-03T03:00:00+00:00', views = {}) {
    const testClasses = [...new Set([
        ...Object.values(files).flatMap(entry => [
            ...entry.tests,
            ...(entry.functions ?? []).flatMap(fn => fn[2]),
        ]),
        ...Object.values(views).flat(),
    ])].sort().map(fileToClass);
    const index = testFile => testClasses.indexOf(fileToClass(testFile));

    return {
        version: 3,
        commit: 'abc',
        generatedAt,
        testClasses,
        files: Object.fromEntries(Object.entries(files).map(([file, entry]) => [file, {
            blob: entry.blob ?? BLOB,
            tests: entry.tests.map(index),
            functions: (entry.functions ?? []).map(([start, end, tests]) => [start, end, tests.map(index)]),
        }])),
        views: Object.fromEntries(Object.entries(views).map(([view, tests]) => [view, tests.map(index)])),
    };
}

function makeRepository({tests = {}, source = {}, views = {}, blobs = {}, ranges = {}, changedOnMaster = [], contentInMap = {}} = {}) {
    const existing = new Set([...Object.keys(tests), ...Object.keys(source), ...Object.keys(views)]);

    return {
        exists: file => existing.has(file),
        testFiles: () => Object.entries(tests).map(([file, content]) => ({path: file, content})),
        sourceFiles: () => Object.entries(source).map(([file, content]) => ({path: file, content})),
        viewFiles: () => Object.entries(views).map(([file, content]) => ({path: file, content})),
        baseBlob: file => file in blobs ? blobs[file] : BLOB,
        changedRanges: file => ranges[file] ?? null,
        filesChangedSince: () => changedOnMaster,
        contentAt: (commit, file) => commit === 'abc' ? contentInMap[file] ?? null : null,
    };
}

describe('selectTests', () => {
    it('selectTests_givenAppFileInMap_returnsOnlyTheTestsThatExecuteIt', () => {
        // Arrange
        const parser = 'app/Service/CombatLog/CombatLogParser.php';
        const repository = makeRepository({
            tests: {[ROUTE_SERVICE_TEST]: '', [PARSER_TEST]: ''},
            source: {[ROUTE_SERVICE]: '', [parser]: 'use App\\Service\\DungeonRoute\\DungeonRouteService;'},
        });
        const map = makeMap({
            [ROUTE_SERVICE]: {tests: [ROUTE_SERVICE_TEST]},
            [parser]: {tests: [PARSER_TEST]},
        });

        // Act
        const selection = selectTests({changedFiles: [ROUTE_SERVICE], map, now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_SELECTED);
        expect(selection.tests).toEqual([ROUTE_SERVICE_TEST]);
        expect(selection.reasons[ROUTE_SERVICE_TEST]).toEqual([`executes ${ROUTE_SERVICE}`]);
    });

    it('selectTests_givenChangeInsideOneMethod_returnsOnlyTheTestsThatExecuteThatMethod', () => {
        // Arrange
        const repository = makeRepository({
            tests: {[ROUTE_SERVICE_TEST]: '', [ROUTE_CONTROLLER_TEST]: ''},
            source: {[ROUTE_SERVICE]: ''},
            ranges: {[ROUTE_SERVICE]: [[12, 13], [30, 31]]},
        });
        const map = makeMap({
            [ROUTE_SERVICE]: {
                tests: [ROUTE_SERVICE_TEST, ROUTE_CONTROLLER_TEST],
                functions: [[5, 8, [ROUTE_CONTROLLER_TEST]], [10, 20, [ROUTE_SERVICE_TEST]], [25, 40, [ROUTE_SERVICE_TEST]]],
            },
        });

        // Act
        const selection = selectTests({changedFiles: [ROUTE_SERVICE], map, now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_SELECTED);
        expect(selection.tests).toEqual([ROUTE_SERVICE_TEST]);
        expect(selection.reasons[ROUTE_SERVICE_TEST]).toEqual([`executes the changed method(s) of ${ROUTE_SERVICE} (lines 10-20, 25-40)`]);
    });

    it.each([
        ['a change outside every method', {ranges: [[2, 3]]}],
        ['a change spanning two methods', {ranges: [[18, 26]]}],
        ['an insertion right after a method', {ranges: [[20, 21]]}],
        ['the file changed since the map was built', {ranges: [[12, 13]], blob: 'f'.repeat(40)}],
        ['no diff for the file', {ranges: null}],
    ])('selectTests_given_%s_returnsEveryTestThatExecutesTheFile', (_, {ranges, blob}) => {
        // Arrange
        const repository = makeRepository({
            tests: {[ROUTE_SERVICE_TEST]: '', [ROUTE_CONTROLLER_TEST]: ''},
            source: {[ROUTE_SERVICE]: ''},
            ranges: ranges === null ? {} : {[ROUTE_SERVICE]: ranges},
            blobs: blob === undefined ? {} : {[ROUTE_SERVICE]: blob},
        });
        const map = makeMap({
            [ROUTE_SERVICE]: {
                tests: [ROUTE_SERVICE_TEST, ROUTE_CONTROLLER_TEST],
                functions: [[5, 8, [ROUTE_CONTROLLER_TEST]], [10, 20, [ROUTE_SERVICE_TEST]], [25, 40, [ROUTE_SERVICE_TEST]]],
            },
        });

        // Act
        const selection = selectTests({changedFiles: [ROUTE_SERVICE], map, now: NOW, repository});

        // Assert
        expect(selection.tests).toEqual([ROUTE_CONTROLLER_TEST, ROUTE_SERVICE_TEST]);
    });

    it('selectTests_givenChangeInsideAMethodOfSharedTestCode_returnsEveryTestThatExecutesTheFile', () => {
        // Arrange
        const testCase = 'tests/Feature/Mcp/McpTestCase.php';
        const repository = makeRepository({
            tests: {[ROUTE_SERVICE_TEST]: '', [ROUTE_CONTROLLER_TEST]: ''},
            source: {[testCase]: ''},
            ranges: {[testCase]: [[12, 13]]},
        });
        const map = makeMap({
            [testCase]: {tests: [ROUTE_SERVICE_TEST, ROUTE_CONTROLLER_TEST], functions: [[10, 20, [ROUTE_SERVICE_TEST]]]},
        });

        // Act
        const selection = selectTests({changedFiles: [testCase], map, now: NOW, repository});

        // Assert
        expect(selection.tests).toEqual([ROUTE_CONTROLLER_TEST, ROUTE_SERVICE_TEST]);
    });

    it('selectTests_givenSharedTestCodeNamingAnUnexecutedClassInsideAMethod_returnsEveryTestOfThatCode', () => {
        // Arrange
        const model = 'app/Models/Patreon/PatreonBenefit.php';
        const trait = 'tests/Traits/DetectsLeakedRows.php';
        const traitContent = ['<?php', 'use App\\Models\\Patreon\\PatreonBenefit;', 'trait DetectsLeakedRows', '{', '    function a() {', '        PatreonBenefit::class;', '    }', '}'].join('\n');
        const repository = makeRepository({
            tests: {[ROUTE_SERVICE_TEST]: '', [ROUTE_CONTROLLER_TEST]: ''},
            source: {[model]: '', [trait]: traitContent},
        });
        const map = makeMap({
            [model]: {tests: []},
            [trait]: {tests: [ROUTE_SERVICE_TEST, ROUTE_CONTROLLER_TEST], functions: [[5, 7, [ROUTE_SERVICE_TEST]]], blob: blobOf(traitContent)},
        });

        // Act
        const selection = selectTests({changedFiles: [model], map, now: NOW, repository});

        // Assert
        expect(selection.tests).toEqual([ROUTE_CONTROLLER_TEST, ROUTE_SERVICE_TEST]);
    });

    it('selectTests_givenChangedMethodNoTestExecutes_returnsNone', () => {
        // Arrange
        const repository = makeRepository({
            tests: {[ROUTE_SERVICE_TEST]: ''},
            source: {[ROUTE_SERVICE]: ''},
            ranges: {[ROUTE_SERVICE]: [[26, 27]]},
        });
        const map = makeMap({[ROUTE_SERVICE]: {tests: [ROUTE_SERVICE_TEST], functions: [[10, 20, [ROUTE_SERVICE_TEST]], [25, 40, []]]}});

        // Act
        const selection = selectTests({changedFiles: [ROUTE_SERVICE], map, now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_NONE);
    });

    it('selectTests_givenChangedTestFile_returnsThatTestFile', () => {
        // Arrange
        const repository = makeRepository({tests: {[PARSER_TEST]: ''}});

        // Act
        const selection = selectTests({changedFiles: [PARSER_TEST], map: makeMap({}), now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_SELECTED);
        expect(selection.tests).toEqual([PARSER_TEST]);
    });

    it('selectTests_givenDeletedTestFile_returnsNone', () => {
        // Arrange
        const repository = makeRepository();

        // Act
        const selection = selectTests({changedFiles: [PARSER_TEST], map: makeMap({}), now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_NONE);
        expect(selection.tests).toEqual([]);
    });

    it('selectTests_givenMappedTestClassWhoseFileIsGone_returnsOnlyExistingFiles', () => {
        // Arrange
        const removedTest = 'tests/Feature/Service/DungeonRoute/RemovedTest.php';
        const repository = makeRepository({tests: {[ROUTE_SERVICE_TEST]: ''}, source: {[ROUTE_SERVICE]: ''}});
        const map = makeMap({[ROUTE_SERVICE]: {tests: [ROUTE_SERVICE_TEST, removedTest]}});

        // Act
        const selection = selectTests({changedFiles: [ROUTE_SERVICE], map, now: NOW, repository});

        // Assert
        expect(selection.tests).toEqual([ROUTE_SERVICE_TEST]);
    });

    it.each([
        ['composer.lock'],
        ['phpunit.xml'],
        ['config/app.php'],
        ['routes/web.php'],
        ['database/migrations/2026_12_03_000000_add_column.php'],
        ['database/seeders/dungeondata/khaz_algar/the_rookery/npcs.json'],
        ['database/data/spell_description/import_state.json'],
        ['resources/views/vendor/l5-swagger/.gitkeep'],
        ['resources/views/common/layout/footer.php'],
        ['app/Providers/AppServiceProvider.php'],
        ['.github/workflows/php-tests.yml'],
        ['.github/workflows/php-coverage.yml'],
        ['.github/workflows/ci-db-warm.yml'],
        ['.github/actions/php-ci-setup/action.yml'],
        ['scripts/ci/select-php-tests.mjs'],
        ['scripts/ci/compose-up.sh'],
        ['bootstrap/app.php'],
        ['tests/TestCase.php'],
        ['tests/Shutdown.php'],
    ])('selectTests_givenGlobalFile_%s_returnsFull', changedFile => {
        // Arrange
        const repository = makeRepository({tests: {[ROUTE_SERVICE_TEST]: ''}, source: {[ROUTE_SERVICE]: ''}});
        const map = makeMap({[ROUTE_SERVICE]: {tests: [ROUTE_SERVICE_TEST]}});

        // Act
        const selection = selectTests({changedFiles: [ROUTE_SERVICE, changedFile], map, now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_FULL);
        expect(selection.reason).toBe(`${changedFile} can affect every test`);
    });

    it.each([
        ['a translation file', 'lang/en_US/controller.php'],
        ['a factory', 'database/factories/DungeonRoute/DungeonRouteFactory.php'],
        ['shared test code', 'tests/Feature/Mcp/McpTestCase.php'],
    ])('selectTests_givenMappedNonAppFile_%s_returnsTheTestsThatExecuteIt', (_, changedFile) => {
        // Arrange
        const repository = makeRepository({tests: {[ROUTE_SERVICE_TEST]: '', [PARSER_TEST]: ''}, source: {[changedFile]: ''}});
        const map = makeMap({[changedFile]: {tests: [ROUTE_SERVICE_TEST]}});

        // Act
        const selection = selectTests({changedFiles: [changedFile], map, now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_SELECTED);
        expect(selection.tests).toEqual([ROUTE_SERVICE_TEST]);
    });

    describe('views', () => {
        const page = 'resources/views/dungeonroute/edit.blade.php';
        const modal = 'resources/views/common/general/modal.blade.php';
        const pageTest = 'tests/Feature/Controller/DungeonRouteEditControllerTest.php';
        const otherPageTest = 'tests/Feature/Controller/ProfileControllerTest.php';
        const select = ({changedFiles = [modal], tests = {}, source = {}, views = {}, mapFiles = {}, mapViews = {[modal]: [pageTest]}, blobs, changedOnMaster, contentInMap}) => selectTests({
            changedFiles,
            map: makeMap(mapFiles, undefined, mapViews),
            now: NOW,
            repository: makeRepository({
                tests: {[pageTest]: '', [otherPageTest]: '', [PARSER_TEST]: 'nothing relevant', ...tests},
                source,
                views: {[page]: '', [modal]: '', ...views},
                blobs,
                changedOnMaster,
                contentInMap,
            }),
        });

        it('selectTests_givenChangedView_returnsOnlyTheTestsThatRenderIt', () => {
            // Act
            const selection = select({mapViews: {[modal]: [pageTest, otherPageTest], [page]: [pageTest]}, changedFiles: [page]});

            // Assert
            expect(selection.mode).toBe(MODE_SELECTED);
            expect(selection.tests).toEqual([pageTest]);
            expect(selection.reasons[pageTest]).toEqual([`renders ${page}`]);
        });

        it('selectTests_givenViewAndAppFile_returnsTheTestsOfBoth', () => {
            // Act
            const selection = select({
                changedFiles: [modal, ROUTE_SERVICE],
                tests: {[ROUTE_SERVICE_TEST]: ''},
                source: {[ROUTE_SERVICE]: ''},
                mapFiles: {[ROUTE_SERVICE]: {tests: [ROUTE_SERVICE_TEST]}},
            });

            // Assert
            expect(selection.tests).toEqual([pageTest, ROUTE_SERVICE_TEST]);
        });

        it.each([
            ['no entry', {[page]: [pageTest]}],
            ['no test classes', {[modal]: []}],
            ['only a test that is gone', {[modal]: ['tests/Feature/Controller/RemovedTest.php']}],
        ])('selectTests_givenViewWith_%s_returnsFull', (_, mapViews) => {
            // Act
            const selection = select({mapViews});

            // Assert
            expect(selection.mode).toBe(MODE_FULL);
            expect(selection.reason).toBe(`no test renders ${modal}`);
        });

        it('selectTests_givenNewViewInTheMap_returnsFull', () => {
            // Act
            const selection = select({blobs: {[modal]: null}});

            // Assert
            expect(selection.mode).toBe(MODE_FULL);
            expect(selection.reason).toBe(`${modal} is new or deleted, which can change what any view name resolves to`);
        });

        it('selectTests_givenDeletedView_returnsFull', () => {
            // Arrange
            const deleted = 'resources/views/common/general/alert.blade.php';

            // Act
            const selection = select({changedFiles: [deleted], mapViews: {[deleted]: [pageTest]}});

            // Assert
            expect(selection.mode).toBe(MODE_FULL);
            expect(selection.reason).toBe(`${deleted} is new or deleted, which can change what any view name resolves to`);
        });

        describe('a map that lists no rendered views', () => {
            const {views: _, ...mapWithoutViews} = makeMap({[ROUTE_SERVICE]: {tests: [ROUTE_SERVICE_TEST]}});
            const oldMap = {...mapWithoutViews, version: 2};
            const repository = makeRepository({tests: {[ROUTE_SERVICE_TEST]: ''}, source: {[ROUTE_SERVICE]: ''}, views: {[modal]: ''}});

            it('selectTests_givenOldMapAndChangedView_returnsFull', () => {
                // Act
                const selection = selectTests({changedFiles: [modal], map: oldMap, now: NOW, repository});

                // Assert
                expect(selection.mode).toBe(MODE_FULL);
                expect(selection.reason).toBe(`the test impact map predates the recording of rendered views, and ${modal} changed`);
            });

            it('selectTests_givenOldMapAndChangedAppFile_returnsItsTests', () => {
                // Act
                const selection = selectTests({changedFiles: [ROUTE_SERVICE], map: oldMap, now: NOW, repository});

                // Assert
                expect(selection.mode).toBe(MODE_SELECTED);
                expect(selection.tests).toEqual([ROUTE_SERVICE_TEST]);
            });

            it('selectTests_givenCurrentVersionWithoutViews_returnsFull', () => {
                // Act
                const selection = selectTests({changedFiles: [ROUTE_SERVICE], map: {...mapWithoutViews, version: 3}, now: NOW, repository});

                // Assert
                expect(selection.mode).toBe(MODE_FULL);
                expect(selection.reason).toBe('the test impact map has no views');
            });
        });

        it.each([
            ['reads it by path', "file_get_contents(resource_path('views/common/general/modal.blade.php'))"],
            ['walks every view', "->in(sprintf('%s/resources/views', dirname(__DIR__, 3)))"],
            ['walks every resource', "->in(base_path('resources'))"],
            ['walks a parent directory', "File::allFiles(resource_path('views/common'))"],
            ['walks its directory', 'File::files(base_path("resources/views/common/general/"))'],
            ['walks the resources directory', '->in(resource_path())'],
            ['reads the view directories from the config', "config('view.paths')"],
            ['compiles every view', "$this->artisan('view:cache')"],
            ['asks the view finder', "app('view.finder')->find($name)"],
            ['formats a name into a resource path', "file_get_contents(resource_path(sprintf('views/common/%s/modal.blade.php', $name)))"],
            ['formats a name into a path', "sprintf('%s/resources/views/common/general/%s.blade.php', $root, $name)"],
            ['formats the end of a name into a path', "base_path(sprintf('resources/views/common/general/mo%s', $name))"],
            ['interpolates a name into a path', 'base_path("resources/views/common/{$name}.blade.php")'],
            ['concatenates a name to a path', "resource_path('views/common/gen' . $name)"],
        ])('selectTests_givenViewOfATestThat_%s_returnsThatTestToo', (_, content) => {
            // Arrange
            const readingTest = 'tests/Unit/View/InlineIncludeTest.php';

            // Act
            const selection = select({tests: {[readingTest]: content}});

            // Assert
            expect(selection.tests).toEqual([pageTest, readingTest]);
        });

        it.each([
            ['another directory', "File::allFiles(resource_path('views/admin'))"],
            ['a sibling with a longer name', "File::allFiles(resource_path('views/common/generals'))"],
            ['a name completed in another directory', "resource_path(sprintf('views/admin/%s.blade.php', $name))"],
            ['a view directory whose name starts alike', "base_path('resources/views/common/gen')"],
            ['a views column', "['views' => 100]"],
        ])('selectTests_givenViewAndATestThatNames_%s_returnsOnlyTheRenderingTest', (_, content) => {
            // Act
            const selection = select({tests: {'tests/Unit/View/InlineIncludeTest.php': content}});

            // Assert
            expect(selection.tests).toEqual([pageTest]);
        });

        it.each([
            ['an app file', 'app/Service/View/ViewLinter.php', "File::allFiles(resource_path('views'))"],
            ['shared test code', 'tests/TestCases/ViewTestCase.php', "file_get_contents(base_path('resources/views/common/general/modal.blade.php'))"],
        ])('selectTests_givenViewReadBy_%s_returnsTheTestsExecutingThatFileToo', (_, reader, content) => {
            // Act
            const selection = select({source: {[reader]: content}, mapFiles: {[reader]: {tests: [otherPageTest]}}});

            // Assert
            expect(selection.tests).toEqual([pageTest, otherPageTest]);
        });

        it('selectTests_givenViewTheRepositoryTestWalks_returnsThatTestToo', () => {
            // Arrange
            const walkingTest = 'tests/Unit/View/InlineIncludeTest.php';
            const dungeonRouteForm = 'resources/views/common/forms/createroute.blade.php';

            // Act
            const selection = select({
                changedFiles: [dungeonRouteForm],
                tests: {[walkingTest]: fs.readFileSync(path.join(rootDir, walkingTest), 'utf8')},
                views: {[dungeonRouteForm]: ''},
                mapViews: {[dungeonRouteForm]: [pageTest]},
            });

            // Assert
            expect(selection.tests).toEqual([pageTest, walkingTest]);
        });

        it.each([
            ['#[RunInSeparateProcess]'],
            ['#[RunTestsInSeparateProcesses]'],
            ['#[Test, RunInSeparateProcess]'],
            ['#[\\PHPUnit\\Framework\\Attributes\\RunInSeparateProcess]'],
        ])('selectTests_givenViewAndATestWithItsOwnProcess_%s_returnsThatTestToo', attribute => {
            // Arrange
            const isolatedTest = 'tests/Unit/App/IsolatedTest.php';

            // Act
            const selection = select({tests: {[isolatedTest]: attribute}});

            // Assert
            expect(selection.tests).toEqual([pageTest, isolatedTest]);
        });

        describe('a class the views use', () => {
            const request = 'app/Http/Requests/DungeonRoute/DeleteBulkFormRequest.php';
            const importRequest = '<?php\nuse App\\Http\\Requests\\DungeonRoute\\DeleteBulkFormRequest;\n';
            const selectFor = ({view = '', ranges = {[request]: [[3, 3]]}, mapViews = {[modal]: [pageTest]}, ...rest}) => selectTests({
                changedFiles: [request],
                map: makeMap({[request]: {tests: [ROUTE_SERVICE_TEST], functions: [[10, 20, [ROUTE_SERVICE_TEST]]]}}, undefined, mapViews),
                now: NOW,
                repository: makeRepository({
                    tests: {[pageTest]: '', [otherPageTest]: '', [ROUTE_SERVICE_TEST]: ''},
                    source: {[request]: ''},
                    views: {[page]: '', [modal]: view},
                    ranges,
                }),
                ...rest,
            });

            it.each([
                ['by its import', `${importRequest}?>\n{{ DeleteBulkFormRequest::MAX }}`],
                ['by an indented import', '<?php\n    use App\\Http\\Requests\\DungeonRoute\\DeleteBulkFormRequest;\n?>\n{{ DeleteBulkFormRequest::MAX }}'],
                ['by injection', "@inject('request', 'App\\Http\\Requests\\DungeonRoute\\DeleteBulkFormRequest')"],
                ['by an alias', '<?php\nuse App\\Http\\Requests\\DungeonRoute\\DeleteBulkFormRequest as Bulk;\n?>\n{{ Bulk::MAX }}'],
                ['by its full name', '{{ \\App\\Http\\Requests\\DungeonRoute\\DeleteBulkFormRequest::MAX }}'],
            ])('selectTests_givenChangeOutsideAMethodOfAClassAViewUses_%s_returnsTheRenderingTestsToo', (_, view) => {
                // Act
                const selection = selectFor({view});

                // Assert
                expect(selection.tests).toEqual([pageTest, ROUTE_SERVICE_TEST]);
                expect(selection.reasons[pageTest]).toEqual([`renders ${modal}, which uses ${request}`]);
            });

            it('selectTests_givenChangeInsideAMethodOfAClassAViewUses_returnsOnlyTheExecutingTests', () => {
                // Act
                const selection = selectFor({view: `${importRequest}?>\n{{ DeleteBulkFormRequest::MAX }}`, ranges: {[request]: [[12, 12]]}});

                // Assert
                expect(selection.tests).toEqual([ROUTE_SERVICE_TEST]);
            });

            it.each([
                ['only documents', `${importRequest}/**\n * @var DeleteBulkFormRequest $request\n */\n?>`],
                ['only imports', `${importRequest}?>`],
                ['names a longer class than', '{{ \\App\\Http\\Requests\\DungeonRoute\\DeleteBulkFormRequestFactory::MAX }}'],
            ])('selectTests_givenClassAView_%s_returnsOnlyTheExecutingTests', (_, view) => {
                // Act
                const selection = selectFor({view});

                // Assert
                expect(selection.tests).toEqual([ROUTE_SERVICE_TEST]);
            });

            it('selectTests_givenClassAnUnrenderedViewUses_returnsFull', () => {
                // Act
                const selection = selectFor({view: `${importRequest}?>\n{{ DeleteBulkFormRequest::MAX }}`, mapViews: {[page]: [pageTest]}});

                // Assert
                expect(selection.mode).toBe(MODE_FULL);
                expect(selection.reason).toBe(`no test renders ${modal}, which uses ${request}`);
            });

            it('selectTests_givenOldMapAndClassAViewUses_returnsFull', () => {
                // Arrange
                const {views: _, ...mapWithoutViews} = makeMap({[request]: {tests: [ROUTE_SERVICE_TEST]}});

                // Act
                const selection = selectFor({view: `${importRequest}?>\n{{ DeleteBulkFormRequest::MAX }}`, map: {...mapWithoutViews, version: 2}});

                // Assert
                expect(selection.mode).toBe(MODE_FULL);
                expect(selection.reason).toBe(`no test renders ${modal}, which uses ${request}`);
            });

            it('selectTests_givenViewUsingAnUnexecutedReaderOfTheChangedClass_returnsTheRenderingTests', () => {
                // Arrange
                const parent = 'app/Models/WalkGraph/BaseLayerStyle.php';
                const child = 'app/Models/WalkGraph/LayerStyle.php';

                // Act
                const selection = select({
                    changedFiles: [parent],
                    source: {[parent]: '', [child]: 'interface LayerStyle extends BaseLayerStyle'},
                    views: {[modal]: '{{ \\App\\Models\\WalkGraph\\LayerStyle::AREA }}'},
                });

                // Assert
                expect(selection.tests).toEqual([pageTest]);
            });
        });

        describe('changes merged on master since the map', () => {
            const controller = 'app/Http/Controllers/ProfileController.php';

            it('selectTests_givenTestMergedSinceTheMap_returnsItAlongsideTheRenderingTests', () => {
                // Act
                const selection = select({changedOnMaster: [otherPageTest]});

                // Assert
                expect(selection.tests).toEqual([pageTest, otherPageTest]);
            });

            it.each([
                ['the view', modal, "@component('common.general.modal', ['id' => 'x'])"],
                ['the view with slashes', modal, "@include('common/general/modal')"],
                ['a name completed at runtime', modal, "@include(sprintf('common.general.%s', $type))"],
                ['a concatenated name', modal, "@include('common.general.' . $type)"],
                ['a view without a directory', 'resources/views/welcome.blade.php', "view('welcome')"],
                ['a package override', 'resources/views/vendor/mail/html/button.blade.php', '<x-mail::button>'],
                ['a component tag', 'resources/views/components/card/header.blade.php', '<x-card.header />'],
                ['an index component tag', 'resources/views/components/card/index.blade.php', '<x-card>'],
            ])('selectTests_givenViewChangedOnMasterThatNames_%s_returnsItsTestsToo', (_, changedView, content) => {
                // Act
                const selection = select({
                    changedFiles: [changedView],
                    views: {[changedView]: '', [page]: content},
                    mapViews: {[changedView]: [pageTest], [page]: [otherPageTest]},
                    changedOnMaster: [page],
                });

                // Assert
                expect(selection.tests).toEqual([pageTest, otherPageTest]);
            });

            it('selectTests_givenAppFileChangedOnMasterThatNamesTheView_returnsItsTestsToo', () => {
                // Act
                const selection = select({
                    source: {[controller]: "return view('common.general.modal');"},
                    mapFiles: {[controller]: {tests: [otherPageTest]}},
                    changedOnMaster: [controller],
                });

                // Assert
                expect(selection.tests).toEqual([pageTest, otherPageTest]);
            });

            it.each([
                ['another view', controller, "return view('common.general.modallazy');"],
                ['the view as a composer', 'app/Providers/KeystoneGuruServiceProvider.php', "view()->composer('common.general.modal')"],
            ])('selectTests_givenAppFileChangedOnMasterThatNames_%s_returnsOnlyTheRenderingTest', (_, file, content) => {
                // Act
                const selection = select({
                    source: {[file]: content},
                    mapFiles: {[file]: {tests: [otherPageTest]}},
                    changedOnMaster: [file],
                });

                // Assert
                expect(selection.tests).toEqual([pageTest]);
            });

            it.each([
                ['a view', page, "@include('profile.section')", {}, {[page]: [otherPageTest]}],
                ['an app file', controller, "return view('profile.section');", {[controller]: {tests: [otherPageTest]}}, {}],
            ])('selectTests_givenFileChangedOnMasterThatStartsToLeadToTheViewThroughAnother_%s_returnsItsTestsToo', (_, file, content, mapFiles, mapViews) => {
                // Arrange
                const section = 'resources/views/profile/section.blade.php';
                const inner = 'resources/views/profile/inner.blade.php';

                // Act
                const selection = select({
                    source: file === controller ? {[file]: content} : {},
                    views: {
                        [section]: "@include('profile.inner')",
                        [inner]: "@include('common.general.modal')",
                        ...(file === page ? {[file]: content} : {}),
                    },
                    mapFiles,
                    mapViews: {[modal]: [pageTest], ...mapViews},
                    changedOnMaster: [file],
                    contentInMap: {[file]: "view('profile.other')"},
                });

                // Assert
                expect(selection.tests).toEqual([pageTest, otherPageTest]);
            });

            it.each([
                ['through another view', "@include('profile.section')", [pageTest]],
                ['directly', "@include('common.general.modal')", [pageTest, otherPageTest]],
            ])('selectTests_givenViewChangedOnMasterThatLedToTheViewBefore_%s_returns', (_, content, expected) => {
                // Arrange
                const section = 'resources/views/profile/section.blade.php';

                // Act
                const selection = select({
                    views: {[section]: "@include('common.general.modal')", [page]: `${content} changed`},
                    mapViews: {[modal]: [pageTest], [page]: [otherPageTest]},
                    changedOnMaster: [page],
                    contentInMap: {[page]: content},
                });

                // Assert
                expect(selection.tests).toEqual(expected);
            });

            it('selectTests_givenViewChangedOnMasterThatIncludesAViewUsingAChangedClass_returnsItsTestsToo', () => {
                // Arrange
                const layerStyle = 'app/Models/WalkGraph/WalkGraphLayerStyle.php';

                // Act
                const selection = select({
                    changedFiles: [layerStyle],
                    source: {[layerStyle]: ''},
                    views: {[modal]: '{{ \\App\\Models\\WalkGraph\\WalkGraphLayerStyle::Area->value }}', [page]: "@include('common.general.modal')"},
                    mapFiles: {[layerStyle]: {tests: []}},
                    mapViews: {[modal]: [pageTest], [page]: [otherPageTest]},
                    changedOnMaster: [page],
                });

                // Assert
                expect(selection.tests).toEqual([pageTest, otherPageTest]);
            });

            it('selectTests_givenSharedTestCodeNewOnMasterThatNamesTheView_returnsTheTestsUsingItToo', () => {
                // Arrange
                const fixtures = 'tests/Browser/SmokeFixtures.php';

                // Act
                const selection = select({
                    tests: {[otherPageTest]: 'use Tests\\Browser\\SmokeFixtures;'},
                    source: {[fixtures]: "['common.general.modal', $parameters]"},
                    changedOnMaster: [fixtures],
                });

                // Assert
                expect(selection.tests).toEqual([pageTest, otherPageTest]);
            });

            it('selectTests_givenViewNewOnMasterThatIncludesTheChangedView_returnsFull', () => {
                // Arrange
                const newView = 'resources/views/profile/new.blade.php';

                // Act
                const selection = select({views: {[newView]: "@include('common.general.modal')"}, changedOnMaster: [newView]});

                // Assert
                expect(selection.mode).toBe(MODE_FULL);
                expect(selection.reason).toBe(`${newView} leads to an affected view and is not in the test impact map yet`);
            });
        });
    });

    it('selectTests_givenTranslationFileNoTestLoads_returnsNone', () => {
        // Arrange
        const repository = makeRepository({tests: {[PARSER_TEST]: ''}, source: {'lang/de_DE/controller.php': ''}});

        // Act
        const selection = selectTests({changedFiles: ['lang/de_DE/controller.php'], map: makeMap({}), now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_NONE);
    });

    it('selectTests_givenNewSharedTestCode_returnsTheTestsThatUseIt', () => {
        // Arrange
        const helper = 'tests/Fixtures/Traits/CreatesRoutes.php';
        const user = 'tests/Feature/Routes/RouteCreationTest.php';
        const repository = makeRepository({
            tests: {[user]: 'use Tests\\Fixtures\\Traits\\CreatesRoutes;', [PARSER_TEST]: ''},
            source: {[helper]: ''},
        });

        // Act
        const selection = selectTests({changedFiles: [helper], map: makeMap({}), now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_SELECTED);
        expect(selection.tests).toEqual([user]);
    });

    it('selectTests_givenTestDataFileATestNames_returnsThatTest', () => {
        // Arrange
        const log = 'tests/CombatLogs/mn_s1/WoWCombatLog-061126_213150_10_pit-of-saron.zip';
        const reader = 'tests/Feature/Service/CombatLog/PitOfSaronTest.php';
        const repository = makeRepository({
            tests: {[reader]: "'CombatLogs/mn_s1/WoWCombatLog-061126_213150_10_pit-of-saron.zip'", [PARSER_TEST]: ''},
        });

        // Act
        const selection = selectTests({changedFiles: [log], map: makeMap({}), now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_SELECTED);
        expect(selection.tests).toEqual([reader]);
    });

    it('selectTests_givenTestDataFileNoTestNames_returnsFull', () => {
        // Arrange
        const data = 'tests/Fixtures/CreateRoute/route.json';
        const repository = makeRepository({tests: {[PARSER_TEST]: ''}});

        // Act
        const selection = selectTests({changedFiles: [data], map: makeMap({}), now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_FULL);
        expect(selection.reason).toBe(`no test names ${data}, so whichever reads it cannot be told apart`);
    });

    it('selectTests_givenUnlistedFile_returnsFull', () => {
        // Arrange
        const repository = makeRepository();

        // Act
        const selection = selectTests({changedFiles: ['swoole-server.php'], map: makeMap({}), now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_FULL);
        expect(selection.reason).toBe('swoole-server.php is not covered by the test impact map');
    });

    it('selectTests_givenNewFileInAutoDiscoveredDirectory_returnsFull', () => {
        // Arrange
        const command = 'app/Console/Commands/Test/NewCommand.php';
        const repository = makeRepository({source: {[command]: ''}});

        // Act
        const selection = selectTests({changedFiles: [command], map: makeMap({}), now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_FULL);
        expect(selection.reason).toBe(`${command} is new in a directory Laravel discovers by location`);
    });

    it('selectTests_givenKnownFileInAutoDiscoveredDirectory_returnsItsTests', () => {
        // Arrange
        const command = 'app/Console/Commands/Test/OldCommand.php';
        const commandTest = 'tests/Feature/Console/OldCommandTest.php';
        const repository = makeRepository({tests: {[commandTest]: ''}, source: {[command]: ''}});
        const map = makeMap({[command]: {tests: [commandTest]}});

        // Act
        const selection = selectTests({changedFiles: [command], map, now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_SELECTED);
        expect(selection.tests).toEqual([commandTest]);
    });

    it('selectTests_givenAppFileNoTestExecutes_returnsTestsOfFilesUsingIt', () => {
        // Arrange
        const constants = 'app/Models/Enemies/EnemyConstants.php';
        const enemy = 'app/Models/Enemies/Enemy.php';
        const importer = 'app/Service/Mapping/MappingService.php';
        const unrelated = 'app/Service/Other/OtherService.php';
        const enemyTest = 'tests/Unit/App/Models/EnemyTest.php';
        const mappingTest = 'tests/Feature/Mapping/MappingServiceTest.php';
        const otherTest = 'tests/Feature/OtherServiceTest.php';
        const repository = makeRepository({
            tests: {[enemyTest]: '', [mappingTest]: '', [otherTest]: ''},
            source: {
                [constants]: 'class EnemyConstants {}',
                [enemy]: 'namespace App\\Models\\Enemies; return EnemyConstants::SEASONAL;',
                [importer]: 'use App\\Models\\Enemies\\EnemyConstants;',
                [unrelated]: 'use App\\Models\\Enemies\\EnemyConstantsLegacy;',
            },
        });
        const map = makeMap({
            [constants]: {tests: []},
            [enemy]: {tests: [enemyTest]},
            [importer]: {tests: [mappingTest]},
            [unrelated]: {tests: [otherTest]},
        });

        // Act
        const selection = selectTests({changedFiles: [constants], map, now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_SELECTED);
        expect(selection.tests).toEqual([mappingTest, enemyTest]);
    });

    describe('files using an unexecuted class', () => {
        const contract = 'app/Service/RaiderIO/RaiderIOApiServiceInterface.php';
        const consumer = 'app/Console/Commands/CombatLog/DownloadRunsCommand.php';
        const downloadTest = 'tests/Feature/Console/DownloadRunsTest.php';
        const otherTest = 'tests/Feature/Console/OtherTest.php';
        const consumerContent = [
            '<?php',
            'namespace App\\Console\\Commands\\CombatLog;',
            'use App\\Service\\RaiderIO\\RaiderIOApiServiceInterface as RaiderIO;',
            'class DownloadRunsCommand',
            '{',
            '    public function handle(RaiderIO $api): void',
            '    {',
            '        $api->runs();',
            '    }',
            '    public function other(): void',
            '    {',
            '    }',
            '}',
        ].join('\n');

        function arrange(content, functions) {
            const repository = makeRepository({
                tests: {[downloadTest]: '', [otherTest]: '', [ROUTE_SERVICE_TEST]: ''},
                source: {
                    [contract]: '',
                    [consumer]: content,
                    'app/Providers/RaiderIOServiceProvider.php': 'use App\\Service\\RaiderIO\\RaiderIOApiServiceInterface;',
                },
            });
            const map = makeMap({
                [contract]: {tests: []},
                [consumer]: {tests: [downloadTest, otherTest], functions, blob: blobOf(consumerContent)},
                'app/Providers/RaiderIOServiceProvider.php': {tests: [ROUTE_SERVICE_TEST, downloadTest, otherTest]},
            });

            return {repository, map};
        }

        it('selectTests_givenUnchangedUserNamingItInsideAMethod_returnsOnlyThatMethodsTests', () => {
            // Arrange
            const {repository, map} = arrange(consumerContent, [[6, 9, [downloadTest]], [10, 12, [otherTest]]]);

            // Act
            const selection = selectTests({changedFiles: [contract], map, now: NOW, repository});

            // Assert
            expect(selection.mode).toBe(MODE_SELECTED);
            expect(selection.tests).toEqual([downloadTest]);
        });

        it('selectTests_givenUserNamingItOutsideAMethod_returnsEveryTestOfTheUser', () => {
            // Arrange
            const {repository, map} = arrange(consumerContent, [[7, 9, [downloadTest]], [10, 12, [otherTest]]]);

            // Act
            const selection = selectTests({changedFiles: [contract], map, now: NOW, repository});

            // Assert
            expect(selection.tests).toEqual([downloadTest, otherTest]);
        });

        it('selectTests_givenUserChangedSinceTheMap_returnsEveryTestOfTheUser', () => {
            // Arrange
            const {repository, map} = arrange(consumerContent, [[6, 9, [downloadTest]], [10, 12, [otherTest]]]);
            repository.sourceFiles = () => [{path: consumer, content: `${consumerContent}\n`}];

            // Act
            const selection = selectTests({changedFiles: [contract], map, now: NOW, repository});

            // Assert
            expect(selection.tests).toEqual([downloadTest, otherTest]);
        });
    });

    it('selectTests_givenInterfaceExtendedByAnotherUnexecutedInterface_returnsTestsOfTheInnerInterfacesUsers', () => {
        // Arrange
        const parent = 'app/Logging/StructuredLoggingInterface.php';
        const child = 'app/Service/CombatLog/Logging/ZoneChangeSplitterLoggingInterface.php';
        const implementer = 'app/Service/CombatLog/Logging/ZoneChangeSplitterLogging.php';
        const splitterTest = 'tests/Unit/App/Service/CombatLog/ZoneChangeSplitterTest.php';
        const repository = makeRepository({
            tests: {[splitterTest]: '', [PARSER_TEST]: ''},
            source: {
                [parent]: 'interface StructuredLoggingInterface {}',
                [child]: 'use App\\Logging\\StructuredLoggingInterface;\ninterface ZoneChangeSplitterLoggingInterface extends StructuredLoggingInterface {}',
                [implementer]: 'class ZoneChangeSplitterLogging implements ZoneChangeSplitterLoggingInterface {}',
            },
        });
        const map = makeMap({[parent]: {tests: []}, [child]: {tests: []}, [implementer]: {tests: [splitterTest]}});

        // Act
        const selection = selectTests({changedFiles: [parent], map, now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_SELECTED);
        expect(selection.tests).toEqual([splitterTest]);
    });

    it('selectTests_givenReadersReferencingEachOther_returnsWithoutLooping', () => {
        // Arrange
        const a = 'app/Contracts/A.php';
        const b = 'app/Contracts/B.php';
        const c = 'app/Contracts/C.php';
        const repository = makeRepository({source: {[a]: 'interface A {}', [b]: 'interface B extends A, C {}', [c]: 'interface C extends B {}'}});
        const map = makeMap({[a]: {tests: []}, [b]: {tests: []}, [c]: {tests: []}});

        // Act
        const selection = selectTests({changedFiles: [a], map, now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_NONE);
    });

    describe('changes merged on master since the map', () => {
        const newControllerTest = 'tests/Feature/Controller/NewRouteControllerTest.php';

        it('selectTests_givenMapCommitThatCannotBeCompared_returnsFull', () => {
            // Arrange
            const repository = makeRepository({tests: {[ROUTE_SERVICE_TEST]: ''}, source: {[ROUTE_SERVICE]: ''}});
            repository.filesChangedSince = () => null;

            // Act
            const selection = selectTests({changedFiles: [ROUTE_SERVICE], map: makeMap({[ROUTE_SERVICE]: {tests: [ROUTE_SERVICE_TEST]}}), now: NOW, repository});

            // Assert
            expect(selection.mode).toBe(MODE_FULL);
            expect(selection.reason).toBe("the test impact map's commit abc cannot be compared with this pull request's base");
        });

        it('selectTests_givenTestMergedSinceTheMap_returnsItAlongsideTheMappedTests', () => {
            // Arrange
            const repository = makeRepository({
                tests: {[ROUTE_SERVICE_TEST]: '', [newControllerTest]: ''},
                source: {[ROUTE_SERVICE]: ''},
                changedOnMaster: [newControllerTest, 'readme.md'],
            });

            // Act
            const selection = selectTests({changedFiles: [ROUTE_SERVICE], map: makeMap({[ROUTE_SERVICE]: {tests: [ROUTE_SERVICE_TEST]}}), now: NOW, repository});

            // Assert
            expect(selection.tests).toEqual([newControllerTest, ROUTE_SERVICE_TEST]);
        });

        it('selectTests_givenOnlyFilesPhpunitNeverLoads_returnsNoneDespiteTestsMergedSinceTheMap', () => {
            // Arrange
            const repository = makeRepository({tests: {[newControllerTest]: ''}, changedOnMaster: [newControllerTest]});

            // Act
            const selection = selectTests({changedFiles: ['readme.md'], map: makeMap({}), now: NOW, repository});

            // Assert
            expect(selection.mode).toBe(MODE_NONE);
        });

        it('selectTests_givenCallerChangedOnMasterThatUsesTheChangedFile_returnsTheCallersTests', () => {
            // Arrange
            const caller = 'app/Http/Controllers/RouteController.php';
            const unrelated = 'app/Http/Controllers/OtherController.php';
            const callerTest = 'tests/Feature/Controller/RouteControllerTest.php';
            const otherTest = 'tests/Feature/Controller/OtherControllerTest.php';
            const repository = makeRepository({
                tests: {[ROUTE_SERVICE_TEST]: '', [callerTest]: '', [otherTest]: ''},
                source: {
                    [ROUTE_SERVICE]: '',
                    [caller]: 'use App\\Service\\DungeonRoute\\DungeonRouteService;',
                    [unrelated]: 'use App\\Service\\Other\\OtherService;',
                },
                changedOnMaster: [caller, unrelated],
            });
            const map = makeMap({
                [ROUTE_SERVICE]: {tests: [ROUTE_SERVICE_TEST]},
                [caller]: {tests: [callerTest]},
                [unrelated]: {tests: [otherTest]},
            });

            // Act
            const selection = selectTests({changedFiles: [ROUTE_SERVICE], map, now: NOW, repository});

            // Assert
            expect(selection.tests).toEqual([callerTest, ROUTE_SERVICE_TEST]);
        });
    });

    it('selectTests_givenNewAppFile_returnsTestsOfFilesUsingIt', () => {
        // Arrange
        const newService = 'app/Service/DungeonRoute/NewHelper.php';
        const repository = makeRepository({
            tests: {[ROUTE_SERVICE_TEST]: ''},
            source: {[newService]: '', [ROUTE_SERVICE]: 'use App\\Service\\DungeonRoute\\NewHelper;'},
        });
        const map = makeMap({[ROUTE_SERVICE]: {tests: [ROUTE_SERVICE_TEST]}});

        // Act
        const selection = selectTests({changedFiles: [newService], map, now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_SELECTED);
        expect(selection.tests).toEqual([ROUTE_SERVICE_TEST]);
    });

    it('selectTests_givenAppFileReferencedByTest_returnsThatTestToo', () => {
        // Arrange
        const contract = 'app/Service/DungeonRoute/DungeonRouteServiceInterface.php';
        const mockingTest = 'tests/Unit/App/Http/RouteControllerTest.php';
        const repository = makeRepository({
            tests: {[mockingTest]: 'use App\\Service\\DungeonRoute\\DungeonRouteServiceInterface;'},
            source: {[contract]: ''},
        });

        // Act
        const selection = selectTests({changedFiles: [contract], map: makeMap({[contract]: {tests: []}}), now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_SELECTED);
        expect(selection.tests).toEqual([mockingTest]);
        expect(selection.reasons[mockingTest]).toEqual([`references ${contract}`]);
    });

    it('selectTests_givenAssetReadByTest_returnsThatTest', () => {
        // Arrange
        const constantsJs = 'resources/assets/js/custom/constants.ts';
        const parityTest = 'tests/Unit/App/Models/EnemyDisplayTypeTest.php';
        const repository = makeRepository({
            tests: {
                [parityTest]: "file_get_contents(resource_path('assets/js/custom/constants.ts'))",
                [PARSER_TEST]: '',
            },
        });

        // Act
        const selection = selectTests({changedFiles: [constantsJs], map: makeMap({}), now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_SELECTED);
        expect(selection.tests).toEqual([parityTest]);
    });

    it('selectTests_givenOnlyFilesNoTestReads_returnsNone', () => {
        // Arrange
        const repository = makeRepository({tests: {[PARSER_TEST]: 'nothing relevant'}});

        // Act
        const selection = selectTests({
            changedFiles: ['readme.md', 'resources/assets/js/custom/mapcontext.js', 'package-lock.json', '.ai/mcp/mcp.json', '.junie/mcp/mcp.json', '.mcp.json'],
            map: makeMap({}),
            now: NOW,
            repository,
        });

        // Assert
        expect(selection.mode).toBe(MODE_NONE);
    });

    it.each([
        ['tsconfig.json'],
        ['tsconfig.strict.json'],
        ['.impeccable/design.json'],
        ['.github/dependabot.yml'],
        ['.github/FUNDING.yml'],
        ['.github/ISSUE_TEMPLATE/config.yml'],
    ])('selectTests_givenFilePhpunitNeverLoads_%s_returnsNone', changedFile => {
        // Arrange
        const repository = makeRepository({tests: {[PARSER_TEST]: 'nothing relevant'}});

        // Act
        const selection = selectTests({changedFiles: [changedFile], map: makeMap({}), now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_NONE);
    });

    it.each([
        ['.github/workflows/rust-ingest.yml'],
        ['.github/workflows/js-tests.yml'],
        ['.github/workflows/dependabot-auto-merge.yml'],
        ['.github/workflows/php-lint.yml'],
        ['.github/workflows/release-deploy.yml'],
    ])('selectTests_givenWorkflowThePhpTestJobsDoNotRunThrough_%s_returnsNone', changedFile => {
        // Arrange
        const repository = makeRepository({tests: {[PARSER_TEST]: 'nothing relevant'}});

        // Act
        const selection = selectTests({changedFiles: [changedFile], map: makeMap({}), now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_NONE);
    });

    it.each([
        ['a composite action the selector does not know', '.github/actions/setup-rust/action.yml'],
        ['a file directly under .github', '.github/CODEOWNERS'],
        ['the Rust ingest, whose fixtures PHP tests glob', 'rust/ingest/tests/fixtures/reference.json'],
    ])('selectTests_givenUnlistedNonPhpFile_%s_returnsFull', (_, changedFile) => {
        // Arrange
        const repository = makeRepository({tests: {[PARSER_TEST]: 'nothing relevant'}});

        // Act
        const selection = selectTests({changedFiles: [changedFile], map: makeMap({}), now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_FULL);
        expect(selection.reason).toBe(`${changedFile} is not covered by the test impact map`);
    });

    it.each([
        ['single quotes', "foreach (['app', 'sh', '.github'] as $directory) {"],
        ['double quotes', 'new RecursiveDirectoryIterator(base_path(".github"))'],
    ])('selectTests_givenWorkflowInDirectoryATestWalks_%s_returnsThatTest', (_, content) => {
        // Arrange
        const workflow = '.github/workflows/rust-ingest.yml';
        const walkingTest = 'tests/Feature/Database/Migrations/MigrationConnectionTest.php';
        const repository = makeRepository({tests: {[walkingTest]: content, [PARSER_TEST]: 'nothing relevant'}});

        // Act
        const selection = selectTests({changedFiles: [workflow], map: makeMap({}), now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_SELECTED);
        expect(selection.tests).toEqual([walkingTest]);
        expect(selection.reasons[walkingTest]).toEqual([`walks a directory that holds ${workflow}`]);
    });

    it('selectTests_givenFileOutsideTheDirectoryATestWalks_returnsNone', () => {
        // Arrange
        const walkingTest = 'tests/Feature/Database/Migrations/MigrationConnectionTest.php';
        const repository = makeRepository({tests: {[walkingTest]: "foreach (['app', 'sh', '.github'] as $directory) {"}});

        // Act
        const selection = selectTests({changedFiles: ['tsconfig.json'], map: makeMap({}), now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_NONE);
    });

    it.each([
        ['.github', '.github/workflows/js-tests.yml'],
        ['sh', 'sh/setup_lua.sh'],
        ['docker-compose/app', 'docker-compose/app/startup.sh'],
        ['app', 'app/Service/Cache/CacheService.php'],
    ])('selectTests_givenFileInDirectoryTheRepositoryTestWalks_%s_returnsThatTest', (_, changedFile) => {
        // Arrange
        const walkingTest = 'tests/Feature/Database/Migrations/MigrationConnectionTest.php';
        const repository = makeRepository({
            tests: {[walkingTest]: fs.readFileSync(path.join(rootDir, walkingTest), 'utf8'), [PARSER_TEST]: 'nothing relevant'},
        });

        // Act
        const selection = selectTests({changedFiles: [changedFile], map: makeMap({}), now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_SELECTED);
        expect(selection.tests).toEqual([walkingTest]);
        expect(selection.reasons[walkingTest]).toEqual([`walks a directory that holds ${changedFile}`]);
    });

    it.each([
        ['docker-compose/app/Dockerfile'],
        ['sh/e2e/create-route.e2e.js'],
        ['.github/ISSUE_TEMPLATE/add-new-dungeon.md'],
    ])('selectTests_givenFileOfAKindTheRepositoryTestDoesNotRead_%s_returnsNone', changedFile => {
        // Arrange
        const walkingTest = 'tests/Feature/Database/Migrations/MigrationConnectionTest.php';
        const repository = makeRepository({tests: {[walkingTest]: fs.readFileSync(path.join(rootDir, walkingTest), 'utf8')}});

        // Act
        const selection = selectTests({changedFiles: [changedFile], map: makeMap({}), now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_NONE);
    });

    it('selectTests_givenMappedAppFileInDirectoryATestWalks_returnsItAlongsideTheMappedTests', () => {
        // Arrange
        const walkingTest = 'tests/Unit/App/Logging/EventStructuredLoggingDeclarationTest.php';
        const repository = makeRepository({
            tests: {
                [walkingTest]: fs.readFileSync(path.join(rootDir, walkingTest), 'utf8'),
                [ROUTE_SERVICE_TEST]: '',
                [PARSER_TEST]: "base_path('app/Service')",
            },
            source: {[ROUTE_SERVICE]: ''},
        });
        const map = makeMap({[ROUTE_SERVICE]: {tests: [ROUTE_SERVICE_TEST]}});

        // Act
        const selection = selectTests({changedFiles: [ROUTE_SERVICE], map, now: NOW, repository});

        // Assert
        expect(selection.tests).toEqual([ROUTE_SERVICE_TEST, walkingTest]);
    });

    it.each([
        ['.github/workflows/php-tests.yml'],
        ['.github/workflows/php-coverage.yml'],
        ['.github/workflows/ci-db-warm.yml'],
    ])('selectTests_givenLocalActionsOfThePhpWorkflow_%s_returnsFull', workflow => {
        // Arrange
        const localActions = [...fs.readFileSync(path.join(rootDir, workflow), 'utf8').matchAll(/uses:\s*\.\/(\.github\/[\w./-]+)/g)]
            .map(match => (match[1].endsWith('.yml') ? match[1] : `${match[1]}/action.yml`));
        const repository = makeRepository({tests: {[PARSER_TEST]: 'nothing relevant'}});

        // Act
        const selections = localActions.map(changedFile => selectTests({changedFiles: [changedFile], map: makeMap({}), now: NOW, repository}));

        // Assert
        expect(localActions).toContain('.github/actions/php-ci-setup/action.yml');
        expect(selections.map(selection => selection.reason)).toEqual(localActions.map(changedFile => `${changedFile} can affect every test`));
    });

    it.each([
        ['missing', null, 'no test impact map is available'],
        ['without test classes', {version: 2, generatedAt: '2026-12-03T03:00:00Z', files: {}}, 'no test impact map is available'],
        ['wrong version', {version: 1, generatedAt: '2026-12-03T03:00:00Z', testClasses: [], files: {}}, 'the test impact map has version 1, expected 3'],
        ['no date', {version: 2, testClasses: [], files: {}}, 'the test impact map has no generation date'],
        ['stale', makeMap({}, '2026-11-29T03:00:00Z'), 'the test impact map is 4 days old (max 3)'],
    ])('selectTests_givenMap_%s_returnsFull', (_, map, reason) => {
        // Arrange
        const repository = makeRepository({tests: {[PARSER_TEST]: ''}});

        // Act
        const selection = selectTests({changedFiles: [PARSER_TEST], map, now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_FULL);
        expect(selection.reason).toBe(reason);
    });
});

describe('changedRangesFromDiff', () => {
    it('changedRangesFromDiff_givenHunks_returnsOldFileRanges', () => {
        // Arrange
        const diff = [
            'diff --git a/app/A.php b/app/A.php',
            '@@ -12 +12 @@ class A',
            '@@ -20,3 +20,4 @@ class A',
            '@@ -40,0 +42,2 @@ class A',
            '@@ -50,2 +53,0 @@ class A',
        ].join('\n');

        // Act
        const ranges = changedRangesFromDiff(diff);

        // Assert
        expect(ranges).toEqual([[12, 12], [20, 22], [40, 41], [50, 51]]);
    });
});

describe('class and file names', () => {
    it('testClassToFile_givenTestClass_returnsPsr4Path', () => {
        expect(testClassToFile('Tests\\Feature\\Service\\FooTest')).toBe('tests/Feature/Service/FooTest.php');
    });

    it.each([
        ['app/Service/Foo/BarService.php', 'App\\Service\\Foo\\BarService'],
        ['tests/Fixtures/Baz.php', 'Tests\\Fixtures\\Baz'],
        ['database/factories/UserFactory.php', 'Database\\Factories\\UserFactory'],
        ['lang/en_US/view.php', null],
    ])('fileToClass_givenFile_%s_returnsPsr4Class', (file, expected) => {
        expect(fileToClass(file)).toBe(expected);
    });
});

describe('selectedPhpunitConfig', () => {
    it('selectedPhpunitConfig_givenRepositoryPhpunitXml_replacesOnlyTheTestSuites', () => {
        // Arrange
        const phpunitXml = fs.readFileSync(path.join(rootDir, 'phpunit.xml'), 'utf8');

        // Act
        const config = selectedPhpunitConfig(phpunitXml, [ROUTE_SERVICE_TEST, PARSER_TEST]);

        // Assert
        expect(config).toContain(`<file>./${ROUTE_SERVICE_TEST}</file>`);
        expect(config).toContain(`<file>./${PARSER_TEST}</file>`);
        expect(config).not.toContain('<directory suffix="Test.php">./tests/Feature</directory>');
        expect(config).toContain('<env name="APP_ENV" value="testing"/>');
        expect(config).toContain('<directory suffix=".php">./app</directory>');
    });

    it('selectedPhpunitConfig_givenXmlWithoutTestSuites_throws', () => {
        expect(() => selectedPhpunitConfig('<phpunit></phpunit>', [PARSER_TEST])).toThrow();
    });
});

describe('summaryMarkdown', () => {
    it('summaryMarkdown_givenSelection_listsFilesWithReasons', () => {
        // Act
        const markdown = summaryMarkdown({
            mode: MODE_SELECTED,
            reason: '1 test file(s) execute, reference or read the changed files',
            tests: [PARSER_TEST],
            reasons: {[PARSER_TEST]: ['executes app/A.php']},
        });

        // Assert
        expect(markdown).toContain('**Mode: selected**');
        expect(markdown).toContain(`- \`${PARSER_TEST}\` - executes app/A.php`);
    });
});
