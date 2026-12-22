<?php

namespace Tests\Unit\App\Service\CombatLog;

use App\Service\CombatLog\CombatLogService;
use App\Service\CombatLog\CombatLogServiceInterface;
use App\Service\CombatLog\Exceptions\CombatLogParseException;
use App\Service\CombatLog\Logging\CombatLogServiceLoggingInterface;
use ArrayObject;
use ErrorException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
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

    // Byte offsets within an entry's header in the central directory of a .zip
    private const int COMPRESSION_METHOD_OFFSET = 10;
    private const int UNCOMPRESSED_SIZE_OFFSET  = 24;

    #[Test]
    public function withExtractedCombatLog_givenZip_removesTheDirectoryAfterTheCallbackReturns(): void
    {
        // Arrange - the entry is named differently than the archive, as in a segment download saved under a generated name
        $contents          = "COMBAT_LOG_VERSION,21\nZONE_CHANGE,1234\n";
        $zipFilePath       = self::createZip(['WoWCombatLog-1.txt' => $contents]);
        $extractedFilePath = null;

        try {
            // Act
            $result = app(CombatLogServiceInterface::class)->withExtractedCombatLog(
                $zipFilePath,
                static function (string $filePath) use (&$extractedFilePath): string|false {
                    $extractedFilePath = $filePath;

                    return file_get_contents($filePath);
                },
            );

            // Assert
            $this->assertSame($contents, $result);
            $this->assertNotNull($extractedFilePath);
            $this->assertSame(sprintf('%s.txt', basename($zipFilePath, '.zip')), basename($extractedFilePath));
            $this->assertDirectoryDoesNotExist(dirname($extractedFilePath));
        } finally {
            unlink($zipFilePath);
        }
    }

    /**
     * @param array<string, string|null> $entries
     */
    #[Test]
    #[DataProvider('withExtractedCombatLog_givenZipWithSeveralFiles_extractsOnlyTheCombatLog_DataProvider')]
    public function withExtractedCombatLog_givenZipWithSeveralFiles_extractsOnlyTheCombatLog(array $entries): void
    {
        // Arrange
        $zipFilePath = self::createZip($entries);

        try {
            /** @var CombatLogServiceInterface $combatLogService */
            $combatLogService = app(CombatLogServiceInterface::class);

            // Act
            $extractedFiles = $combatLogService->withExtractedCombatLog($zipFilePath, static function (string $filePath): array {
                $files = [];
                foreach (File::allFiles(dirname($filePath), true) as $file) {
                    $files[$file->getRelativePathname()] = $file->getContents();
                }

                return $files;
            });
            $lineCount = $combatLogService->countCombatLogLines($zipFilePath);

            // Assert
            $this->assertSame([sprintf('%s.txt', basename($zipFilePath, '.zip')) => "combat log\n"], $extractedFiles);
            $this->assertSame(1, $lineCount);
        } finally {
            unlink($zipFilePath);
        }
    }

    /**
     * @return array<string, array{array<string, string|null>}>
     */
    public static function withExtractedCombatLog_givenZipWithSeveralFiles_extractsOnlyTheCombatLog_DataProvider(): array
    {
        return [
            'files next to each other' => [['WoWCombatLog-1.txt' => "combat log\n", 'notes.txt' => "some\nnotes\n"]],
            'files in folders'         => [['Logs/' => null, 'Logs/WoWCombatLog-1.txt' => "combat log\n", 'Other/notes.txt' => "some\nnotes\n"]],
        ];
    }

    /**
     * @param class-string<Throwable> $expectedException
     */
    #[Test]
    #[DataProvider('withExtractedCombatLog_givenZipWithoutAReadableCombatLog_throwsAndLeavesNothingBehind_DataProvider')]
    public function withExtractedCombatLog_givenZipWithoutAReadableCombatLog_throwsAndLeavesNothingBehind(
        string $zipContents,
        string $expectedException,
        string $expectedMessage,
    ): void {
        // Arrange
        $zipFilePath = sprintf('%s/run_0_segment_%d.zip', sys_get_temp_dir(), random_int(1, PHP_INT_MAX));
        file_put_contents($zipFilePath, $zipContents);

        $directories = [];
        File::partialMock()->shouldReceive('makeDirectory')->once()->withArgs(static function (string $directory) use (&$directories): bool {
            $directories[] = $directory;

            return true;
        })->passthru();

        $callbackCalled = false;
        $exception      = null;

        try {
            // Act
            try {
                app(CombatLogServiceInterface::class)->withExtractedCombatLog($zipFilePath, static function () use (&$callbackCalled): void {
                    $callbackCalled = true;
                });
            } catch (Throwable $throwable) {
                $exception = $throwable;
            }

            // Assert
            $this->assertSame($expectedException, $exception === null ? null : $exception::class);
            $this->assertStringContainsString($expectedMessage, (string)$exception?->getMessage());
            $this->assertFalse($callbackCalled);
            $this->assertNotEmpty($directories);
            $this->assertDirectoryDoesNotExist($directories[0]);
        } finally {
            unlink($zipFilePath);
        }
    }

    /**
     * @return array<string, array{string, class-string<Throwable>, string}>
     */
    public static function withExtractedCombatLog_givenZipWithoutAReadableCombatLog_throwsAndLeavesNothingBehind_DataProvider(): array
    {
        $onlyAFolder = self::createZip(['Logs/' => null]);
        $stored      = self::createZip(['WoWCombatLog-1.txt' => 'an uncompressed combat log'], ZipArchive::CM_STORE);

        try {
            $storedContents = (string)file_get_contents($stored);
            // The entry's own header, at the start of the file, holds the compression method at byte 8
            $unsupportedContents = substr_replace($storedContents, pack('v', 98), 8, 2);

            return [
                'not an archive'                 => ['this is not an archive', InvalidArgumentException::class, 'File is not a valid .zip file'],
                'only a folder'                  => [(string)file_get_contents($onlyAFolder), InvalidArgumentException::class, 'Zip archive does not contain any files'],
                'damaged entry'                  => [str_replace('uncompressed', 'UNCOMPRESSED', $storedContents), ErrorException::class, 'CRC error'],
                'unsupported compression method' => [
                    self::replaceInCentralDirectory($unsupportedContents, self::COMPRESSION_METHOD_OFFSET, pack('v', 98)),
                    InvalidArgumentException::class,
                    'Unable to extract the combat log from the .zip file: Compression method not supported',
                ],
            ];
        } finally {
            unlink($onlyAFolder);
            unlink($stored);
        }
    }

    #[Test]
    public function parseCombatLog_givenZipStatingAnotherSizeThanItsCombatLog_parsesEveryLine(): void
    {
        // Arrange
        $contents    = "COMBAT_LOG_VERSION,21\nZONE_CHANGE,1234\n";
        $zipFilePath = self::createZip(['WoWCombatLog-1.txt' => $contents], ZipArchive::CM_DEFLATE);
        file_put_contents($zipFilePath, self::replaceInCentralDirectory(
            (string)file_get_contents($zipFilePath),
            self::UNCOMPRESSED_SIZE_OFFSET,
            pack('V', strlen($contents) + 5),
        ));

        $parsedLines = [];
        $exception   = null;

        try {
            // Act
            try {
                app(CombatLogServiceInterface::class)->parseCombatLog(
                    $zipFilePath,
                    static function (int $combatLogVersion, bool $advancedLoggingEnabled, string $rawEvent) use (&$parsedLines): void {
                        $parsedLines[] = trim($rawEvent);
                    },
                );
            } catch (InvalidArgumentException $invalidArgumentException) {
                $exception = $invalidArgumentException;
            }

            // Assert
            $this->assertNull($exception);
            $this->assertSame(['COMBAT_LOG_VERSION,21', 'ZONE_CHANGE,1234'], $parsedLines);
        } finally {
            unlink($zipFilePath);
        }
    }

    #[Test]
    public function withExtractedCombatLog_givenCallbackThrows_removesTheDirectoryAndRethrows(): void
    {
        // Arrange
        $zipFilePath       = self::createZip(['WoWCombatLog-1.txt' => 'combat log']);
        $expectedException = new RuntimeException('Callback failed');
        $exception         = null;
        /** @var ArrayObject<int, string> $extractedFilePaths */
        $extractedFilePaths = new ArrayObject();

        try {
            // Act
            try {
                app(CombatLogServiceInterface::class)->withExtractedCombatLog(
                    $zipFilePath,
                    static function (string $filePath) use ($extractedFilePaths, $expectedException): never {
                        $extractedFilePaths->append($filePath);

                        throw $expectedException;
                    },
                );
            } catch (RuntimeException $runtimeException) {
                $exception = $runtimeException;
            }

            // Assert
            $this->assertSame($expectedException, $exception);
            $this->assertCount(1, $extractedFilePaths);
            $this->assertDirectoryDoesNotExist(dirname((string)$extractedFilePaths[0]));
        } finally {
            unlink($zipFilePath);
        }
    }

    #[Test]
    public function withExtractedCombatLog_givenTheSameZipTwiceAtOnce_keepsTheExtractionsApart(): void
    {
        // Arrange
        $zipFilePath = self::createZip(['WoWCombatLog-1.txt' => 'combat log']);

        try {
            /** @var CombatLogServiceInterface $combatLogService */
            $combatLogService = app(CombatLogServiceInterface::class);

            // Act
            [$firstFilePath, $secondFilePath, $firstContents] = $combatLogService->withExtractedCombatLog(
                $zipFilePath,
                static function (string $firstFilePath) use ($combatLogService, $zipFilePath): array {
                    $secondFilePath = $combatLogService->withExtractedCombatLog($zipFilePath, static fn(string $filePath): string => $filePath);

                    return [$firstFilePath, $secondFilePath, is_file($firstFilePath) ? file_get_contents($firstFilePath) : null];
                },
            );

            // Assert - the first extraction is still readable after the second one was cleaned up
            $this->assertNotSame(dirname($firstFilePath), dirname($secondFilePath));
            $this->assertSame('combat log', $firstContents);
        } finally {
            unlink($zipFilePath);
        }
    }

    #[Test]
    public function withExtractedCombatLog_givenNonZipFile_passesTheFileItselfAndKeepsIt(): void
    {
        // Arrange - plain text files (such as the already-decompressed Raider.IO segments) are parsed as-is
        $txtFilePath = sprintf('%s/keystone_test_combatlog_%d.txt', sys_get_temp_dir(), random_int(1, PHP_INT_MAX));
        file_put_contents($txtFilePath, "COMBAT_LOG_VERSION,21\nZONE_CHANGE,1234\n");

        try {
            // Act
            $filePath = app(CombatLogServiceInterface::class)->withExtractedCombatLog($txtFilePath, static fn(string $filePath): string => $filePath);

            // Assert
            $this->assertSame($txtFilePath, $filePath);
            $this->assertFileExists($txtFilePath);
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
        $zipFilePath = self::createZip(['WoWCombatLog-1.txt' => "COMBAT_LOG_VERSION,21\nZONE_CHANGE,1234\n"]);
        $log         = $this->createStubPublic(CombatLogServiceLoggingInterface::class);
        $events      = LoggingFixtures::recordEvents($log);
        $parsedLines = [];

        try {
            /** @var CombatLogServiceInterface $combatLogService */
            $combatLogService = app()->make(CombatLogService::class, ['log' => $log]);

            // Act
            $combatLogService->parseCombatLog($zipFilePath, function (int $combatLogVersion, bool $advancedLoggingEnabled, string $rawEvent) use (&$parsedLines): void {
                $parsedLines[] = trim($rawEvent);
            });

            // Assert - the archive's contents were read, and the copy unpacked for that is gone again
            $this->assertSame(['COMBAT_LOG_VERSION,21', 'ZONE_CHANGE,1234'], $parsedLines);
            $this->assertDirectoryDoesNotExist(dirname((string)$events->context('extractCombatLogExtractedArchive')['extractedFilePath']));
        } finally {
            unlink($zipFilePath);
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
        $contents = implode(PHP_EOL, $lines) . PHP_EOL;
        if ($zipped) {
            $filePath = self::createZip(['WoWCombatLog-1.txt' => $contents]);
        } else {
            $filePath = sprintf('%s/keystone_test_combatlog_%d.txt', sys_get_temp_dir(), random_int(1, PHP_INT_MAX));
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
            $this->assertSame($zipped ? 1 : 0, $events->count('extractCombatLogExtractedArchive'));
            if ($zipped) {
                $this->assertDirectoryDoesNotExist(dirname((string)$events->context('extractCombatLogExtractedArchive')['extractedFilePath']));
            }
            $this->assertSame(1, $events->count('parseCombatLogUnregisteredCombatLogVersion'));
            $this->assertSame(['combatLogVersion' => $unregisteredCombatLogVersion], $events->context('parseCombatLogUnregisteredCombatLogVersion'));
        } finally {
            Cache::forget(sprintf('combatlog:unregistered_combat_log_version:%d', $unregisteredCombatLogVersion));
            unlink($filePath);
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
        $zipFilePath     = self::createZip(['WoWCombatLog-1.txt' => "COMBAT_LOG_VERSION,21\nZONE_CHANGE,1234\nMAP_CHANGE,5678"]);
        $log             = $this->createStubPublic(CombatLogServiceLoggingInterface::class);
        $events          = LoggingFixtures::recordEvents($log);
        $parsedLineCount = 0;

        try {
            /** @var CombatLogServiceInterface $combatLogService */
            $combatLogService = app()->make(CombatLogService::class, ['log' => $log]);
            $combatLogService->parseCombatLog($zipFilePath, function () use (&$parsedLineCount): void {
                $parsedLineCount++;
            });

            // Act
            $lineCount = $combatLogService->countCombatLogLines($zipFilePath);

            // Assert - only parseCombatLog() unpacked the archive
            $this->assertSame(3, $parsedLineCount);
            $this->assertSame($parsedLineCount, $lineCount);
            $this->assertSame(1, $events->count('extractCombatLogExtractedArchive'));
        } finally {
            unlink($zipFilePath);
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

    /**
     * @param array<string, string|null> $entries The contents by entry name, null for a folder
     */
    private static function createZip(array $entries, int $compressionMethod = ZipArchive::CM_DEFAULT): string
    {
        $zipFilePath = sprintf('%s/run_0_segment_%d.zip', sys_get_temp_dir(), random_int(1, PHP_INT_MAX));

        $zip = new ZipArchive();
        $zip->open($zipFilePath, ZipArchive::CREATE);
        foreach ($entries as $name => $contents) {
            if ($contents === null) {
                $zip->addEmptyDir($name);
            } else {
                $zip->addFromString($name, $contents);
                $zip->setCompressionName($name, $compressionMethod);
            }
        }
        $zip->close();

        return $zipFilePath;
    }

    /**
     * Overwrites a field of the archive's first entry.
     */
    private static function replaceInCentralDirectory(string $zipContents, int $offset, string $value): string
    {
        return substr_replace($zipContents, $value, (int)strpos($zipContents, "PK\x01\x02") + $offset, strlen($value));
    }
}
