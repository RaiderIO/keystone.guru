<?php

namespace Tests\Unit\App\Service\CombatLog;

use App\Service\CombatLog\CombatLogService;
use App\Service\CombatLog\CombatLogServiceInterface;
use App\Service\CombatLog\Exceptions\CombatLogParseException;
use App\Service\CombatLog\Logging\CombatLogServiceLoggingInterface;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RedisException;
use RuntimeException;
use Tests\Fixtures\LoggingFixtures;
use Tests\TestCases\PublicTestCase;
use Throwable;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\CombatLogEntry;
use Wotuu\WowCombatLog\CombatLogVersion;
use ZipArchive;

#[Group('CombatLogService')]
final class CombatLogServiceTest extends PublicTestCase
{
    private const string PARSABLE_LINE = '6/11/2026 22:21:11.5382  ZONE_CHANGE,658,"Pit of Saron",23';

    private const string UNPARSABLE_LINE = 'this is not a combat log line';

    #[Test]
    public function extractCombatLog_givenZipWithDifferingInnerName_returnsPathToActualEntry(): void
    {
        // Arrange — the inner entry name does not match the outer (temp) file name, as happens when a
        // segment download is saved under a generated name such as run_0_segment_1.zip.
        $contents     = "COMBAT_LOG_VERSION,21\nZONE_CHANGE,1234\n";
        $innerEntry   = sprintf('WoWCombatLog-%d.txt', random_int(1, PHP_INT_MAX));
        $zipFilePath  = sprintf('%s/run_0_segment_%d.zip', sys_get_temp_dir(), random_int(1, PHP_INT_MAX));
        $expectedPath = sprintf('/tmp/%s', $innerEntry);

        $zip = new ZipArchive();
        $zip->open($zipFilePath, ZipArchive::CREATE);
        $zip->addFromString($innerEntry, $contents);
        $zip->close();

        $extractedFilePath = null;

        try {
            /** @var CombatLogServiceInterface $combatLogService */
            $combatLogService = app(CombatLogServiceInterface::class);

            // Act
            $extractedFilePath = $combatLogService->extractCombatLog($zipFilePath);

            // Assert
            $this->assertSame($expectedPath, $extractedFilePath);
            $this->assertFileExists($extractedFilePath);
            $this->assertSame($contents, file_get_contents($extractedFilePath));
        } finally {
            if (file_exists($zipFilePath)) {
                unlink($zipFilePath);
            }
            if ($extractedFilePath !== null && file_exists($extractedFilePath)) {
                unlink($extractedFilePath);
            }
        }
    }

    #[Test]
    public function extractCombatLog_givenNonZipFile_returnsNull(): void
    {
        // Arrange — plain text files (such as the already-decompressed Raider.IO segments) are parsed as-is.
        $txtFilePath = sprintf('%s/keystone_test_combatlog_%d.txt', sys_get_temp_dir(), random_int(1, PHP_INT_MAX));
        file_put_contents($txtFilePath, "COMBAT_LOG_VERSION,21\nZONE_CHANGE,1234\n");

        try {
            /** @var CombatLogServiceInterface $combatLogService */
            $combatLogService = app(CombatLogServiceInterface::class);

            // Act
            $extractedFilePath = $combatLogService->extractCombatLog($txtFilePath);

            // Assert
            $this->assertNull($extractedFilePath);
        } finally {
            if (file_exists($txtFilePath)) {
                unlink($txtFilePath);
            }
        }
    }

    #[Test]
    public function parseCombatLog_givenCallbackThrowsRedisException_rethrowsUnwrapped(): void
    {
        // Arrange — a dropped Redis/Valkey connection mid-parse (#3791) is a transient infra failure, not an
        // unparsable line. It must propagate as-is (not wrapped in CombatLogParseException) so the caller's
        // retry logic applies instead of the blip being recorded as a permanent parse failure.
        $filePath = sprintf('%s/keystone_test_combatlog_%d.txt', sys_get_temp_dir(), random_int(1, PHP_INT_MAX));
        file_put_contents($filePath, "COMBAT_LOG_VERSION,21\nZONE_CHANGE,1234\n");

        try {
            /** @var CombatLogServiceInterface $combatLogService */
            $combatLogService = app(CombatLogServiceInterface::class);

            // Assert
            $this->expectException(RedisException::class);
            $this->expectExceptionMessage('read error on connection to tcp://ksg-valkey:6379');

            // Act
            $combatLogService->parseCombatLog($filePath, function (): void {
                throw new RedisException('read error on connection to tcp://ksg-valkey:6379');
            });
        } finally {
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }
    }

