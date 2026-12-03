// @vitest-environment node
import fs from 'node:fs';
import path from 'node:path';
import {describe, expect, it} from 'vitest';
import {
    appFileToClass,
    MODE_FULL,
    MODE_NONE,
    MODE_SELECTED,
    selectedPhpunitConfig,
    selectTests,
    summaryMarkdown,
    testClassToFile,
} from './select-php-tests.mjs';

const rootDir = path.resolve(import.meta.dirname, '..', '..');
const NOW = new Date('2026-12-03T12:00:00Z');

function makeMap(files, generatedAt = '2026-12-03T03:00:00+00:00') {
    return {version: 1, commit: 'abc', generatedAt, files};
}

function makeRepository({tests = {}, app = {}} = {}) {
    const existing = new Set([...Object.keys(tests), ...Object.keys(app)]);

    return {
        exists: file => existing.has(file),
        testFiles: () => Object.entries(tests).map(([file, content]) => ({path: file, content})),
        appFiles: () => Object.entries(app).map(([file, content]) => ({path: file, content})),
    };
}

const ROUTE_SERVICE = 'app/Service/DungeonRoute/DungeonRouteService.php';
const ROUTE_SERVICE_TEST = 'tests/Feature/Service/DungeonRoute/DungeonRouteServiceTest.php';
const PARSER_TEST = 'tests/Feature/Service/CombatLog/CombatLogParserTest.php';

describe('selectTests', () => {
    it('selectTests_givenAppFileInMap_returnsOnlyTheTestsThatExecuteIt', () => {
        // Arrange
        const repository = makeRepository({
            tests: {[ROUTE_SERVICE_TEST]: '', [PARSER_TEST]: ''},
            app: {[ROUTE_SERVICE]: ''},
        });
        const map = makeMap({
            [ROUTE_SERVICE]: ['Tests\\Feature\\Service\\DungeonRoute\\DungeonRouteServiceTest'],
            'app/Service/CombatLog/CombatLogParser.php': ['Tests\\Feature\\Service\\CombatLog\\CombatLogParserTest'],
        });

        // Act
        const selection = selectTests({changedFiles: [ROUTE_SERVICE], map, now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_SELECTED);
        expect(selection.tests).toEqual([ROUTE_SERVICE_TEST]);
        expect(selection.reasons[ROUTE_SERVICE_TEST]).toEqual([`executes ${ROUTE_SERVICE}`]);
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
        const repository = makeRepository({tests: {[ROUTE_SERVICE_TEST]: ''}, app: {[ROUTE_SERVICE]: ''}});
        const map = makeMap({
            [ROUTE_SERVICE]: [
                'Tests\\Feature\\Service\\DungeonRoute\\DungeonRouteServiceTest',
                'Tests\\Feature\\Service\\DungeonRoute\\RemovedTest',
            ],
        });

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
        ['lang/en_US/view_common.php'],
        ['resources/views/common/layout/footer.blade.php'],
        ['app/Providers/AppServiceProvider.php'],
        ['tests/TestCase.php'],
        ['tests/Fixtures/LoadsJsonFiles.php'],
        ['tests/CombatLogs/mn_s1/run.zip'],
        ['.github/workflows/php-tests.yml'],
        ['bootstrap/app.php'],
    ])('selectTests_givenGlobalFile_%s_returnsFull', changedFile => {
        // Arrange
        const repository = makeRepository({tests: {[ROUTE_SERVICE_TEST]: ''}, app: {[ROUTE_SERVICE]: ''}});
        const map = makeMap({[ROUTE_SERVICE]: ['Tests\\Feature\\Service\\DungeonRoute\\DungeonRouteServiceTest']});

        // Act
        const selection = selectTests({changedFiles: [ROUTE_SERVICE, changedFile], map, now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_FULL);
        expect(selection.reason).toBe(`${changedFile} can affect every test`);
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
        const repository = makeRepository({app: {[command]: ''}});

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
        const repository = makeRepository({tests: {[commandTest]: ''}, app: {[command]: ''}});
        const map = makeMap({[command]: ['Tests\\Feature\\Console\\OldCommandTest']});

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
            app: {
                [constants]: 'class EnemyConstants {}',
                [enemy]: 'namespace App\\Models\\Enemies; return EnemyConstants::SEASONAL;',
                [importer]: 'use App\\Models\\Enemies\\EnemyConstants;',
                [unrelated]: 'use App\\Models\\Enemies\\EnemyConstantsLegacy;',
            },
        });
        const map = makeMap({
            [constants]: [],
            [enemy]: ['Tests\\Unit\\App\\Models\\EnemyTest'],
            [importer]: ['Tests\\Feature\\Mapping\\MappingServiceTest'],
            [unrelated]: ['Tests\\Feature\\OtherServiceTest'],
        });

        // Act
        const selection = selectTests({changedFiles: [constants], map, now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_SELECTED);
        expect(selection.tests).toEqual([mappingTest, enemyTest]);
    });

    it('selectTests_givenNewAppFile_returnsTestsOfFilesUsingIt', () => {
        // Arrange
        const newService = 'app/Service/DungeonRoute/NewHelper.php';
        const repository = makeRepository({
            tests: {[ROUTE_SERVICE_TEST]: ''},
            app: {[newService]: '', [ROUTE_SERVICE]: 'use App\\Service\\DungeonRoute\\NewHelper;'},
        });
        const map = makeMap({[ROUTE_SERVICE]: ['Tests\\Feature\\Service\\DungeonRoute\\DungeonRouteServiceTest']});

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
            app: {[contract]: ''},
        });

        // Act
        const selection = selectTests({changedFiles: [contract], map: makeMap({[contract]: []}), now: NOW, repository});

        // Assert
        expect(selection.mode).toBe(MODE_SELECTED);
        expect(selection.tests).toEqual([mockingTest]);
        expect(selection.reasons[mockingTest]).toEqual([`references ${contract}`]);
    });

    it('selectTests_givenAssetReadByTest_returnsThatTest', () => {
        // Arrange
        const constantsJs = 'resources/assets/js/custom/constants.js';
        const parityTest = 'tests/Unit/App/Models/EnemyDisplayTypeTest.php';
        const repository = makeRepository({
            tests: {
                [parityTest]: "file_get_contents(resource_path('assets/js/custom/constants.js'))",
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
            changedFiles: ['readme.md', 'resources/assets/js/custom/mapcontext.js', 'package-lock.json'],
            map: makeMap({}),
            now: NOW,
            repository,
        });

        // Assert
        expect(selection.mode).toBe(MODE_NONE);
    });

    it.each([
        ['missing', null, 'no test impact map is available'],
        ['wrong version', {version: 2, generatedAt: '2026-12-03T03:00:00Z', files: {}}, 'the test impact map has version 2, expected 1'],
        ['no date', {version: 1, files: {}}, 'the test impact map has no generation date'],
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

describe('class and file names', () => {
    it('testClassToFile_givenTestClass_returnsPsr4Path', () => {
        expect(testClassToFile('Tests\\Feature\\Service\\FooTest')).toBe('tests/Feature/Service/FooTest.php');
    });

    it('appFileToClass_givenAppFile_returnsPsr4Class', () => {
        expect(appFileToClass('app/Service/Foo/BarService.php')).toBe('App\\Service\\Foo\\BarService');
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
