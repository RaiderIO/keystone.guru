<?php

namespace Tests\Feature\Console\Commands\CombatLog;

use App\Models\Season;
use App\Service\RaiderIO\Dtos\CombatLogSegment;
use App\Service\RaiderIO\Dtos\CombatLogSegmentsResponse;
use App\Service\RaiderIO\Dtos\CombatLogSegmentsResult;
use App\Service\RaiderIO\Enums\CombatLogSegmentsUnavailableReason;
use App\Service\RaiderIO\RaiderIOApiServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Mockery;
use Mockery\Expectation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Console')]
#[Group('CombatLog')]
final class DownloadCombatLogRunsCommandTest extends PublicTestCase
{
    private Season $season;

    private string $outputDir;

    private string $outputDirPath;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();

        $this->season        = Season::query()->firstOrFail();
        $this->outputDir     = sprintf('test-downloadruns-%s', uniqid());
        $this->outputDirPath = storage_path(sprintf('app/%s', $this->outputDir));

        $seasonServiceMock = Mockery::mock(SeasonServiceInterface::class);
        $seasonServiceMock->shouldReceive('getCurrentSeason')->andReturn($this->season);

        /** @var SeasonServiceInterface $seasonService */
        $seasonService = $seasonServiceMock;
        app()->instance(SeasonServiceInterface::class, $seasonService);
    }

    #[\Override]
    protected function tearDown(): void
    {
        if (File::isDirectory($this->outputDirPath)) {
            File::deleteDirectory($this->outputDirPath);
        }

        parent::tearDown();
    }

    #[Test]
    public function handle_givenExplicitRunWithSegments_downloadsEachSegmentAndReportsSummary(): void
    {
        // Arrange
        $runId = 5001;

        $segments = [
            new CombatLogSegment(id: 1, type: 'part', downloadUrl: 'https://example.test/logs/part1.txt.gz?sig=abc'),
            new CombatLogSegment(id: 2, type: 'part', downloadUrl: 'https://example.test/logs/part2.txt.gz?sig=def'),
        ];

        $raiderIOServiceMock = Mockery::mock(RaiderIOApiServiceInterface::class);
        /** @var Expectation $expectation */
        $expectation = $raiderIOServiceMock->shouldReceive('getCombatLogSegmentsForRun');
        $expectation->once()
            ->with($this->season, $runId, null)
            ->andReturn(CombatLogSegmentsResult::available(new CombatLogSegmentsResponse(sourceUserId: 1, segments: $segments)));

        /** @var RaiderIOApiServiceInterface $raiderIOService */
        $raiderIOService = $raiderIOServiceMock;
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOService);

        Http::fake(['https://example.test/logs/*' => static fn(): PromiseInterface => Http::response("fixture-combat-log-content\n")]);

        // Act
        // Note: expectsOutputToContain() matches one written line per assertion — the summary is a single
        // info() line, so all its fields are asserted together in one substring rather than split across
        // several expectsOutputToContain() calls (only the first would ever be matched against that line).
        $this->artisan('combatlog:downloadruns', [
            '--run'        => [$runId],
            '--output-dir' => $this->outputDir,
        ])
            ->assertSuccessful()
            ->expectsOutputToContain('runs_ok=1 runs_failed=0 files=2')
            ->expectsOutputToContain('combatlog:extractdata');

        // Assert
        $segment1Path = sprintf('%s/run_%d_segment_1.txt', $this->outputDirPath, $runId);
        $segment2Path = sprintf('%s/run_%d_segment_2.txt', $this->outputDirPath, $runId);

        $this->assertFileExists($segment1Path);
        $this->assertFileExists($segment2Path);
        $this->assertStringContainsString('fixture-combat-log-content', (string)file_get_contents($segment1Path));
    }

    #[Test]
    public function handle_givenExplicitRunWithSeasonOption_requestsTheSegmentsFromThatSeason(): void
    {
        // Arrange
        $runId = 5010;

        $segments = [
            new CombatLogSegment(id: 1, type: 'part', downloadUrl: 'https://example.test/logs/part1.txt.gz?sig=abc'),
        ];

        $raiderIOServiceMock = Mockery::mock(RaiderIOApiServiceInterface::class);
        /** @var Expectation $expectation */
        $expectation = $raiderIOServiceMock->shouldReceive('getCombatLogSegmentsForRun');
        $expectation->once()
            ->with($this->season, $runId, 'season-mn-2-ptr')
            ->andReturn(CombatLogSegmentsResult::available(new CombatLogSegmentsResponse(sourceUserId: 1, segments: $segments)));

        /** @var RaiderIOApiServiceInterface $raiderIOService */
        $raiderIOService = $raiderIOServiceMock;
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOService);

        Http::fake(['https://example.test/logs/*' => static fn(): PromiseInterface => Http::response("fixture-combat-log-content\n")]);

        // Act + Assert
        $this->artisan('combatlog:downloadruns', [
            '--run'        => [$runId],
            '--season'     => 'mn-2',
            '--ptr'        => true,
            '--output-dir' => $this->outputDir,
        ])
            ->assertSuccessful()
            ->expectsOutputToContain('runs_ok=1 runs_failed=0 files=1');
    }

    #[Test]
    public function handle_givenNullSegmentsResponse_warnsAndContinuesWithoutFailingTheCommand(): void
    {
        // Arrange
        $runId = 5002;

        $raiderIOServiceMock = Mockery::mock(RaiderIOApiServiceInterface::class);
        /** @var Expectation $expectation */
        $expectation = $raiderIOServiceMock->shouldReceive('getCombatLogSegmentsForRun');
        $expectation->once()
            ->with($this->season, $runId, null)
            ->andReturn(CombatLogSegmentsResult::unavailable(CombatLogSegmentsUnavailableReason::NotUploadedYet));

        /** @var RaiderIOApiServiceInterface $raiderIOService */
        $raiderIOService = $raiderIOServiceMock;
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOService);

        Http::fake(['https://example.test/logs/*' => static fn(): PromiseInterface => Http::response("fixture-combat-log-content\n")]);

        // Act + Assert
        $this->artisan('combatlog:downloadruns', [
            '--run'        => [$runId],
            '--output-dir' => $this->outputDir,
        ])
            ->assertSuccessful()
            ->expectsOutputToContain('no combat log segments available')
            ->expectsOutputToContain('runs_ok=0 runs_failed=1 files=0');
    }

    #[Test]
    public function handle_givenASegmentThatIsNotACombatLog_deletesItAndCountsTheRunAsFailed(): void
    {
        // Arrange - an error document served with a 200
        $runId = 5003;

        $this->mockSegmentsForRun($runId, [
            new CombatLogSegment(id: 1, type: 'part', downloadUrl: 'https://example.test/logs/part1.txt.gz?sig=abc'),
        ]);

        Http::fake(['https://example.test/logs/*' => Http::response("<Error><Code>AccessDenied</Code></Error>\n")]);

        // Act
        $this->artisan('combatlog:downloadruns', [
            '--run'        => [$runId],
            '--output-dir' => $this->outputDir,
        ])
            ->assertSuccessful()
            ->expectsOutputToContain(sprintf('Run %d segment 1 — downloaded file is not a combat log', $runId))
            ->expectsOutputToContain('runs_ok=0 runs_failed=1 files=0');

        // Assert
        $this->assertFileDoesNotExist(sprintf('%s/run_%d_segment_1.txt', $this->outputDirPath, $runId));
    }

    #[Test]
    #[DataProvider('failedDownloadProvider')]
    public function handle_givenOneSegmentDownloadFails_countsTheRunAsFailedAndKeepsTheOtherSegments(?int $status): void
    {
        // Arrange
        $runId = 5004;

        $this->mockSegmentsForRun($runId, [
            new CombatLogSegment(id: 1, type: 'part', downloadUrl: 'https://example.test/logs/part1.txt.gz?sig=abc'),
            new CombatLogSegment(id: 2, type: 'part', downloadUrl: 'https://example.test/logs/part2.txt.gz?sig=def'),
        ]);

        Http::fake([
            'https://example.test/logs/part1*' => $status === null
                ? Http::failedConnection('cURL error 28: Operation timed out')
                : Http::response('fixture-combat-log-content', $status),
            'https://example.test/logs/part2*' => Http::response("fixture-combat-log-content\n"),
        ]);

        // Act
        $this->artisan('combatlog:downloadruns', [
            '--run'        => [$runId],
            '--output-dir' => $this->outputDir,
        ])
            ->assertSuccessful()
            ->expectsOutputToContain(sprintf('Run %d segment 1 — download failed', $runId))
            ->expectsOutputToContain('runs_ok=0 runs_failed=1 files=1');

        // Assert
        $this->assertFileDoesNotExist(sprintf('%s/run_%d_segment_1.txt', $this->outputDirPath, $runId));
        $this->assertFileExists(sprintf('%s/run_%d_segment_2.txt', $this->outputDirPath, $runId));
    }

    /**
     * @return array<string, array{int|null}>
     */
    public static function failedDownloadProvider(): array
    {
        return [
            'timed out'                 => [null],
            'expired or denied request' => [403],
        ];
    }

    #[Test]
    public function handle_givenSegment_allowsMoreTimeThanTheDefault(): void
    {
        // Arrange
        $runId = 5005;
        $this->mockSegmentsForRun($runId, [
            new CombatLogSegment(id: 1, type: 'part', downloadUrl: 'https://example.test/logs/part1.txt.gz?sig=abc'),
        ]);
        $sentOptions = [];
        Http::fake(function (Request $request, array $options) use (&$sentOptions): PromiseInterface {
            $sentOptions = $options;

            return Http::response("fixture-combat-log-content\n");
        });

        // Act
        $this->artisan('combatlog:downloadruns', [
            '--run'        => [$runId],
            '--output-dir' => $this->outputDir,
        ])->assertSuccessful()->run();

        // Assert
        $this->assertSame(3, $sentOptions['connect_timeout']);
        $this->assertSame(120, $sentOptions['timeout']);
    }

    /**
     * @param array<int, CombatLogSegment> $segments
     */
    private function mockSegmentsForRun(int $runId, array $segments): void
    {
        $raiderIOServiceMock = Mockery::mock(RaiderIOApiServiceInterface::class);
        /** @var Expectation $expectation */
        $expectation = $raiderIOServiceMock->shouldReceive('getCombatLogSegmentsForRun');
        $expectation->once()
            ->with($this->season, $runId, null)
            ->andReturn(CombatLogSegmentsResult::available(new CombatLogSegmentsResponse(sourceUserId: 1, segments: $segments)));

        /** @var RaiderIOApiServiceInterface $raiderIOService */
        $raiderIOService = $raiderIOServiceMock;
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOService);
    }
}