    #[Test]
    public function parseCombatLog_givenCallbackThrowsOtherException_wrapsInCombatLogParseException(): void
    {
        // Arrange — genuine parse errors are still wrapped so the failing line/number can be recorded.
        $filePath = sprintf('%s/keystone_test_combatlog_%d.txt', sys_get_temp_dir(), random_int(1, PHP_INT_MAX));
        file_put_contents($filePath, "COMBAT_LOG_VERSION,21\nZONE_CHANGE,1234\n");

        try {
            /** @var CombatLogServiceInterface $combatLogService */
            $combatLogService = app(CombatLogServiceInterface::class);

            // Assert
            $this->expectException(CombatLogParseException::class);

            // Act
            $combatLogService->parseCombatLog($filePath, function (): void {
                throw new InvalidArgumentException('Unbalanced quotes');
            });
        } finally {
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }
    }

    #[Test]
    public function parseCombatLog_givenCallbackThrowsOnALine_reportsThatLineAndItsNumber(): void
    {
        // Arrange
        $filePath = sprintf('%s/keystone_test_combatlog_%d.txt', sys_get_temp_dir(), random_int(1, PHP_INT_MAX));
        file_put_contents($filePath, "COMBAT_LOG_VERSION,21\nZONE_CHANGE,1234\n");

        $parseException = null;

        try {
            /** @var CombatLogServiceInterface $combatLogService */
            $combatLogService = app(CombatLogServiceInterface::class);

            // Act
            try {
                $combatLogService->parseCombatLog($filePath, function (int $combatLogVersion, bool $advancedLoggingEnabled, string $rawEvent): void {
                    if (str_starts_with($rawEvent, 'ZONE_CHANGE')) {
                        throw new InvalidArgumentException('Unbalanced quotes');
                    }
                });
            } catch (CombatLogParseException $exception) {
                $parseException = $exception;
            }

            // Assert
            $this->assertNotNull($parseException);
            $this->assertSame(2, $parseException->lineNumber);
            $this->assertSame('ZONE_CHANGE,1234', $parseException->rawLine);
            $this->assertSame('Unbalanced quotes', $parseException->getMessage());
            $this->assertSame(InvalidArgumentException::class, $parseException->getOriginalExceptionClass());
        } finally {
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }
    }

    #[Test]
    public function parseCombatLog_givenZip_removesTheExtractedFileAfterwards(): void
    {
        // Arrange
        $innerEntry    = sprintf('WoWCombatLog-%d.txt', random_int(1, PHP_INT_MAX));
        $zipFilePath   = sprintf('%s/run_0_segment_%d.zip', sys_get_temp_dir(), random_int(1, PHP_INT_MAX));
        $extractedPath = sprintf('/tmp/%s', $innerEntry);

        $zip = new ZipArchive();
        $zip->open($zipFilePath, ZipArchive::CREATE);
        $zip->addFromString($innerEntry, "COMBAT_LOG_VERSION,21\nZONE_CHANGE,1234\n");
        $zip->close();

        $parsedLines = [];

        try {
            /** @var CombatLogServiceInterface $combatLogService */
            $combatLogService = app(CombatLogServiceInterface::class);

            // Act
            $combatLogService->parseCombatLog($zipFilePath, function (int $combatLogVersion, bool $advancedLoggingEnabled, string $rawEvent) use (&$parsedLines): void {
                $parsedLines[] = trim($rawEvent);
            });

            // Assert - the archive's contents were read, and the copy unpacked for that is gone again
            $this->assertSame(['COMBAT_LOG_VERSION,21', 'ZONE_CHANGE,1234'], $parsedLines);
            $this->assertFileDoesNotExist($extractedPath);
        } finally {
            if (file_exists($zipFilePath)) {
                unlink($zipFilePath);
            }
            if (file_exists($extractedPath)) {
                unlink($extractedPath);
            }
        }
    }

