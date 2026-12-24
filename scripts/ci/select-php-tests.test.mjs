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
 */
function makeMap(files, generatedAt = '2026-12-03T03:00:00+00:00') {
    const testClasses = [...new Set(Object.values(files).flatMap(entry => [
        ...entry.tests,
        ...(entry.functions ?? []).flatMap(fn => fn[2]),
    ]))].sort().map(fileToClass);
    const index = testFile => testClasses.indexOf(fileToClass(testFile));

    return {
        version: 2,
        commit: 'abc',
        generatedAt,
        testClasses,
        files: Object.fromEntries(Object.entries(files).map(([file, entry]) => [file, {
            blob: entry.blob ?? BLOB,
            tests: entry.tests.map(index),
            functions: (entry.functions ?? []).map(([start, end, tests]) => [start, end, tests.map(index)]),
        }])),
    };
}

function makeRepository({tests = {}, source = {}, unrecorded = {}, base = {}, blobs = {}, ranges = {}, changedOnMaster = []} = {}) {
    const existing = new Set([...Object.keys(tests), ...Object.keys(source)]);

    return {
        exists: file => existing.has(file),
        testFiles: () => Object.entries(tests).map(([file, content]) => ({path: file, content})),
        sourceFiles: () => Object.entries(source).map(([file, content]) => ({path: file, content})),
        unrecordedFiles: () => Object.entries(unrecorded).map(([file, content]) => ({path: file, content})),
        baseContent: file => base[file] ?? null,
        baseBlob: file => blobs[file] ?? BLOB,
        changedRanges: file => ranges[file] ?? null,
        filesChangedSince: () => changedOnMaster,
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
        ['resources/views/common/layout/footer.blade.php'],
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
        ['wrong version', {version: 1, generatedAt: '2026-12-03T03:00:00Z', testClasses: [], files: {}}, 'the test impact map has version 1, expected 2'],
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

describe('selectTests for a provider', () => {
    const PROVIDER = 'app/Providers/FooServiceProvider.php';
    const SMOKE_TEST = 'tests/Feature/App/Providers/ContainerBindingsTest.php';
    const FOO_INTERFACE = 'app/Service/Foo/FooServiceInterface.php';
    const FOO = 'app/Service/Foo/FooService.php';
    const OTHER_FOO = 'app/Service/Foo/OtherFooService.php';
    const FOO_USER = 'app/Http/Controllers/FooController.php';
    const FOO_TEST = 'tests/Feature/Service/Foo/FooServiceTest.php';
    const OTHER_FOO_TEST = 'tests/Feature/Service/Foo/OtherFooServiceTest.php';
    const FOO_USER_TEST = 'tests/Feature/Controller/FooControllerTest.php';
    const UNRELATED_TEST = 'tests/Feature/Service/Bar/BarServiceTest.php';

    const FOO_IMPORTS = ['use App\\Service\\Foo\\FooService;', 'use App\\Service\\Foo\\FooServiceInterface;'];
    const BAR_IMPORTS = ['use App\\Service\\Bar\\BarService;', 'use App\\Service\\Bar\\BarServiceInterface;'];
    const BIND_FOO = '$this->app->bind(FooServiceInterface::class, FooService::class);';
    const BIND_BAR = '$this->app->bind(BarServiceInterface::class, BarService::class);';

    const provider = (imports, register, {boot = '', members = ''} = {}) => `<?php

namespace App\\Providers;

${imports.join('\n')}

class FooServiceProvider extends ServiceProvider
{
    ${members}
    public function register(): void
    {
        ${register.join('\n        ')}
    }

    public function boot(): void
    {
        ${boot}
    }
}
`;
    const WITHOUT_FOO = provider(BAR_IMPORTS, [BIND_BAR]);
    const WITH_FOO = provider([...BAR_IMPORTS, ...FOO_IMPORTS], [BIND_BAR, BIND_FOO]);

    const map = makeMap({
        [PROVIDER]: {tests: [FOO_TEST, OTHER_FOO_TEST, FOO_USER_TEST, UNRELATED_TEST]},
        [FOO]: {tests: [FOO_TEST]},
        [OTHER_FOO]: {tests: [OTHER_FOO_TEST]},
        [FOO_USER]: {tests: [FOO_USER_TEST]},
        'app/Service/Bar/BarService.php': {tests: [UNRELATED_TEST]},
    });
    const TESTS = {[SMOKE_TEST]: '', [FOO_TEST]: '', [OTHER_FOO_TEST]: '', [FOO_USER_TEST]: '', [UNRELATED_TEST]: ''};
    const SOURCE = {
        [FOO_INTERFACE]: 'interface FooServiceInterface\n{',
        [FOO]: '',
        [OTHER_FOO]: '',
        [FOO_USER]: 'use App\\Service\\Foo\\FooServiceInterface;',
        'app/Service/Bar/BarServiceInterface.php': 'interface BarServiceInterface extends BaseInterface\n{',
        'app/Service/Bar/BarService.php': '',
    };
    const select = (base, head, {source = {}, tests = TESTS, changedFiles = [], ...rest} = {}) => selectTests({
        changedFiles: [PROVIDER, ...changedFiles],
        map,
        now: NOW,
        repository: makeRepository({
            tests,
            source: Object.fromEntries(Object.entries({...SOURCE, [PROVIDER]: head, ...source}).filter(([, content]) => content !== null)),
            base: {[PROVIDER]: base},
            ...rest,
        }),
    });
    const expectFull = (selection, reason) => {
        expect(selection.mode).toBe(MODE_FULL);
        expect(selection.reason).toContain(reason);
    };

    it.each([
        ['an added binding', WITHOUT_FOO, WITH_FOO],
        ['a removed binding', WITH_FOO, WITHOUT_FOO],
        ['an added scoped binding', WITHOUT_FOO, WITH_FOO.replace(BIND_FOO, BIND_FOO.replace('bind', 'scoped'))],
        ['an added singleton binding', WITHOUT_FOO, WITH_FOO.replace(BIND_FOO, BIND_FOO.replace('bind', 'singleton'))],
        ['an added binding with a comment', WITHOUT_FOO, WITH_FOO.replace(BIND_FOO, `// Depends on Bar\n        ${BIND_FOO}`)],
        ['an added binding over several lines', WITHOUT_FOO, WITH_FOO.replace(BIND_FOO, BIND_FOO.replace('(', '(\n            ').replace(', ', ',\n            ').replace(')', ',\n        )'))],
        ['an added binding of aliased classes', WITHOUT_FOO, provider(
            [...BAR_IMPORTS, 'use App\\Service\\Foo\\FooService as Impl;', 'use App\\Service\\Foo\\FooServiceInterface as Contract;'],
            [BIND_BAR, '$this->app->bind(Contract::class, Impl::class);'],
        )],
        ['an added binding of fully qualified classes', WITHOUT_FOO, provider(
            BAR_IMPORTS,
            [BIND_BAR, '$this->app->bind(\\App\\Service\\Foo\\FooServiceInterface::class, \\App\\Service\\Foo\\FooService::class);'],
        )],
        ['an added binding below a condition', provider(BAR_IMPORTS, ['if ($x) {', '}', BIND_BAR]), provider([...BAR_IMPORTS, ...FOO_IMPORTS], ['if ($x) {', '}', BIND_FOO, BIND_BAR])],
    ])('selectTests_given_%s_returnsTheTestsAroundTheBoundClasses', (_, base, head) => {
        // Act
        const selection = select(base, head);

        // Assert
        expect(selection.mode).toBe(MODE_SELECTED);
        expect(selection.tests).toEqual([SMOKE_TEST, FOO_USER_TEST, FOO_TEST].sort());
    });

    it.each([
        ['another class in the binding', WITH_FOO.replaceAll('FooService;', 'OtherFooService;').replace('FooService::class);', 'OtherFooService::class);')],
        ['another class behind an unchanged binding line', WITH_FOO.replace('use App\\Service\\Foo\\FooService;', 'use App\\Service\\Foo\\OtherFooService as FooService;')],
    ])('selectTests_given_%s_returnsTheTestsOfTheOldAndTheNewClass', (_, head) => {
        // Act
        const selection = select(WITH_FOO, head);

        // Assert
        expect(selection.tests).toEqual([SMOKE_TEST, FOO_USER_TEST, FOO_TEST, OTHER_FOO_TEST].sort());
    });

    it('selectTests_givenDeletedImplementation_returnsTheTestsThatExecutedIt', () => {
        // Act
        const selection = select(
            WITH_FOO,
            WITH_FOO.replaceAll('FooService;', 'OtherFooService;').replace('FooService::class);', 'OtherFooService::class);'),
            {source: {[FOO]: null}, changedFiles: [FOO]},
        );

        // Assert
        expect(selection.tests).toEqual([SMOKE_TEST, FOO_USER_TEST, FOO_TEST, OTHER_FOO_TEST].sort());
        expect(selection.reasons[FOO_TEST]).toContain(`executes ${FOO}, whose binding in ${PROVIDER} changed`);
    });

    it('selectTests_givenBoundClassesNotInTheMap_returnsTheTestsThatNameThemAndTheSmokeTest', () => {
        // Arrange
        const newService = 'app/Service/New/NewService.php';
        const newInterface = 'app/Service/New/NewServiceInterface.php';
        const newTest = 'tests/Feature/Service/New/NewServiceTest.php';

        // Act
        const selection = select(WITHOUT_FOO, provider(
            [...BAR_IMPORTS, 'use App\\Service\\New\\NewService;', 'use App\\Service\\New\\NewServiceInterface;'],
            [BIND_BAR, '$this->app->bind(NewServiceInterface::class, NewService::class);'],
        ), {
            source: {[newService]: '', [newInterface]: 'interface NewServiceInterface\n{'},
            tests: {...TESTS, [newTest]: 'use App\\Service\\New\\NewServiceInterface;'},
        });

        // Assert
        expect(selection.tests).toEqual([SMOKE_TEST, newTest].sort());
    });

    it('selectTests_givenOnlyCommentsAndUnusedImportsChanged_returnsTheSmokeTestAndTheTestsOfTheProvider', () => {
        // Arrange
        const providerTest = 'tests/Unit/App/Providers/FooServiceProviderTest.php';

        // Act
        const selection = select(WITH_FOO, WITH_FOO.replace(BIND_FOO, `# Foo\n        /* Foo */ ${BIND_FOO}`).replace('\n\nclass', '\nuse App\\Unused;\n\nclass'), {
            tests: {...TESTS, [providerTest]: 'use App\\Providers\\FooServiceProvider;'},
        });

        // Assert
        expect(selection.tests).toEqual([SMOKE_TEST, providerTest].sort());
    });

    it('selectTests_givenTestMergedSinceTheMap_returnsItAlongsideTheTestsAroundTheBoundClasses', () => {
        // Arrange
        const mergedTest = 'tests/Feature/Service/New/MergedTest.php';

        // Act
        const selection = select(WITHOUT_FOO, WITH_FOO, {tests: {...TESTS, [mergedTest]: ''}, changedOnMaster: [mergedTest]});

        // Assert
        expect(selection.tests).toEqual([SMOKE_TEST, FOO_USER_TEST, FOO_TEST, mergedTest].sort());
    });

    it('selectTests_givenProviderChangedTogetherWithAnotherFile_returnsTheTestsOfBoth', () => {
        // Act
        const selection = select(WITHOUT_FOO, WITH_FOO, {changedFiles: ['app/Service/Bar/BarService.php']});

        // Assert
        expect(selection.tests).toEqual([SMOKE_TEST, FOO_USER_TEST, FOO_TEST, UNRELATED_TEST].sort());
    });

    it('selectTests_givenProviderChangedTogetherWithAGlobalFile_returnsFull', () => {
        // Act
        const selection = select(WITHOUT_FOO, WITH_FOO, {changedFiles: ['routes/web.php']});

        // Assert
        expectFull(selection, 'routes/web.php can affect every test');
    });

    it.each([
        ['a new provider', null, WITH_FOO],
        ['a deleted provider', WITH_FOO, null],
    ])('selectTests_given_%s_returnsFull', (_, base, head) => {
        // Act
        const selection = select(base, head);

        // Assert
        expectFull(selection, 'is a new or deleted provider');
    });

    it('selectTests_givenNoSmokeTest_returnsFull', () => {
        // Act
        const selection = select(WITHOUT_FOO, WITH_FOO, {tests: {[FOO_TEST]: ''}});

        // Assert
        expectFull(selection, `changed without ${SMOKE_TEST}`);
    });

    it.each([
        ['bind to scoped', 'bind', 'scoped'],
        ['bind to singleton', 'bind', 'singleton'],
        ['scoped to bind', 'scoped', 'bind'],
    ])('selectTests_givenLifetimeChangedFrom_%s_returnsFull', (_, from, to) => {
        // Act
        const selection = select(
            WITH_FOO.replace(BIND_FOO, BIND_FOO.replace('bind', from)),
            WITH_FOO.replace(BIND_FOO, BIND_FOO.replace('bind', to)),
        );

        // Assert
        expectFull(selection, 'changes the lifetime of App\\Service\\Foo\\FooServiceInterface');
    });

    it.each([
        ['a binding inside a condition', ['if (app()->runningUnitTests()) {', BIND_FOO, '}']],
        ['a binding behind a condition without braces', ['if (app()->runningUnitTests())', BIND_FOO]],
        ['a binding in an else branch without braces', ['if ($x) { $y(); } else', BIND_FOO]],
        ['a binding inside a loop', ['foreach ($x as $y) {', BIND_FOO, '}']],
        ['a contextual binding', ['$this->app->when(FooService::class)->needs(FooServiceInterface::class)->give(OtherFooService::class);']],
        ['a binding to a closure', ['$this->app->bind(FooServiceInterface::class, static fn() => new FooService());']],
        ['a binding inside a closure', ['$this->app->booted(function () {', BIND_FOO, '});']],
        ['a binding of one class to itself', ['$this->app->scoped(FooService::class);']],
        ['a binding with a third argument', ['$this->app->bind(FooServiceInterface::class, FooService::class, true);']],
        ['a conditional binding method', ['$this->app->bindIf(FooServiceInterface::class, FooService::class);']],
        ['a binding by string', ["$this->app->bind('foo', FooService::class);"]],
        ['a chained call on a binding', ['$this->app->bind(FooServiceInterface::class, FooService::class)->foo();']],
        ['another statement', ['$this->app->tag([FooService::class], \'foo\');']],
    ])('selectTests_givenAdded_%s_returnsFull', (_, statements) => {
        // Act
        const selection = select(WITHOUT_FOO, provider([...BAR_IMPORTS, ...FOO_IMPORTS], [BIND_BAR, ...statements]));

        // Assert
        expectFull(selection, 'changes more than plain interface bindings');
    });

    it.each([
        ['a condition', bind => ['if ($x) {', '$this->foo();', bind, '}']],
        ['a condition without braces', bind => ['if ($x)', bind]],
        ['an else branch without braces', bind => ['if ($x) { $this->foo(); } else', bind]],
        ['a loop', bind => ['foreach ($x as $y) {', '$this->foo();', bind, '}']],
        ['a closure', bind => ['$this->app->booted(function () {', bind, '});']],
        ['a chained call', bind => [bind.replace(';', '->foo();')]],
    ])('selectTests_givenAnotherClassBoundIn_%s_returnsFull', (_, wrap) => {
        // Arrange
        const imports = [...BAR_IMPORTS, ...FOO_IMPORTS, 'use App\\Service\\Foo\\OtherFooService;'];
        const bindOther = BIND_FOO.replace('FooService::class);', 'OtherFooService::class);');

        // Act
        const selection = select(provider(imports, [BIND_BAR, ...wrap(BIND_FOO)]), provider(imports, [BIND_BAR, ...wrap(bindOther)]));

        // Assert
        expectFull(selection, 'changes more than plain interface bindings');
    });

    it.each([
        ['an array of bindings', {members: 'public array $bindings = [FooServiceInterface::class => FooService::class];'}],
        ['a binding in boot', {boot: BIND_FOO}],
        ['a binding in another method', {members: `public function extra(): void { ${BIND_FOO} }`}],
    ])('selectTests_givenOutsideRegister_%s_returnsFull', (_, parts) => {
        // Act
        const selection = select(WITHOUT_FOO, provider([...BAR_IMPORTS, ...FOO_IMPORTS], [BIND_BAR], parts));

        // Assert
        expectFull(selection, 'changes more than plain interface bindings');
    });

    it.each([
        ['a grouped import', provider([...BAR_IMPORTS, 'use App\\Service\\Foo\\{FooService, FooServiceInterface};'], [BIND_BAR, BIND_FOO])],
        ['a function import', provider([...BAR_IMPORTS, ...FOO_IMPORTS, 'use function App\\foo;'], [BIND_BAR, BIND_FOO])],
        ['a constant import', provider([...BAR_IMPORTS, ...FOO_IMPORTS, 'use const App\\FOO;'], [BIND_BAR, BIND_FOO])],
        ['an early return', provider([...BAR_IMPORTS, ...FOO_IMPORTS], ['if (app()->runningUnitTests()) { return; }', BIND_BAR, BIND_FOO])],
        ['a condition closed by a keyword', provider([...BAR_IMPORTS, ...FOO_IMPORTS], ['if ($x):', BIND_BAR, BIND_FOO, 'endif;'])],
        ['one interface bound twice', provider([...BAR_IMPORTS, ...FOO_IMPORTS], [BIND_BAR, BIND_FOO, BIND_FOO.replace('FooService::class);', 'OtherFooService::class);')])],
        ['a second class in the file', `${WITH_FOO}\nclass Extra {}\n`],
        ['a heredoc', provider([...BAR_IMPORTS, ...FOO_IMPORTS], [`$x = <<<X\n${BIND_BAR}\nX;`, BIND_FOO])],
        ['a closing tag in a comment', provider([...BAR_IMPORTS, ...FOO_IMPORTS], [BIND_BAR, `// ?> ${BIND_FOO}`])],
    ])('selectTests_givenProviderHolding_%s_returnsFull', (_, content) => {
        // Act
        const introduced = select(WITHOUT_FOO, content);
        const present = select(content, `${content}\n`);

        // Assert
        expectFull(introduced, 'is not a provider whose bindings can be read');
        expectFull(present, 'is not a provider whose bindings can be read');
    });

    it('selectTests_givenImportThatChangesAClassOutsideTheBindings_returnsFull', () => {
        // Arrange
        const base = provider([...FOO_IMPORTS, 'use App\\View\\FooComposer;'], [BIND_FOO], {boot: "view()->composer('*', FooComposer::class);"});

        // Act
        const selection = select(base, base.replace('App\\View\\FooComposer', 'App\\View\\Other\\FooComposer'));

        // Assert
        expectFull(selection, 'changes more than plain interface bindings');
    });

    it('selectTests_givenRemovedImportOfAClassOutsideTheBindings_returnsFull', () => {
        // Arrange
        const base = provider([...FOO_IMPORTS, 'use App\\View\\FooComposer;'], [BIND_FOO], {boot: "view()->composer('*', FooComposer::class);"});

        // Act
        const selection = select(base, base.replace('use App\\View\\FooComposer;', ''));

        // Assert
        expectFull(selection, 'changes more than plain interface bindings');
    });

    it('selectTests_givenBindingMovedPastOtherCode_returnsFull', () => {
        // Arrange
        const imports = [...BAR_IMPORTS, ...FOO_IMPORTS];

        // Act
        const selection = select(provider(imports, [BIND_FOO, '$this->foo();']), provider(imports, ['$this->foo();', BIND_FOO]));

        // Assert
        expectFull(selection, 'moves the binding of App\\Service\\Foo\\FooServiceInterface past other code');
    });

    it('selectTests_givenBindingsReordered_returnsOnlyTheSmokeTest', () => {
        // Arrange
        const imports = [...BAR_IMPORTS, ...FOO_IMPORTS];

        // Act
        const selection = select(provider(imports, [BIND_FOO, BIND_BAR]), provider(imports, [BIND_BAR, BIND_FOO]));

        // Assert
        expect(selection.tests).toEqual([SMOKE_TEST]);
    });

    it.each([
        ['a type', 'FooServiceInterface::class'],
        ['a string', "'App\\\\Service\\\\Foo\\\\FooServiceInterface'"],
    ])('selectTests_givenBoundInterfaceUsedElsewhereInTheProviderAs_%s_returnsFull', (_, usage) => {
        // Arrange
        const boot = `$this->app->make(${usage});`;

        // Act
        const selection = select(provider([...BAR_IMPORTS, ...FOO_IMPORTS], [BIND_BAR], {boot}), provider([...BAR_IMPORTS, ...FOO_IMPORTS], [BIND_BAR, BIND_FOO], {boot}));

        // Assert
        expectFull(selection, 'also uses App\\Service\\Foo\\FooServiceInterface outside its plain interface bindings');
    });

    it('selectTests_givenBoundInterfaceAnotherBindingResolvesTo_returnsFull', () => {
        // Arrange
        const imports = [...BAR_IMPORTS, ...FOO_IMPORTS];
        const chained = '$this->app->bind(BarServiceInterface::class, FooServiceInterface::class);';

        // Act
        const selection = select(provider(imports, [chained]), provider(imports, [chained, BIND_FOO]));

        // Assert
        expectFull(selection, 'which another binding resolves to');
    });

    it.each([
        ['another provider', {source: {'app/Providers/BarServiceProvider.php': 'use App\\Service\\Foo\\FooServiceInterface;'}}, 'app/Providers/BarServiceProvider.php'],
        ['a view', {unrecorded: {'resources/views/foo.blade.php': "app('App\\Service\\Foo\\FooServiceInterface')"}}, 'resources/views/foo.blade.php'],
    ])('selectTests_givenBoundInterfaceUsedBy_%s_returnsFull', (_, options, user) => {
        // Act
        const selection = select(WITHOUT_FOO, WITH_FOO, options);

        // Assert
        expectFull(selection, `which ${user} uses`);
    });

    it.each([
        ['an implementation outside the application', provider([...BAR_IMPORTS, 'use Vendor\\FooService;', FOO_IMPORTS[1]], [BIND_BAR, BIND_FOO]), {}, 'binds Vendor\\FooService, which has no file under app/'],
        ['an implementation without a file', WITH_FOO, {source: {[FOO]: null}}, 'binds App\\Service\\Foo\\FooService, which has no file under app/'],
        ['a class in place of the interface', WITH_FOO, {source: {[FOO_INTERFACE]: 'class FooServiceInterface\n{'}}, 'which is not an interface'],
    ])('selectTests_givenAddedBindingOf_%s_returnsFull', (_, head, options, reason) => {
        // Act
        const selection = select(WITHOUT_FOO, head, options);

        // Assert
        expectFull(selection, reason);
    });

    describe('that changed on master since the map', () => {
        const selectFoo = providerContent => selectTests({
            changedFiles: [FOO],
            map,
            now: NOW,
            repository: makeRepository({tests: TESTS, source: {...SOURCE, [PROVIDER]: providerContent}, changedOnMaster: [PROVIDER]}),
        });

        it('selectTests_givenChangedClassInAPlainBinding_returnsTheTestsAroundThatBinding', () => {
            // Act
            const selection = selectFoo(WITH_FOO);

            // Assert
            expect(selection.tests).toEqual([FOO_USER_TEST, FOO_TEST].sort());
        });

        it.each([
            ['another statement', provider(FOO_IMPORTS, [BIND_FOO, '$this->app->scoped(FooService::class);'])],
            ['a binding of a class outside the application', provider([FOO_IMPORTS[0], 'use Vendor\\FooServiceInterface;'], [BIND_FOO])],
        ])('selectTests_givenChangedClassIn_%s_returnsEveryTestThatExecutesTheProvider', (_, content) => {
            // Act
            const selection = selectFoo(content);

            // Assert
            expect(selection.tests).toEqual([FOO_USER_TEST, FOO_TEST, OTHER_FOO_TEST, UNRELATED_TEST].sort());
        });
    });

    it('selectTests_givenTheRepositorysSmokeTest_hasItWhereTheSelectorLooks', () => {
        // Act
        const exists = fs.existsSync(path.join(rootDir, SMOKE_TEST));

        // Assert
        expect(exists).toBe(true);
    });

    it.each(['KeystoneGuruServiceProvider', 'RepositoryServiceProvider', 'PathFindingServiceProvider'])('selectTests_givenBindingAddedToTheRealProvider_%s_returnsASelection', name => {
        // Arrange
        const file = `app/Providers/${name}.php`;
        const base = fs.readFileSync(path.join(rootDir, file), 'utf8');
        const register = 'public function register(): void\n    {\n';
        const head = base.replace(register, `${register}        $this->app->bind(\\App\\Service\\Foo\\FooServiceInterface::class, \\App\\Service\\Foo\\FooService::class);\n`);

        // Act
        const selection = selectTests({
            changedFiles: [file],
            map,
            now: NOW,
            repository: makeRepository({tests: TESTS, source: {...SOURCE, [file]: head}, base: {[file]: base}}),
        });

        // Assert
        expect(selection.tests).toEqual([SMOKE_TEST, FOO_USER_TEST, FOO_TEST].sort());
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
