<?php

namespace Tests\Feature\Service\CombatLog;

use App\Models\CombatLog\CombatLogAnalyze;
use App\Models\CombatLog\CombatLogAnalyzeStatus;
use App\Models\CombatLog\ParsedCombatLog;
use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Repositories\Interfaces\CombatLog\ParsedCombatLogRepositoryInterface;
use App\Service\CombatLog\CombatLogAffixGroupResolver;
use App\Service\CombatLog\CombatLogDataExtractionService;
use App\Service\CombatLog\CombatLogGameVersionResolver;
use App\Service\CombatLog\CombatLogServiceInterface;
use App\Service\CombatLog\DataExtractors\DataExtractorFactoryInterface;
use App\Service\CombatLog\DataExtractors\DataExtractorInterface;
use App\Service\CombatLog\DataExtractors\FileDataExtractorInterface;
use App\Service\CombatLog\DataExtractors\FixedDataExtractorFactory;
use App\Service\CombatLog\Dtos\CombatLogRunContext;
use App\Service\CombatLog\Dtos\CombatLogRunContextInterface;
use App\Service\CombatLog\Dtos\DataExtraction\DataExtractionCurrentDungeon;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use App\Service\CombatLog\Logging\CombatLogDataExtractionServiceLoggingInterface;
use ArrayObject;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use RuntimeException;
use Tests\Fixtures\Traits\CreatesParseCountingCombatLogService;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\SpecialEvents\EncounterStart\EncounterStartInterface;

#[Group('CombatLog')]
#[Group('CombatLogDataExtractionService')]
final class CombatLogDataExtractionServiceTest extends PublicTestCase
{
    use CreatesParseCountingCombatLogService;

