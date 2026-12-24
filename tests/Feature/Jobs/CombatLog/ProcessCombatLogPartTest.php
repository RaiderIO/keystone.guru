<?php

namespace Tests\Feature\Jobs\CombatLog;

use App\Jobs\CombatLog\ProcessCombatLogFromS3;
use App\Jobs\Logging\ProcessCombatLogPartLoggingInterface;
use App\Service\CombatLog\CombatLogDataExtractionServiceInterface;
use App\Service\CombatLog\Dtos\CombatLogRunContext;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\UnableToReadFile;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use RuntimeException;
use Tests\Fixtures\LoggedEvents;
use Tests\Fixtures\LoggingFixtures;
use Tests\TestCases\PublicTestCase;
use Throwable;

#[Group('Jobs')]
#[Group('CombatLog')]
final class ProcessCombatLogPartTest extends PublicTestCase
{
    private const string S3_BUCKET          = 'raiderio-combat-logs';
    private const string S3_FILE_PATH       = 'runs/2026/05/15/abc123/part1.log.zip';
    private const int    COMBAT_LOG_VERSION = 22012000005;

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenSuccessfulParse_callsExtractDataAndLogsEnd(): void
    {
        // Arrange
        Storage::fake('s3_combat_logs');
        Storage::disk('s3_combat_logs')->put(self::S3_FILE_PATH, 'combat log content');

        $runContext = new CombatLogRunContext(keyLevel: 10, affixIds: [9, 10]);

        $extractedContents = null;
        $extractionService = $this->createMockPublic(CombatLogDataExtractionServiceInterface::class);
        $extractionService->expects($this->once())
            ->method('extractData')
            ->with(self::tempPath(), null, null, $this->identicalTo($runContext))
            ->willReturnCallback(static function (string $filePath) use (&$extractedContents): null {
                $extractedContents = file_get_contents($filePath);
                // Stands in for the unzipped log the extraction leaves next to the archive
                file_put_contents(self::tempTxtPath(), 'unzipped combat log content');

                return null;
            });
        app()->instance(CombatLogDataExtractionServiceInterface::class, $extractionService);

        $log    = $this->createStubPublic(ProcessCombatLogPartLoggingInterface::class);
        $events = LoggingFixtures::recordEvents($log);
        app()->instance(ProcessCombatLogPartLoggingInterface::class, $log);

        // Act
        app()->call([new ProcessCombatLogFromS3(self::S3_BUCKET, self::S3_FILE_PATH, self::COMBAT_LOG_VERSION, 's3_combat_logs', $runContext), 'handle']);

        // Assert
        $this->assertSame('combat log content', $extractedContents);
        $this->assertFileDoesNotExist(self::tempPath());
        $this->assertFileDoesNotExist(self::tempTxtPath());
        $this->assertSame(['handleStart', 'handleDownloaded', 'handleEnd'], $events->names());
        $this->assertSame(
            ['s3Bucket' => self::S3_BUCKET, 's3FilePath' => self::S3_FILE_PATH, 'combatLogVersion' => self::COMBAT_LOG_VERSION],
            $events->context('handleStart'),
        );
        $this->assertSame(['tempPath' => self::tempPath()], $events->context('handleDownloaded'));
        $this->assertSame(['result' => true], $events->context('handleEnd'));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenParseError_logsParseErrorAndCleansUpTempFile(): void
    {
        // Arrange
        Storage::fake('s3_combat_logs');
        Storage::disk('s3_combat_logs')->put(self::S3_FILE_PATH, 'combat log content');

        $downloadedFileExisted = false;
        $extractionService     = $this->createMockPublic(CombatLogDataExtractionServiceInterface::class);
        $extractionService->expects($this->once())->method('extractData')
            ->willReturnCallback(static function (string $filePath) use (&$downloadedFileExisted): never {
                $downloadedFileExisted = file_exists($filePath);

                throw new RuntimeException('Unexpected token on line 42');
            });
        app()->instance(CombatLogDataExtractionServiceInterface::class, $extractionService);

        $log    = $this->createStubPublic(ProcessCombatLogPartLoggingInterface::class);
        $events = LoggingFixtures::recordEvents($log);
        app()->instance(ProcessCombatLogPartLoggingInterface::class, $log);

        // Act
        app()->call([new ProcessCombatLogFromS3(self::S3_BUCKET, self::S3_FILE_PATH, self::COMBAT_LOG_VERSION), 'handle']);

        // Assert
        $this->assertTrue($downloadedFileExisted);
        $this->assertFileDoesNotExist(self::tempPath());
        $this->assertSame(['handleStart', 'handleDownloaded', 'handleParseError', 'handleEnd'], $events->names());
        $this->assertSame([
            'combatLogVersion' => self::COMBAT_LOG_VERSION,
            'message'          => 'Unexpected token on line 42',
            'exceptionClass'   => RuntimeException::class,
            'filePath'         => self::S3_FILE_PATH,
        ], $events->context('handleParseError'));
        $this->assertSame(['result' => false], $events->context('handleEnd'));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenDiskWriteError_logsFileWriteErrorAndCleansUpTempFile(): void
    {
        // Arrange
        Storage::fake('s3_combat_logs');
        Storage::disk('s3_combat_logs')->put(self::S3_FILE_PATH, 'combat log content');

        $extractionService = $this->createMockPublic(CombatLogDataExtractionServiceInterface::class);
        $extractionService->expects($this->never())->method('extractData');
        app()->instance(CombatLogDataExtractionServiceInterface::class, $extractionService);

        $log    = $this->createStubPublic(ProcessCombatLogPartLoggingInterface::class);
        $events = LoggingFixtures::recordEvents($log);
        app()->instance(ProcessCombatLogPartLoggingInterface::class, $log);

        // Act
        $mockObject = $this->getMockBuilder(ProcessCombatLogFromS3::class)
            ->setConstructorArgs([self::S3_BUCKET, self::S3_FILE_PATH, self::COMBAT_LOG_VERSION])
            ->onlyMethods(['writeResourceToDisk'])
            ->getMock();

        // A write that fails partway still leaves a truncated file behind
        $mockObject
            ->expects($this->once())
            ->method('writeResourceToDisk')
            ->willReturnCallback(static function ($resource, string $destination): false {
                file_put_contents($destination, 'partial');

                return false;
            });

        app()->call([$mockObject, 'handle']);

        // Assert
        $this->assertFileDoesNotExist(self::tempPath());
        $this->assertSame(['handleStart', 'handleFileWriteFailed', 'handleEnd'], $events->names());
        $this->assertSame(['tempPath' => self::tempPath()], $events->context('handleFileWriteFailed'));
        $this->assertSame(['result' => false], $events->context('handleEnd'));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenFileMissingFromS3_returnsParseErrorLoggedWithoutExtracting(): void
    {
        // Arrange
        Storage::fake('s3_combat_logs');

        $events = $this->recordEventsWithoutExtraction();

        // Act
        app()->call([new ProcessCombatLogFromS3(self::S3_BUCKET, self::S3_FILE_PATH, self::COMBAT_LOG_VERSION), 'handle']);

        // Assert
        $this->assertFileDoesNotExist(self::tempPath());
        $this->assertMissingFileLogged($events, UnableToReadFile::class, sprintf('Unable to read file from location: %s', self::S3_FILE_PATH));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenFileMissingFromNonThrowingDisk_returnsParseErrorLoggedWithoutExtracting(): void
    {
        // Arrange
        Storage::fake('combat_logs_no_throw', ['throw' => false]);

        $events = $this->recordEventsWithoutExtraction();

        // Act
        app()->call([new ProcessCombatLogFromS3(self::S3_BUCKET, self::S3_FILE_PATH, self::COMBAT_LOG_VERSION, 'combat_logs_no_throw'), 'handle']);

        // Assert
        $this->assertFileDoesNotExist(self::tempPath());
        $this->assertMissingFileLogged($events, RuntimeException::class, sprintf('Unable to read %s', self::S3_FILE_PATH));
    }

    /**
     * @throws Exception
     */
    private function recordEventsWithoutExtraction(): LoggedEvents
    {
        $extractionService = $this->createMockPublic(CombatLogDataExtractionServiceInterface::class);
        $extractionService->expects($this->never())->method('extractData');
        app()->instance(CombatLogDataExtractionServiceInterface::class, $extractionService);

        $log    = $this->createStubPublic(ProcessCombatLogPartLoggingInterface::class);
        $events = LoggingFixtures::recordEvents($log);
        app()->instance(ProcessCombatLogPartLoggingInterface::class, $log);

        return $events;
    }

    /**
     * @param class-string<Throwable> $exceptionClass
     * @param non-empty-string        $messagePrefix
     */
    private function assertMissingFileLogged(LoggedEvents $events, string $exceptionClass, string $messagePrefix): void
    {
        $this->assertSame(['handleStart', 'handleParseError', 'handleEnd'], $events->names());
        $parseError = $events->context('handleParseError');
        $this->assertSame(self::COMBAT_LOG_VERSION, $parseError['combatLogVersion']);
        $this->assertStringStartsWith($messagePrefix, $parseError['message']);
        $this->assertSame($exceptionClass, $parseError['exceptionClass']);
        $this->assertSame(self::S3_FILE_PATH, $parseError['filePath']);
        $this->assertSame(['result' => false], $events->context('handleEnd'));
    }

    private static function tempPath(): string
    {
        return sprintf('%s/%s', sys_get_temp_dir(), basename(self::S3_FILE_PATH));
    }

    private static function tempTxtPath(): string
    {
        return str_replace('.zip', '.txt', self::tempPath());
    }
}
