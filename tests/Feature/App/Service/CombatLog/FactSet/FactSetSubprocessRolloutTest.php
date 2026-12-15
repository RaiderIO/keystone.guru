<?php

namespace Tests\Feature\App\Service\CombatLog\FactSet;

use App\Jobs\CombatLog\ProcessCombatLogSegments;
use App\Jobs\Logging\ProcessCombatLogSegmentsLoggingInterface;
use App\Logging\StructuredLogging;
use App\Models\CombatLog\CombatLogAnalyze;
use App\Models\CombatLog\CombatLogAnalyzeStatus;
use App\Models\CombatLog\ParsedCombatLog;
use App\Models\Season;
use App\Service\CombatLog\CombatLogDataExtractionServiceInterface;
use App\Service\CombatLog\CombatLogPollingHealthServiceInterface;
use App\Service\CombatLog\Dtos\CombatLogRunContext;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use App\Service\CombatLog\FactSet\FactSetSubprocessDataExtractor;
use App\Service\CombatLog\FactSet\Logging\FactSetSubprocessDataExtractorLoggingInterface;
use App\Service\RaiderIO\Dtos\CombatLogSegment;
use App\Service\RaiderIO\Dtos\CombatLogSegmentsResponse;
use App\Service\RaiderIO\Dtos\CombatLogSegmentsResult;
use App\Service\RaiderIO\RaiderIOApiServiceInterface;
use App\Service\Traits\Dtos\CurlDownloadResult;
use ArrayObject;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Attributes\SlowTest;
use Tests\TestCases\PublicTestCase;

/**
 * Every caller that extracts a combat log reaches the `ingest facts` subprocess once the flag is on. The stand-in
 * binary records its arguments and fails, so the PHP fallback finishes each file.
 */
#[Group('CombatLog')]
final class FactSetSubprocessRolloutTest extends PublicTestCase
{
    private const string HEADER = '5/13 16:22:53.381  COMBAT_LOG_VERSION,20,ADVANCED_LOG_ENABLED,1,BUILD_VERSION,10.1.0,PROJECT_ID,1';

    private const int RUN_ID = 9_346_001;

    /** @var list<string> */
    private array $temporaryFiles = [];

    private string $markerPath;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->markerPath = $this->temporaryFile('ingest-calls-');
        $binary           = $this->temporaryFile('ingest-');
        file_put_contents($binary, sprintf("#!/bin/sh\nprintf '%%s\\n' \"\$*\" >> %s\nexit 1\n", escapeshellarg($this->markerPath)));
        chmod($binary, 0o755);