    #[Test]
    public function parseCombatLog_givenALineWithInvalidUtf8_passesTheCallbackTheLossyLine(): void
    {
        // Arrange - the invalid bytes sit in the dungeon name, a field no extractor scrubs itself
        $filePath = sprintf('%s/keystone_test_combatlog_%d.txt', sys_get_temp_dir(), random_int(1, PHP_INT_MAX));
        file_put_contents($filePath, "11/21/2026 18:00:00.1002  CHALLENGE_MODE_START,\"Synthetic\xC3Hold\xE2\x80\",9101,9001,12,[9,10]\n");

        $passedLines = [];

        try {
            /** @var CombatLogServiceInterface $combatLogService */
            $combatLogService = app(CombatLogServiceInterface::class);

            // Act
            $combatLogService->parseCombatLog($filePath, function (int $combatLogVersion, bool $advancedLoggingEnabled, string $rawEvent) use (&$passedLines): void {
                $passedLines[] = $rawEvent;
            });

            // Assert
            $this->assertSame(["11/21/2026 18:00:00.1002  CHALLENGE_MODE_START,\"Synthetic\u{FFFD}Hold\u{FFFD}\",9101,9001,12,[9,10]\n"], $passedLines);
        } finally {
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }
    }

    #[Test]
    public function parseCombatLog_givenALineBeforeAnyVersionHeader_passesTheLatestRetailVersion(): void
    {
        // Arrange
        $filePath = sprintf('%s/keystone_test_combatlog_%d.txt', sys_get_temp_dir(), random_int(1, PHP_INT_MAX));
        file_put_contents($filePath, "ZONE_CHANGE,1234\n");

        $passedCombatLogVersions = [];

        try {
            /** @var CombatLogServiceInterface $combatLogService */
            $combatLogService = app(CombatLogServiceInterface::class);

            // Act
            $combatLogService->parseCombatLog($filePath, function (int $combatLogVersion) use (&$passedCombatLogVersions): void {
                $passedCombatLogVersions[] = $combatLogVersion;
            });

            // Assert
            $this->assertSame([CombatLogVersion::getLatestRetail()], $passedCombatLogVersions);
        } finally {
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }
    }

    #[Test]
    public function parseCombatLog_givenTwoLogsOfTheSameUnregisteredBuild_reportsTheBuildOnce(): void
    {
        // Arrange
        $unregisteredCombatLogVersion = 22_012_009_009;
        $filePath                     = sprintf('%s/keystone_test_combatlog_%d.txt', sys_get_temp_dir(), random_int(1, PHP_INT_MAX));
        file_put_contents($filePath, "10/11/2026 21:00:00.0000  COMBAT_LOG_VERSION,22,ADVANCED_LOG_ENABLED,1,BUILD_VERSION,12.9.9,PROJECT_ID,1\n");

        $log    = $this->createStubPublic(CombatLogServiceLoggingInterface::class);
        $events = LoggingFixtures::recordEvents($log);

        try {
            /** @var CombatLogServiceInterface $combatLogService */
            $combatLogService = app()->make(CombatLogService::class, ['log' => $log]);

            // Act
            foreach ([1, 2] as $parse) {
                $combatLogService->parseCombatLog(
                    $filePath,
                    static fn(int $combatLogVersion, bool $advancedLoggingEnabled, string $rawEvent) => new CombatLogEntry($rawEvent)->parseEvent([], $combatLogVersion),
                );
            }

            // Assert
            $this->assertSame(1, $events->count('parseCombatLogUnregisteredCombatLogVersion'));
            $this->assertSame(['combatLogVersion' => $unregisteredCombatLogVersion], $events->context('parseCombatLogUnregisteredCombatLogVersion'));
        } finally {
            Cache::forget(sprintf('combatlog:unregistered_combat_log_version:%d', $unregisteredCombatLogVersion));
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }
    }