    /**
     * @throws Exception
     */
    #[Test]
    #[Group(Tier::FULL)]
    public function extractDataAsync_givenVerifyFailure_storesErrorStatusAndMessage(): void
    {
        // Arrange
        $combatLogAnalyze = null;

        try {
            $combatLogAnalyze = CombatLogAnalyze::create([
                'combat_log_path'   => sprintf('/tmp/verify-failure-%d.txt', random_int(1, PHP_INT_MAX)),
                'percent_completed' => 0,
                'status'            => CombatLogAnalyzeStatus::Queued,
            ]);

            $combatLogService = $this->createMockPublic(CombatLogServiceInterface::class);
            $combatLogService->expects($this->once())
                ->method('countCombatLogLines')
                ->willThrowException(new InvalidArgumentException('File is not a valid .zip file'));
            $combatLogService->expects($this->never())
                ->method('parseCombatLog');

            $service = $this->createService($combatLogService);

            // Act
            $result = $service->extractDataAsync($combatLogAnalyze->combat_log_path, $combatLogAnalyze);

            // Assert
            $this->assertNull($result);
            $combatLogAnalyze->refresh();
            $this->assertSame(CombatLogAnalyzeStatus::Error, $combatLogAnalyze->status);
            $this->assertSame('Unable to verify combat log: File is not a valid .zip file', $combatLogAnalyze->error);
        } finally {
            $combatLogAnalyze?->delete();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group(Tier::FULL)]
    public function extractDataAsync_givenProcessingFailure_storesErrorStatusAndMessage(): void
    {
        // Arrange
        $combatLogAnalyze = null;

        try {
            $combatLogAnalyze = CombatLogAnalyze::create([
                'combat_log_path'   => sprintf('/tmp/processing-failure-%d.txt', random_int(1, PHP_INT_MAX)),
                'percent_completed' => 0,
                'status'            => CombatLogAnalyzeStatus::Queued,
            ]);

            $combatLogService = $this->createMockPublic(CombatLogServiceInterface::class);
            $combatLogService->method('countCombatLogLines')->willReturn(42);
            $combatLogService->expects($this->once())
                ->method('parseCombatLog')
                ->willThrowException(new RuntimeException('Malformed GUID'));

            $service = $this->createService($combatLogService);

            // Act
            $result = $service->extractDataAsync($combatLogAnalyze->combat_log_path, $combatLogAnalyze);

            // Assert
            $this->assertNull($result);
            $combatLogAnalyze->refresh();
            $this->assertSame(CombatLogAnalyzeStatus::Error, $combatLogAnalyze->status);
            $this->assertSame('Unable to process combat log: Malformed GUID', $combatLogAnalyze->error);
        } finally {
            $combatLogAnalyze?->delete();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group(Tier::FULL)]
    public function extractDataAsync_givenValidCombatLog_parsesTheCombatLogOnce(): void
    {
        // Arrange
        $combatLogPath    = tempnam(sys_get_temp_dir(), 'combatlog_test_');
        $combatLogAnalyze = null;

        try {
            file_put_contents($combatLogPath, implode(PHP_EOL, [
                '5/13 16:22:53.381  COMBAT_LOG_VERSION,20,ADVANCED_LOG_ENABLED,1,BUILD_VERSION,10.1.0,PROJECT_ID,1',
                '5/13 16:22:53.381  ZONE_CHANGE,657,"The Vortex Pinnacle",23',
                '5/13 16:22:53.381  MAP_CHANGE,325,"The Vortex Pinnacle",-111.332031,-1457.150024,1107.791016,-910.934998',
            ]) . PHP_EOL);

            $combatLogAnalyze = CombatLogAnalyze::create([
                'combat_log_path'   => $combatLogPath,
                'percent_completed' => 0,
                'status'            => CombatLogAnalyzeStatus::Queued,
            ]);

            $parsedFilePaths = new ArrayObject();
            $service         = $this->createService($this->createParseCountingCombatLogService($parsedFilePaths));

            // Act
            $result = $service->extractDataAsync($combatLogPath, $combatLogAnalyze);

            // Assert
            $this->assertNotNull($result);
            $this->assertSame([$combatLogPath], $parsedFilePaths->getArrayCopy());
            $combatLogAnalyze->refresh();
            $this->assertSame(CombatLogAnalyzeStatus::Completed, $combatLogAnalyze->status);
            $this->assertSame(100, $combatLogAnalyze->percent_completed);
        } finally {
            $combatLogAnalyze?->delete();
            ParsedCombatLog::query()->where('combat_log_path', $combatLogPath)->delete();
            if (file_exists($combatLogPath)) {
                unlink($combatLogPath);
            }
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group(Tier::FULL)]
    public function extractData_givenSegmentsJoinedIntoOneFile_keepsTheKeyLevelPastTheNextSegmentHeader(): void
    {
        // Arrange
        $combatLogPath = tempnam(sys_get_temp_dir(), 'combatlog_test_');

        try {
            $dungeon = Dungeon::query()->where('challenge_mode_id', '>', 0)->firstOrFail();
            $header  = static fn(int $segmentId, string $segmentType): string => sprintf(
                '11/25/2026 09:54:06.4591  RIO_LOG_VERSION,1,SEGMENT_TYPE,mplus_%1$s,APP_VERSION,5.0.9,PROCESSOR_VERSION,1,PLATFORM,win32,INSTANCE_ID,%2$d,DUNGEON_ID,%3$d,SEGMENT_ID,%4$d,CORRELATION_ID,abc,CHALLENGE_MODE_STARTED_AT,1795596846353,TYPE,%1$s,CLIENT_SESSION_ID,b328ed5f,COMBAT_LOG_VERSION,22,ADVANCED_LOG_ENABLED,1,BUILD_VERSION,12.1.5,PROJECT_ID,1',
                $segmentType,
                $dungeon->map_id,
                $dungeon->challenge_mode_id,
                $segmentId,
            );
            file_put_contents($combatLogPath, implode(PHP_EOL, [
                $header(1, 'trash'),
                sprintf('11/25/2026 09:54:06.4591  CHALLENGE_MODE_START,"Dungeon",%d,%d,12,[10,9,147]', $dungeon->map_id, $dungeon->challenge_mode_id),
                $header(2, 'boss'),
                sprintf('11/25/2026 09:59:51.1601  ENCOUNTER_START,3285,"Boss",8,5,%d', $dungeon->map_id),
            ]) . PHP_EOL);

            $keyLevels = new ArrayObject();
            $extractor = new class($keyLevels) implements DataExtractorInterface {
                /**
                 * @param ArrayObject<int, int|null> $keyLevels
                 */
                public function __construct(private readonly ArrayObject $keyLevels)
                {
                }

                public function beforeExtract(ExtractedDataResult $result, string $combatLogFilePath): void
                {
                }

                public function extractData(ExtractedDataResult $result, DataExtractionCurrentDungeon $currentDungeon, BaseEvent $parsedEvent): void
                {
                    if ($parsedEvent instanceof EncounterStartInterface) {
                        $this->keyLevels->append($currentDungeon->keyLevel);
                    }
                }

                public function afterExtract(ExtractedDataResult $result, string $combatLogFilePath): void
                {
                }
            };

            $service = $this->createServiceWithExtractor($extractor);

            // Act
            $service->extractData($combatLogPath, true);

            // Assert
            $this->assertSame([12], $keyLevels->getArrayCopy());
        } finally {
            if (file_exists($combatLogPath)) {
                unlink($combatLogPath);
            }
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group(Tier::FULL)]
    public function extractData_givenAFileDataExtractor_handsItTheFileAndRunContextInsteadOfTheLines(): void
    {
        // Arrange
        $combatLogPath = tempnam(sys_get_temp_dir(), 'combatlog_test_');

        try {
            $dungeon = Dungeon::query()->where('challenge_mode_id', '>', 0)->firstOrFail();
            file_put_contents($combatLogPath, implode(PHP_EOL, [
                '11/25/2026 09:54:06.4591  COMBAT_LOG_VERSION,22,ADVANCED_LOG_ENABLED,1,BUILD_VERSION,12.1.5,PROJECT_ID,1',
                sprintf('11/25/2026 09:54:06.4591  CHALLENGE_MODE_START,"Dungeon",%d,%d,12,[10,9,147]', $dungeon->map_id, $dungeon->challenge_mode_id),
                sprintf('11/25/2026 09:59:51.1601  ENCOUNTER_START,3285,"Boss",8,5,%d', $dungeon->map_id),
            ]) . PHP_EOL);

            $calls     = new ArrayObject();
            $extractor = new class($calls) implements DataExtractorInterface, FileDataExtractorInterface {
                /**
                 * @param ArrayObject<int, string> $calls
                 */
                public function __construct(private readonly ArrayObject $calls)
                {
                }

                public function beforeExtract(ExtractedDataResult $result, string $combatLogFilePath): void
                {
                    $this->calls->append('beforeExtract');
                }

                public function extractData(ExtractedDataResult $result, DataExtractionCurrentDungeon $currentDungeon, BaseEvent $parsedEvent): void
                {
                    $this->calls->append('extractData');
                }

                public function extractFile(ExtractedDataResult $result, string $combatLogFilePath, ?CombatLogRunContextInterface $runContext): void
                {
                    $this->calls->append(sprintf('extractFile %s %d', basename($combatLogFilePath), $runContext?->getKeyLevel()));
                }

                public function afterExtract(ExtractedDataResult $result, string $combatLogFilePath): void
                {
                    $this->calls->append('afterExtract');
                }
            };

            $service = $this->createServiceWithExtractor($extractor);

            // Act
            $service->extractData($combatLogPath, true, null, new CombatLogRunContext(14, [10, 9]));

            // Assert
            $this->assertSame(['beforeExtract', sprintf('extractFile %s 14', basename($combatLogPath)), 'afterExtract'], $calls->getArrayCopy());
        } finally {
            if (file_exists($combatLogPath)) {
                unlink($combatLogPath);
            }
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group(Tier::FULL)]
    #[DataProvider('extractData_givenLogOfDungeon_resolvesDungeonAndGameVersion_dataProvider')]
    public function extractData_givenLogOfDungeon_resolvesDungeonAndRecordsGameVersion(
        string  $versionHeader,
        int     $mapId,
        string  $expectedDungeonKey,
        ?string $expectedGameVersionKey,
    ): void {
        // Arrange
        $combatLogPath = tempnam(sys_get_temp_dir(), 'combatlog_test_');
        /** @var ArrayObject<string, string|int|null> $seen */
        $seen = new ArrayObject();

        try {
            file_put_contents($combatLogPath, implode(PHP_EOL, [
                $versionHeader,
                sprintf('5/13 16:22:53.381  ZONE_CHANGE,%d,"Dungeon",23', $mapId),
            ]) . PHP_EOL);

            $extractor = new class($seen) implements DataExtractorInterface {
                /**
                 * @param ArrayObject<string, string|int|null> $seen
                 */
                public function __construct(private readonly ArrayObject $seen)
                {
                }

                public function beforeExtract(ExtractedDataResult $result, string $combatLogFilePath): void
                {
                }

                public function extractData(ExtractedDataResult $result, DataExtractionCurrentDungeon $currentDungeon, BaseEvent $parsedEvent): void
                {
                    $this->seen['dungeonKey']    = $currentDungeon->dungeon->key;
                    $this->seen['gameVersionId'] = $result->getGameVersionId();
                }

                public function afterExtract(ExtractedDataResult $result, string $combatLogFilePath): void
                {
                }
            };

            $service = $this->createServiceWithExtractor($extractor);

            // Act
            $service->extractData($combatLogPath);

            // Assert
            $expectedGameVersionId = $expectedGameVersionKey === null ? null : GameVersion::ALL[$expectedGameVersionKey];
            $this->assertSame($expectedDungeonKey, $seen['dungeonKey'] ?? null);
            $this->assertSame($expectedGameVersionId, $seen['gameVersionId'] ?? null);
            $this->assertSame(
                $expectedGameVersionId,
                ParsedCombatLog::query()->where('combat_log_path', $combatLogPath)->firstOrFail()->game_version_id,
            );
        } finally {
            ParsedCombatLog::query()->where('combat_log_path', $combatLogPath)->delete();
            if (file_exists($combatLogPath)) {
                unlink($combatLogPath);
            }
        }
    }

    /**
     * @return array<string, array{string, int, string, string|null}>
     */
    public static function extractData_givenLogOfDungeon_resolvesDungeonAndGameVersion_dataProvider(): array
    {
        $header = static fn(int $version, string $build, int $projectId): string => sprintf(
            '5/13 16:22:53.381  COMBAT_LOG_VERSION,%d,ADVANCED_LOG_ENABLED,1,BUILD_VERSION,%s,PROJECT_ID,%d',
            $version,
            $build,
            $projectId,
        );
        $retail         = $header(22, '12.1.5', 1);
        $mistsClassic   = $header(22, '5.5.1', 19);
        $classicEra     = $header(9, '1.15.7', 2);
        $unknownProject = $header(22, '12.1.5', 99);

        return [
            'retail log, dungeon in retail and mop'                          => [$retail, 960, 'templeofthejadeserpent', GameVersion::GAME_VERSION_RETAIL],
            'mists classic log, dungeon in retail and mop'                   => [$mistsClassic, 960, 'templeofthejadeserpent', GameVersion::GAME_VERSION_MOP],
            'classic era log, classic-only dungeon'                          => [$classicEra, 48, 'blackfathom_deeps', GameVersion::GAME_VERSION_CLASSIC_ERA],
            'classic era log, map shared with retail'                        => [$classicEra, 533, 'naxxramas_classic', GameVersion::GAME_VERSION_CLASSIC_ERA],
            'retail log, map shared with classic era'                        => [$retail, 533, 'naxxramas', GameVersion::GAME_VERSION_RETAIL],
            'classic era project, ruins of ahnqiraj in classic era and sod'  => [$classicEra, 509, 'ruins_of_ahnqiraj_classic', null],
            'classic era project, temple of ahnqiraj in classic era and sod' => [$classicEra, 531, 'temple_of_ahnqiraj_classic', null],
            'classic era project, gnomeregan map in classic era and sod'     => [$classicEra, 90, 'gnomeregan', null],
            'classic era project, season of discovery dungeon'               => [$classicEra, 2875, 'karazhan_crypts', GameVersion::GAME_VERSION_SOD],
            'unknown project'                                                => [$unknownProject, 960, 'templeofthejadeserpent', null],
        ];
    }

    #[Test]
    public function extractData_givenOnlyFileDataExtractors_reportsTheVersionsWithoutParsingTheLines(): void
    {
        // Arrange
        $combatLogPath = '/tmp/only-file-data-extractors.txt';
        $calls         = new ArrayObject();
        $extractor     = new class($calls) implements DataExtractorInterface, FileDataExtractorInterface {
            /**
             * @param ArrayObject<int, string> $calls
             */
            public function __construct(private readonly ArrayObject $calls)
            {
            }

            public function beforeExtract(ExtractedDataResult $result, string $combatLogFilePath): void
            {
            }

            public function extractData(ExtractedDataResult $result, DataExtractionCurrentDungeon $currentDungeon, BaseEvent $parsedEvent): void
            {
            }

            public function extractFile(ExtractedDataResult $result, string $combatLogFilePath, ?CombatLogRunContextInterface $runContext): void
            {
                $this->calls->append('extractFile');
            }

            public function afterExtract(ExtractedDataResult $result, string $combatLogFilePath): void
            {
            }
        };

        $combatLogService = $this->createMockPublic(CombatLogServiceInterface::class);
        $combatLogService->expects($this->never())
            ->method('parseCombatLog');
        $combatLogService->expects($this->once())
            ->method('reportUnregisteredCombatLogVersions')
            ->with($combatLogPath);

        /** @var Collection<int, DataExtractorInterface> $extractors */
        $extractors = collect([$extractor]);
        $service    = new CombatLogDataExtractionService(
            $combatLogService,
            app(CombatLogAffixGroupResolver::class),
            app(ParsedCombatLogRepositoryInterface::class),
            $this->createStubPublic(CombatLogDataExtractionServiceLoggingInterface::class),
            new FixedDataExtractorFactory($extractors),
            app(CombatLogGameVersionResolver::class),
        );

        // Act
        $service->extractData($combatLogPath, true);

        // Assert
        $this->assertSame(['extractFile'], $calls->getArrayCopy());
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group(Tier::FULL)]
    public function extractData_givenOnlyFileDataExtractorsWithoutForce_marksTheFileParsedAndSkipsItTheSecondTime(): void
    {
        // Arrange
        $combatLogPath = sprintf('/tmp/only-file-data-extractors-%d.txt', random_int(1, PHP_INT_MAX));
        $extractor     = new class implements DataExtractorInterface, FileDataExtractorInterface {
            public function beforeExtract(ExtractedDataResult $result, string $combatLogFilePath): void
            {
            }

            public function extractData(ExtractedDataResult $result, DataExtractionCurrentDungeon $currentDungeon, BaseEvent $parsedEvent): void
            {
            }

            public function extractFile(ExtractedDataResult $result, string $combatLogFilePath, ?CombatLogRunContextInterface $runContext): void
            {
            }

            public function afterExtract(ExtractedDataResult $result, string $combatLogFilePath): void
            {
            }
        };

        $combatLogService = $this->createMockPublic(CombatLogServiceInterface::class);
        $combatLogService->expects($this->never())
            ->method('parseCombatLog');
        $combatLogService->expects($this->once())
            ->method('reportUnregisteredCombatLogVersions')
            ->with($combatLogPath);

        /** @var Collection<int, DataExtractorInterface> $extractors */
        $extractors = collect([$extractor]);
        $service    = new CombatLogDataExtractionService(
            $combatLogService,
            app(CombatLogAffixGroupResolver::class),
            app(ParsedCombatLogRepositoryInterface::class),
            $this->createStubPublic(CombatLogDataExtractionServiceLoggingInterface::class),
            new FixedDataExtractorFactory($extractors),
            app(CombatLogGameVersionResolver::class),
        );

        try {
            // Act
            $firstResult  = $service->extractData($combatLogPath);
            $secondResult = $service->extractData($combatLogPath);

            // Assert
            $this->assertNotNull($firstResult);
            $this->assertNull($secondResult);
            $this->assertSame(1, ParsedCombatLog::query()->where('combat_log_path', $combatLogPath)->count());
        } finally {
            ParsedCombatLog::query()->where('combat_log_path', $combatLogPath)->delete();
        }
    }

    /**
     * @throws Exception
     */
    private function createService(CombatLogServiceInterface $combatLogService): CombatLogDataExtractionService
    {
        $dataExtractorFactory = $this->createStubPublic(DataExtractorFactoryInterface::class);
        $dataExtractorFactory->method('createExtractors')->willReturn(collect());

        return new CombatLogDataExtractionService(
            $combatLogService,
            app(CombatLogAffixGroupResolver::class),
            app(ParsedCombatLogRepositoryInterface::class),
            $this->createStubPublic(CombatLogDataExtractionServiceLoggingInterface::class),
            $dataExtractorFactory,
            app(CombatLogGameVersionResolver::class),
        );
    }

    /**
     * @throws Exception
     */
    private function createServiceWithExtractor(DataExtractorInterface $extractor): CombatLogDataExtractionService
    {
        /** @var Collection<int, DataExtractorInterface> $extractors */
        $extractors = collect([$extractor]);

        return new CombatLogDataExtractionService(
            app(CombatLogServiceInterface::class),
            app(CombatLogAffixGroupResolver::class),
            app(ParsedCombatLogRepositoryInterface::class),
            $this->createStubPublic(CombatLogDataExtractionServiceLoggingInterface::class),
            new FixedDataExtractorFactory($extractors),
            app(CombatLogGameVersionResolver::class),
        );
    }
}