        config([
            'keystoneguru.combat_log_facts_subprocess.enabled'     => true,
            'keystoneguru.combat_log_facts_subprocess.binary_path' => $binary,
        ]);
    }

    #[\Override]
    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $temporaryFile) {
            ParsedCombatLog::query()->where('combat_log_path', $temporaryFile)->delete();
            if (is_file($temporaryFile)) {
                unlink($temporaryFile);
            }
        }
        $this->temporaryFiles = [];

        StructuredLogging::enable();

        parent::tearDown();
    }

    #[Test]
    public function handle_givenTheFactsSubprocessFlagOn_extractsEachQueuedSegmentThroughTheBinaryWithTheRunContext(): void
    {
        // Arrange
        $segmentPath            = sprintf('%s/run_%d_segment_1.txt', sys_get_temp_dir(), self::RUN_ID);
        $this->temporaryFiles[] = $segmentPath;

        $raiderIOApiService = $this->createStubPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->method('getCombatLogSegmentsForRun')->willReturn(CombatLogSegmentsResult::available(new CombatLogSegmentsResponse(
            sourceUserId: 1,
            segments:     [new CombatLogSegment(id: 1, type: 'combat_log', downloadUrl: 'https://raider.io/segments/1.txt')],
        )));
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);
        app()->instance(CombatLogPollingHealthServiceInterface::class, $this->createStubPublic(CombatLogPollingHealthServiceInterface::class));
        app()->instance(ProcessCombatLogSegmentsLoggingInterface::class, $this->createStubPublic(ProcessCombatLogSegmentsLoggingInterface::class));

        $job = $this->getMockBuilder(ProcessCombatLogSegments::class)
            ->setConstructorArgs([new Season(), self::RUN_ID, 20, new CombatLogRunContext(keyLevel: 14, affixIds: [9, 152])])
            ->onlyMethods(['curlDownloadToFile'])
            ->getMock();
        $job->method('curlDownloadToFile')->willReturnCallback(static function (string $url, string $tempPath): CurlDownloadResult {
            file_put_contents($tempPath, self::HEADER . PHP_EOL);

            return new CurlDownloadResult(succeeded: true, httpCode: 200, errorNumber: CURLE_OK, errorMessage: '', durationSeconds: 0.1);
        });

        // Act
        app()->call([$job, 'handle']);

        // Assert
        $this->assertSame([sprintf('facts %s --key-level=14 --affix-ids=9,152', $segmentPath)], $this->recordedCalls());
        $this->assertTrue(ParsedCombatLog::query()->where('combat_log_path', $segmentPath)->exists());
    }

    #[Test]
    public function extractDataAsync_givenTheFactsSubprocessFlagOn_analyzesTheFileThroughTheBinary(): void
    {
        // Arrange
        $logPath = $this->createCombatLog();
        $analyze = CombatLogAnalyze::create([
            'combat_log_path'   => $logPath,
            'percent_completed' => 0,
            'status'            => CombatLogAnalyzeStatus::Queued,
        ]);

        try {
            // Act
            $result = app(CombatLogDataExtractionServiceInterface::class)->extractDataAsync($logPath, $analyze);

            // Assert
            $this->assertNotNull($result);
            $this->assertSame([sprintf('facts %s', $logPath)], $this->recordedCalls());
            $this->assertSame(CombatLogAnalyzeStatus::Completed, $analyze->refresh()->status);
        } finally {
            $analyze->delete();
        }
    }

    #[Test]
    public function extractdata_givenTheFactsSubprocessFlagOn_extractsTheFileThroughTheBinary(): void
    {
        // Arrange
        $logPath = $this->createCombatLog();

        // Act
        $this->artisan('combatlog:extractdata', ['filePath' => $logPath])->assertExitCode(0);

        // Assert
        $this->assertSame([sprintf('facts %s', $logPath)], $this->recordedCalls());
    }

    #[Test]
    #[SlowTest]
    public function benchmark_givenTheFactsSubprocessFlagOnAndProfile_profilesTheBinaryCallPerFile(): void
    {
        // Arrange
        $logPath  = $this->createCombatLog();
        $jsonPath = $this->temporaryFile('benchmark-');

        // Act
        $this->artisan('combatlog:benchmark', [
            '--file'                 => $logPath,
            '--runs'                 => 1,
            '--priming-runs'         => 1,
            '--profile'              => true,
            '--json'                 => $jsonPath,
            '--i-know-what-im-doing' => true,
        ])->assertExitCode(0);

        // Assert - priming, the measured run and the profiled run each call the binary once
        $this->assertSame(array_fill(0, 3, sprintf('facts %s', $logPath)), $this->recordedCalls());
        /** @var list<array{class: string, lifecycle: array<string, array{calls: int}>}> $extractors */
        $extractors = json_decode(File::get($jsonPath), true)['phaseB']['extractors'];
        $profiled   = collect($extractors)->firstWhere('class', FactSetSubprocessDataExtractor::class);
        $this->assertIsArray($profiled);
        $this->assertSame(1, $profiled['lifecycle']['extractFile']['calls'] ?? 0);
    }

    #[Test]
    public function extractFile_givenAMissingBinaryAcrossJobs_reportsItForTheFirstFileOnly(): void
    {
        // Arrange
        config(['keystoneguru.combat_log_facts_subprocess.binary_path' => '/nonexistent/ingest']);
        $log = new ArrayObject();
        app()->instance(FactSetSubprocessDataExtractorLoggingInterface::class, new class($log) implements FactSetSubprocessDataExtractorLoggingInterface {
            /**
             * @param ArrayObject<int, string> $log
             */
            public function __construct(private readonly ArrayObject $log)
            {
            }

            public function extractFileSubprocessFailedFallingBack(string $combatLogFilePath, string $cause): void
            {
                $this->log->append(sprintf('%s: %s', basename($combatLogFilePath), $cause));
            }
        });
        $firstLogPath  = $this->createCombatLog();
        $secondLogPath = $this->createCombatLog();

        // Act - each job resolves its own extractor
        app(FactSetSubprocessDataExtractor::class)->extractFile(new ExtractedDataResult(), $firstLogPath, null);
        app(FactSetSubprocessDataExtractor::class)->extractFile(new ExtractedDataResult(), $secondLogPath, null);

        // Assert
        $this->assertSame(
            [sprintf('%s: ingest binary /nonexistent/ingest is missing or not executable', basename($firstLogPath))],
            $log->getArrayCopy(),
        );
    }

    /**
     * @return list<string>
     */
    private function recordedCalls(): array
    {
        if (!is_file($this->markerPath)) {
            return [];
        }

        return array_map(
            static fn(string $line) => (string)preg_replace('/ --reference=\S+/', '', $line),
            file($this->markerPath, FILE_IGNORE_NEW_LINES) ?: [],
        );
    }

    private function createCombatLog(): string
    {
        $path = $this->temporaryFile('combatlog-');
        file_put_contents($path, self::HEADER . PHP_EOL);

        return $path;
    }

    private function temporaryFile(string $prefix): string
    {
        $path = tempnam(sys_get_temp_dir(), $prefix);
        $this->assertIsString($path);
        $this->temporaryFiles[] = $path;

        return $path;
    }
}