    /**
     * @param list<string> $lines
     */
    #[Test]
    #[DataProvider('unregisteredBuildProvider')]
    public function reportUnregisteredCombatLogVersions_givenAnUnregisteredBuildAfterOtherLines_reportsTheBuild(
        array $lines,
        bool  $zipped,
        int   $unregisteredCombatLogVersion,
    ): void {
        // Arrange
        Cache::forget(sprintf('combatlog:unregistered_combat_log_version:%d', $unregisteredCombatLogVersion));
        $id            = random_int(1, PHP_INT_MAX);
        $contents      = implode(PHP_EOL, $lines) . PHP_EOL;
        $extractedPath = sprintf('/tmp/WoWCombatLog-%d.txt', $id);
        if ($zipped) {
            $filePath = sprintf('%s/run_0_segment_%d.zip', sys_get_temp_dir(), $id);
            $zip      = new ZipArchive();
            $zip->open($filePath, ZipArchive::CREATE);
            $zip->addFromString(basename($extractedPath), $contents);
            $zip->close();
        } else {
            $filePath = sprintf('%s/keystone_test_combatlog_%d.txt', sys_get_temp_dir(), $id);
            file_put_contents($filePath, $contents);
        }

        $log    = $this->createStubPublic(CombatLogServiceLoggingInterface::class);
        $events = LoggingFixtures::recordEvents($log);

        try {
            /** @var CombatLogServiceInterface $combatLogService */
            $combatLogService = app()->make(CombatLogService::class, ['log' => $log]);

            // Act
            $combatLogService->reportUnregisteredCombatLogVersions($filePath);

            // Assert
            $this->assertFileDoesNotExist($extractedPath);
            $this->assertSame(1, $events->count('parseCombatLogUnregisteredCombatLogVersion'));
            $this->assertSame(['combatLogVersion' => $unregisteredCombatLogVersion], $events->context('parseCombatLogUnregisteredCombatLogVersion'));
        } finally {
            Cache::forget(sprintf('combatlog:unregistered_combat_log_version:%d', $unregisteredCombatLogVersion));
            foreach ([$filePath, $extractedPath] as $path) {
                if (file_exists($path)) {
                    unlink($path);
                }
            }
        }
    }

    /**
     * @return array<string, array{list<string>, bool, int}>
     */
    public static function unregisteredBuildProvider(): array
    {
        $lines = [
            '10/11/2026 21:00:00.0000  COMBAT_LOG_VERSION,22,ADVANCED_LOG_ENABLED,1,BUILD_VERSION,12.1.0,PROJECT_ID,1',
            self::PARSABLE_LINE,
            '10/11/2026 21:00:01.0000  COMBAT_LOG_VERSION,22,ADVANCED_LOG_ENABLED,1,BUILD_VERSION,12.9.8,PROJECT_ID,1',
        ];

        return [
            'combat log version line' => [$lines, false, 22_012_009_008],
            'rio segment header'      => [[
                self::PARSABLE_LINE,
                '10/11/2026 21:00:01.0000  RIO_LOG_VERSION,1,SEGMENT_TYPE,mplus_trash,APP_VERSION,5.0.9,PROCESSOR_VERSION,1,PLATFORM,win32,INSTANCE_ID,2,DUNGEON_ID,3,SEGMENT_ID,1,CORRELATION_ID,abc,CHALLENGE_MODE_STARTED_AT,1795596846353,TYPE,trash,CLIENT_SESSION_ID,b328ed5f,COMBAT_LOG_VERSION,22,ADVANCED_LOG_ENABLED,1,BUILD_VERSION,12.9.7,PROJECT_ID,1',
            ], false, 22_012_009_007],
            'zipped log' => [$lines, true, 22_012_009_008],
        ];
    }

    #[Test]
    public function reportUnregisteredCombatLogVersions_givenAVersionLineThatDoesNotParse_throwsAParseExceptionWithTheLine(): void
    {
        // Arrange
        $filePath = sprintf('%s/keystone_test_combatlog_%d.txt', sys_get_temp_dir(), random_int(1, PHP_INT_MAX));
        file_put_contents($filePath, implode(PHP_EOL, [self::PARSABLE_LINE, 'not a line COMBAT_LOG_VERSION,22']) . PHP_EOL);

        try {
            // Act
            app(CombatLogServiceInterface::class)->reportUnregisteredCombatLogVersions($filePath);
            $this->fail('A version line that does not parse should throw');
        } catch (CombatLogParseException $exception) {
            // Assert
            $this->assertSame(2, $exception->lineNumber);
            $this->assertSame('not a line COMBAT_LOG_VERSION,22', $exception->rawLine);
            $this->assertSame(InvalidArgumentException::class, $exception->getOriginalExceptionClass());
        } finally {
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }
    }

    #[Test]
    public function reportUnregisteredCombatLogVersions_givenAVersionLineWithInvalidUtf8ThatDoesNotParse_throwsAParseExceptionWithTheLossyLine(): void
    {
        // Arrange
        $filePath = sprintf('%s/keystone_test_combatlog_%d.txt', sys_get_temp_dir(), random_int(1, PHP_INT_MAX));
        file_put_contents($filePath, "not a\xFF line COMBAT_LOG_VERSION,22\n");

        try {
            // Act
            app(CombatLogServiceInterface::class)->reportUnregisteredCombatLogVersions($filePath);
            $this->fail('A version line that does not parse should throw');
        } catch (CombatLogParseException $exception) {
            // Assert
            $this->assertSame(1, $exception->lineNumber);
            $this->assertSame("not a\u{FFFD} line COMBAT_LOG_VERSION,22", $exception->rawLine);
        } finally {
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }
    }

    #[Test]
    public function parseCombatLog_givenARegisteredBuild_doesNotReportIt(): void
    {
        // Arrange
        $filePath = sprintf('%s/keystone_test_combatlog_%d.txt', sys_get_temp_dir(), random_int(1, PHP_INT_MAX));
        file_put_contents($filePath, "10/11/2026 21:00:00.0000  COMBAT_LOG_VERSION,22,ADVANCED_LOG_ENABLED,1,BUILD_VERSION,12.1.0,PROJECT_ID,1\n");

        $log    = $this->createStubPublic(CombatLogServiceLoggingInterface::class);
        $events = LoggingFixtures::recordEvents($log);

        try {
            /** @var CombatLogServiceInterface $combatLogService */
            $combatLogService = app()->make(CombatLogService::class, ['log' => $log]);

            // Act
            $combatLogService->parseCombatLog(
                $filePath,
                static fn(int $combatLogVersion, bool $advancedLoggingEnabled, string $rawEvent) => new CombatLogEntry($rawEvent)->parseEvent([], $combatLogVersion),
            );

            // Assert
            $this->assertSame(1, $events->count('parseCombatLogParseEventsChangedCombatLogVersion'));
            $this->assertSame(
                ['combatLogVersion' => CombatLogVersion::RETAIL_12_1_0, 'advancedLoggingEnabled' => true],
                $events->context('parseCombatLogParseEventsChangedCombatLogVersion'),
            );
            $this->assertSame(0, $events->count('parseCombatLogUnregisteredCombatLogVersion'));
        } finally {
            if (file_exists($filePath)) {
                unlink($filePath);
            }
        }
    }

    #[Test]
    public function countCombatLogLines_givenZip_returnsTheLineCountParseCombatLogSeesWithoutExtracting(): void
    {
        // Arrange
        $innerEntry    = sprintf('WoWCombatLog-%d.txt', random_int(1, PHP_INT_MAX));
        $zipFilePath   = sprintf('%s/run_0_segment_%d.zip', sys_get_temp_dir(), random_int(1, PHP_INT_MAX));
        $extractedPath = sprintf('/tmp/%s', $innerEntry);

        $zip = new ZipArchive();
        $zip->open($zipFilePath, ZipArchive::CREATE);
        $zip->addFromString($innerEntry, "COMBAT_LOG_VERSION,21
ZONE_CHANGE,1234
MAP_CHANGE,5678");
        $zip->close();

        $parsedLineCount = 0;

        try {
            /** @var CombatLogServiceInterface $combatLogService */
            $combatLogService = app(CombatLogServiceInterface::class);
            $combatLogService->parseCombatLog($zipFilePath, function () use (&$parsedLineCount): void {
                $parsedLineCount++;
            });

            // Act
            $lineCount = $combatLogService->countCombatLogLines($zipFilePath);

            // Assert
            $this->assertSame(3, $parsedLineCount);
            $this->assertSame($parsedLineCount, $lineCount);
            $this->assertFileDoesNotExist($extractedPath);
        } finally {
            if (file_exists($zipFilePath)) {
                unlink($zipFilePath);
            }
            if (file_exists($extractedPath)) {
                unlink($extractedPath);
            }
        }
    }

    #[Test]
    public function parseCombatLogStreaming_givenAnUnparsableLineAndNoUnparsableLineCallback_throwsCombatLogParseException(): void
    {
        // Arrange
        $filePath = $this->writeLogWithAnUnparsableSecondLine();

        $parsedLineNrs  = [];
        $parseException = null;

        try {
            /** @var CombatLogServiceInterface $combatLogService */
            $combatLogService = app(CombatLogServiceInterface::class);

            // Act
            try {
                $combatLogService->parseCombatLogStreaming($filePath, static function (BaseEvent $event, int $lineNr) use (&$parsedLineNrs): void {
                    $parsedLineNrs[] = $lineNr;
                });
            } catch (CombatLogParseException $exception) {
                $parseException = $exception;
            }

            // Assert
            $this->assertNotNull($parseException, 'Without the opt-in an unparsable line must still abort the parse');
            $this->assertSame(2, $parseException->lineNumber);
            $this->assertSame(self::UNPARSABLE_LINE, $parseException->rawLine);
            $this->assertSame([1], $parsedLineNrs);
        } finally {
            unlink($filePath);
        }
    }

    #[Test]
    public function parseCombatLogStreaming_givenAnUnparsableLineAndAnUnparsableLineCallback_reportsItAndParsesTheLinesAroundIt(): void
    {
        // Arrange
        $filePath = $this->writeLogWithAnUnparsableSecondLine();

        $parsedLineNrs   = [];
        $unparsableLines = [];

        try {
            /** @var CombatLogServiceInterface $combatLogService */
            $combatLogService = app(CombatLogServiceInterface::class);

            // Act
            $combatLogService->parseCombatLogStreaming(
                $filePath,
                static function (BaseEvent $event, int $lineNr) use (&$parsedLineNrs): void {
                    $parsedLineNrs[] = $lineNr;
                },
                static function (string $rawEvent, int $lineNr, Throwable $throwable) use (&$unparsableLines): void {
                    $unparsableLines[] = [$rawEvent, $lineNr, $throwable::class];
                },
            );

            // Assert
            $this->assertSame([1, 3], $parsedLineNrs);
            $this->assertSame([[self::UNPARSABLE_LINE, 2, InvalidArgumentException::class]], $unparsableLines);
        } finally {
            unlink($filePath);
        }
    }

    #[Test]
    public function parseCombatLogStreaming_givenAnUnparsableLineCallbackAndTheEventCallbackThrows_throwsCombatLogParseException(): void
    {
        // Arrange
        $filePath = sprintf('%s/keystone_test_combatlog_%d.txt', sys_get_temp_dir(), random_int(1, PHP_INT_MAX));
        file_put_contents($filePath, self::PARSABLE_LINE . "\n");

        $unparsableLines = [];
        $parseException  = null;

        try {
            /** @var CombatLogServiceInterface $combatLogService */
            $combatLogService = app(CombatLogServiceInterface::class);

            // Act
            try {
                $combatLogService->parseCombatLogStreaming(
                    $filePath,
                    static function (): void {
                        throw new RuntimeException('Database went away');
                    },
                    static function (string $rawEvent) use (&$unparsableLines): void {
                        $unparsableLines[] = $rawEvent;
                    },
                );
            } catch (CombatLogParseException $exception) {
                $parseException = $exception;
            }

            // Assert
            $this->assertNotNull($parseException, 'Only a line that cannot be parsed may be skipped');
            $this->assertSame(RuntimeException::class, $parseException->getOriginalExceptionClass());
            $this->assertSame([], $unparsableLines);
        } finally {
            unlink($filePath);
        }
    }

    #[Test]
    public function countCombatLogLines_givenInvalidZip_throwsInvalidArgumentException(): void
    {
        // Arrange
        $zipFilePath = sprintf('%s/not_a_zip_%d.zip', sys_get_temp_dir(), random_int(1, PHP_INT_MAX));
        file_put_contents($zipFilePath, "COMBAT_LOG_VERSION,21
");

        try {
            /** @var CombatLogServiceInterface $combatLogService */
            $combatLogService = app(CombatLogServiceInterface::class);

            // Assert
            $this->expectException(InvalidArgumentException::class);
            $this->expectExceptionMessage('File is not a valid .zip file');

            // Act
            $combatLogService->countCombatLogLines($zipFilePath);
        } finally {
            unlink($zipFilePath);
        }
    }

    private function writeLogWithAnUnparsableSecondLine(): string
    {
        $filePath = sprintf('%s/keystone_test_combatlog_%d.txt', sys_get_temp_dir(), random_int(1, PHP_INT_MAX));
        file_put_contents($filePath, implode("\n", [self::PARSABLE_LINE, self::UNPARSABLE_LINE, self::PARSABLE_LINE]));

        return $filePath;
    }
}
