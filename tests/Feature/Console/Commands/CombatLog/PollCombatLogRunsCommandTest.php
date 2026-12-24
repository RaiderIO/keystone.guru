<?php

namespace Tests\Feature\Console\Commands\CombatLog;

use App\Jobs\CombatLog\ProcessCombatLogSegments;
use App\Models\CharacterClassSpecialization;
use App\Models\CharacterRace;
use App\Models\CombatLog\ParsedCombatLog;
use App\Models\Dungeon;
use App\Models\Season;
use App\Service\CombatLog\CombatLogParsingCriteriaServiceInterface;
use App\Service\CombatLog\CombatLogPollingBandServiceInterface;
use App\Service\CombatLog\CombatLogPollingHealthServiceInterface;
use App\Service\CombatLog\Dtos\CombatLogParsingCriterionCheck;
use App\Service\CombatLog\Dtos\KeyLevelBand;
use App\Service\CombatLog\Dtos\PollingBudgetWindow;
use App\Service\CombatLog\Enums\CombatLogPollingFailureReason;
use App\Service\RaiderIO\Dtos\SearchAdvancedRun;
use App\Service\RaiderIO\Dtos\SearchAdvancedRunsFilter;
use App\Service\RaiderIO\Dtos\SearchAdvancedRunsResponse;
use App\Service\RaiderIO\RaiderIOApiServiceInterface;
use App\Service\Season\SeasonService;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\MockObject\MockObject;
use ReflectionClass;
use RuntimeException;
use Tests\Feature\Traits\TravelsToSeasonlessExpansion;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('CombatLog')]
#[AllowMockObjectsWithoutExpectations]
#[Group(Tier::FULL)]
final class PollCombatLogRunsCommandTest extends PublicTestCase
{
    use TravelsToSeasonlessExpansion;

    private Dungeon $dungeon;

    private CharacterClassSpecialization $spec;

    private Season $season;

    private KeyLevelBand $spreadBand;

    private KeyLevelBand $topBand;

    private CharacterRace $nightElf;

    private int $challengeModeId;

    /** @var SearchAdvancedRunsFilter[] */
    private array $capturedFilters = [];

    /** @var array<int, int> */
    private array $capturedMythicLevelMins = [];

    /** @var array<int, int|null> */
    private array $capturedMythicLevelMaxes = [];

    /**
     * @throws Exception
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->dungeon = Dungeon::query()->whereNotNull('challenge_mode_id')->firstOrFail();
        self::assertNotNull($this->dungeon->challenge_mode_id);
        $this->challengeModeId = $this->dungeon->challenge_mode_id;
        $this->spec            = CharacterClassSpecialization::query()->firstOrFail();
        $this->season          = Season::query()->firstOrFail();
        $this->nightElf        = CharacterRace::query()->with('faction')->where('key', CharacterRace::CHARACTER_RACE_NIGHT_ELF)->firstOrFail();
        $this->spreadBand      = new KeyLevelBand(12, 16);
        $this->topBand         = new KeyLevelBand(22, null);

        $seasonService = $this->createStubPublic(SeasonServiceInterface::class);
        $seasonService->method('getSeasonAt')->willReturn($this->season);
        app()->instance(SeasonServiceInterface::class, $seasonService);

        $bandService = $this->createStubPublic(CombatLogPollingBandServiceInterface::class);
        $bandService->method('getSpreadBands')->willReturn([$this->spreadBand]);
        $bandService->method('getSpreadBandForHour')->willReturn($this->spreadBand);
        $bandService->method('getTopBand')->willReturn($this->topBand);
        $bandService->method('getBudgetWindowForBand')->willReturn(PollingBudgetWindow::full());
        app()->instance(CombatLogPollingBandServiceInterface::class, $bandService);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenDungeonEligible_dispatchesJobsForReturnedRuns(): void
    {
        // Arrange
        Bus::fake();

        $run = $this->makeRun(1001, $this->challengeModeId);

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->method('shouldParse')->willReturn(true);
        $criteriaService->expects($this->once())->method('recordParsed');
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService(spreadRuns: [$run]);

        try {
            // Act
            $this->artisan('combatlog:pollruns')->assertSuccessful();

            // Assert
            Bus::assertDispatched(ProcessCombatLogSegments::class);
        } finally {
            ParsedCombatLog::query()->where('run_id', $run->id)->delete();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenNoCurrentSeason_dispatchesNothing(): void
    {
        // Arrange - an eligible run, so only the current expansion having no season keeps it from being dispatched
        Bus::fake();

        $run = $this->makeRun(1003, $this->challengeModeId);

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->method('shouldParse')->willReturn(true);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService(spreadRuns: [$run]);

        app()->instance(SeasonServiceInterface::class, app(SeasonService::class));
        $this->travelToSeasonlessExpansion();

        try {
            // Act
            $this->artisan('combatlog:pollruns')->assertSuccessful();

            // Assert
            Bus::assertNotDispatched(ProcessCombatLogSegments::class);
        } finally {
            ParsedCombatLog::query()->where('run_id', $run->id)->delete();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenDungeonEligible_dispatchesJobCarryingTheRecordedCriteriaAndDate(): void
    {
        // Arrange - the job needs both to give the budget back if the run turns out to yield nothing (#4173)
        Bus::fake();

        $run = $this->makeRun(1002, $this->challengeModeId);

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->method('shouldParse')->willReturn(true);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService(spreadRuns: [$run]);

        try {
            // Act
            $this->artisan('combatlog:pollruns')->assertSuccessful();

            // Assert
            Bus::assertDispatched(ProcessCombatLogSegments::class, function (ProcessCombatLogSegments $job): bool {
                $reflection   = new ReflectionClass($job);
                $criteria     = $reflection->getProperty('criteria')->getValue($job);
                $criteriaDate = $reflection->getProperty('criteriaDate')->getValue($job);

                $this->assertNotEmpty($criteria);
                $this->assertContainsOnlyInstancesOf(CombatLogParsingCriterionCheck::class, $criteria);
                $this->assertSame(Carbon::now()->toDateString(), $criteriaDate);

                return true;
            });
        } finally {
            ParsedCombatLog::query()->where('run_id', $run->id)->delete();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenSearchResponseWithoutTotal_countsSearchApiFailure(): void
    {
        // Arrange - a null total is Raider.IO having answered with something that isn't a run listing
        Bus::fake();

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->method('shouldParse')->willReturn(true);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $raiderIOApiService = $this->createStubPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->method('searchAdvancedRuns')->willReturn(new SearchAdvancedRunsResponse([], null));
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        $healthService = $this->createMockPublic(CombatLogPollingHealthServiceInterface::class);
        $healthService->expects($this->atLeastOnce())
            ->method('recordFailure')
            ->with(CombatLogPollingFailureReason::SearchApiError);
        $healthService->expects($this->never())->method('recordDispatched');
        app()->instance(CombatLogPollingHealthServiceInterface::class, $healthService);

        // Act + Assert
        $this->artisan('combatlog:pollruns')->assertSuccessful();
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenEmptySearchResultWithTotal_countsNoFailure(): void
    {
        // Arrange - a narrow filter legitimately matching nothing is an answer, not an error
        Bus::fake();

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->method('shouldParse')->willReturn(true);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService();

        $healthService = $this->createMockPublic(CombatLogPollingHealthServiceInterface::class);
        $healthService->expects($this->never())->method('recordFailure');
        app()->instance(CombatLogPollingHealthServiceInterface::class, $healthService);

        // Act + Assert
        $this->artisan('combatlog:pollruns')->assertSuccessful();
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenRunAlreadyInParsedCombatLogs_skipsRun(): void
    {
        // Arrange
        Bus::fake();

        $runId = 9001;
        $run   = $this->makeRun($runId, $this->challengeModeId);

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->method('shouldParse')->willReturn(true);
        $criteriaService->expects($this->never())->method('recordParsed');
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService(spreadRuns: [$run]);

        try {
            ParsedCombatLog::create(['run_id' => $runId]);

            // Act
            $this->artisan('combatlog:pollruns')->assertSuccessful();

            // Assert
            Bus::assertNotDispatched(ProcessCombatLogSegments::class);
        } finally {
            ParsedCombatLog::query()->where('run_id', $runId)->delete();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenRunWithoutARow_dispatchesItWithLeaveToRetry(): void
    {
        // Arrange
        Bus::fake();

        $run = $this->makeRun(9104, $this->challengeModeId);

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->method('shouldParse')->willReturn(true);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService(spreadRuns: [$run]);

        try {
            // Act
            $this->artisan('combatlog:pollruns')->assertSuccessful();

            // Assert
            Bus::assertDispatched(ProcessCombatLogSegments::class, function (ProcessCombatLogSegments $job): bool {
                $this->assertTrue((new ReflectionClass($job))->getProperty('mayRetry')->getValue($job));

                return true;
            });
        } finally {
            ParsedCombatLog::query()->where('run_id', $run->id)->delete();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenRunDueForRetry_redispatchesItWithoutAnotherRetry(): void
    {
        // Arrange
        Bus::fake();

        $runId = 9101;
        $run   = $this->makeRun($runId, $this->challengeModeId);

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->method('shouldParse')->willReturn(true);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService(spreadRuns: [$run]);

        try {
            $this->insertParsedCombatLogWithRetry($runId, retryAfter: Carbon::now()->subMinute(), updatedAt: Carbon::now()->subHour());

            // Act
            $this->artisan('combatlog:pollruns')->assertSuccessful();

            // Assert
            Bus::assertDispatchedTimes(ProcessCombatLogSegments::class, 1);
            Bus::assertDispatched(ProcessCombatLogSegments::class, function (ProcessCombatLogSegments $job): bool {
                $this->assertFalse((new ReflectionClass($job))->getProperty('mayRetry')->getValue($job));

                return true;
            });
        } finally {
            ParsedCombatLog::query()->where('run_id', $runId)->delete();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenRunDueForRetryPolledTwice_redispatchesItOnlyOnce(): void
    {
        // Arrange
        Bus::fake();

        $runId = 9102;
        $run   = $this->makeRun($runId, $this->challengeModeId);

        // Counted at the budget rather than on the bus: the job's unique lock is never released under
        // Bus::fake(), so it alone would swallow a second dispatch that production would let through.
        $timesRecorded   = 0;
        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->method('shouldParse')->willReturn(true);
        $criteriaService->method('recordParsed')->willReturnCallback(static function () use (&$timesRecorded): void {
            $timesRecorded++;
        });
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService(spreadRuns: [$run]);

        $firstPoll = Carbon::now()->startOfSecond();

        try {
            $this->insertParsedCombatLogWithRetry($runId, retryAfter: $firstPoll->copy()->subMinute(), updatedAt: $firstPoll->copy()->subHour());

            // Act
            Carbon::setTestNow($firstPoll);
            $this->artisan('combatlog:pollruns')->assertSuccessful();
            Carbon::setTestNow($firstPoll->copy()->addHour());
            $this->artisan('combatlog:pollruns')->assertSuccessful();

            // Assert
            $this->assertSame(1, $timesRecorded);
        } finally {
            Carbon::setTestNow();
            ParsedCombatLog::query()->where('run_id', $runId)->delete();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenRetryDispatchThrows_redispatchesItOnceOnALaterPoll(): void
    {
        // Arrange
        Bus::fake();

        $runId = 9105;
        $run   = $this->makeRun($runId, $this->challengeModeId);

        $timesRecorded   = 0;
        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->method('shouldParse')->willReturn(true);
        $criteriaService->method('recordParsed')->willReturnCallback(static function () use (&$timesRecorded): void {
            if (++$timesRecorded === 1) {
                throw new RuntimeException('criteria table unavailable');
            }
        });
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService(spreadRuns: [$run]);

        $firstPoll = Carbon::now()->startOfSecond();

        try {
            $this->insertParsedCombatLogWithRetry($runId, retryAfter: $firstPoll->copy()->subMinute(), updatedAt: $firstPoll->copy()->subHour());

            Carbon::setTestNow($firstPoll);

            try {
                $this->artisan('combatlog:pollruns')->run();
            } catch (RuntimeException) {
            }

            // Act
            Carbon::setTestNow($firstPoll->copy()->addHour());
            $this->artisan('combatlog:pollruns')->assertSuccessful();

            // Assert
            Bus::assertDispatchedTimes(ProcessCombatLogSegments::class, 1);
        } finally {
            Carbon::setTestNow();
            ParsedCombatLog::query()->where('run_id', $runId)->delete();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenRetryNotDueYet_skipsRun(): void
    {
        // Arrange
        Bus::fake();

        $runId = 9103;
        $run   = $this->makeRun($runId, $this->challengeModeId);

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->method('shouldParse')->willReturn(true);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService(spreadRuns: [$run]);

        try {
            $this->insertParsedCombatLogWithRetry($runId, retryAfter: Carbon::now()->addMinutes(20), updatedAt: Carbon::now()->subMinutes(10));

            // Act
            $this->artisan('combatlog:pollruns')->assertSuccessful();

            // Assert
            Bus::assertNotDispatched(ProcessCombatLogSegments::class);
        } finally {
            ParsedCombatLog::query()->where('run_id', $runId)->delete();
        }
    }

    /**
     * Two containers firing the same top-of-hour poll (#4439): the other process inserts the run
     * between this one's already-parsed lookup and its own insert. The unique index on run_id is
     * the arbiter; the loser must count the run as skipped instead of crashing, dispatching a
     * duplicate job or consuming criterion budget for a run somebody else is already parsing.
     *
     * @throws Exception
     */
    #[Test]
    public function handle_givenRunClaimedByAnotherProcessAfterLookup_countsRunAsSkippedWithoutDispatching(): void
    {
        // Arrange - shouldParse() runs once before the API call and once per run right before
        // dispatchRun(), i.e. after markAlreadyParsedRuns() has already done its lookup
        Bus::fake();

        $runId = 9002;
        $run   = $this->makeRun($runId, $this->challengeModeId);

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->method('shouldParse')->willReturnCallback(static function () use ($runId): bool {
            static $calls = 0;

            if (++$calls === 2) {
                ParsedCombatLog::create(['run_id' => $runId]);
            }

            return true;
        });
        $criteriaService->expects($this->never())->method('recordParsed');
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $healthService = $this->createMockPublic(CombatLogPollingHealthServiceInterface::class);
        $healthService->expects($this->never())->method('recordDispatched');
        app()->instance(CombatLogPollingHealthServiceInterface::class, $healthService);

        $this->mockRaiderIOApiService(spreadRuns: [$run]);

        try {
            // Act
            $this->artisan('combatlog:pollruns')
                ->expectsOutputToContain('dispatched=0 skipped_parsed=1')
                ->assertSuccessful();

            // Assert
            Bus::assertNotDispatched(ProcessCombatLogSegments::class);
            $this->assertSame(1, ParsedCombatLog::query()->where('run_id', $runId)->count());
        } finally {
            ParsedCombatLog::query()->where('run_id', $runId)->delete();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenRecordParsedThrowsAfterClaim_releasesTheClaimAndRethrows(): void
    {
        // Arrange
        Bus::fake();

        $runId = 9003;
        $run   = $this->makeRun($runId, $this->challengeModeId);

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->method('shouldParse')->willReturn(true);
        $criteriaService->method('recordParsed')->willThrowException(new RuntimeException('criteria table unavailable'));
        $criteriaService->expects($this->never())->method('releaseParsed');
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $healthService = $this->createMockPublic(CombatLogPollingHealthServiceInterface::class);
        $healthService->expects($this->never())->method('recordDispatched');
        app()->instance(CombatLogPollingHealthServiceInterface::class, $healthService);

        $this->mockRaiderIOApiService(spreadRuns: [$run]);

        try {
            // Act
            $thrown = null;

            try {
                $this->artisan('combatlog:pollruns')->run();
            } catch (RuntimeException $runtimeException) {
                $thrown = $runtimeException;
            }

            // Assert
            $this->assertNotNull($thrown);
            $this->assertSame('criteria table unavailable', $thrown->getMessage());
            Bus::assertNotDispatched(ProcessCombatLogSegments::class);
            $this->assertSame(0, ParsedCombatLog::query()->where('run_id', $runId)->count());
        } finally {
            ParsedCombatLog::query()->where('run_id', $runId)->delete();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenDispatchThrowsAfterBudgetRecorded_releasesTheClaimAndTheBudgetAndRethrows(): void
    {
        // Arrange
        $runId = 9004;
        $run   = $this->makeRun($runId, $this->challengeModeId);

        $recordedCriteria = null;
        $recordedDate     = null;
        $releasedCriteria = null;
        $releasedDate     = null;

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->method('shouldParse')->willReturn(true);
        $criteriaService->method('recordParsed')->willReturnCallback(
            function (int $version, array $criteria, ?string $date) use (&$recordedCriteria, &$recordedDate): void {
                $recordedCriteria = $criteria;
                $recordedDate     = $date;
            },
        );
        $criteriaService->expects($this->once())->method('releaseParsed')->willReturnCallback(
            function (int $version, array $criteria, string $date) use (&$releasedCriteria, &$releasedDate): void {
                $releasedCriteria = $criteria;
                $releasedDate     = $date;
            },
        );
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $healthService = $this->createMockPublic(CombatLogPollingHealthServiceInterface::class);
        $healthService->expects($this->never())->method('recordDispatched');
        app()->instance(CombatLogPollingHealthServiceInterface::class, $healthService);

        $dispatcher = $this->createStubPublic(Dispatcher::class);
        $dispatcher->method('dispatch')->willThrowException(new RuntimeException('queue connection refused'));
        app()->instance(Dispatcher::class, $dispatcher);

        $this->mockRaiderIOApiService(spreadRuns: [$run]);

        try {
            // Act
            $thrown = null;

            try {
                $this->artisan('combatlog:pollruns')->run();
            } catch (RuntimeException $runtimeException) {
                $thrown = $runtimeException;
            }

            // Assert
            $this->assertNotNull($thrown);
            $this->assertSame('queue connection refused', $thrown->getMessage());
            $this->assertNotNull($recordedCriteria);
            $this->assertSame($recordedCriteria, $releasedCriteria);
            $this->assertSame($recordedDate, $releasedDate);
            $this->assertSame(0, ParsedCombatLog::query()->where('run_id', $runId)->count());
        } finally {
            ParsedCombatLog::query()->where('run_id', $runId)->delete();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenSpecEligible_dispatchesJobForReturnedRun(): void
    {
        // Arrange
        Bus::fake();

        $run = $this->makeRun(2001, $this->challengeModeId, [$this->spec->specialization_id]);

        $criteriaService = $this->makeCriteriaService(eligibleSpecs: collect([$this->spec]));
        $criteriaService->method('shouldParse')->willReturn(true);
        $criteriaService->expects($this->once())->method('recordParsed');
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService(spreadRuns: [$run]);

        try {
            // Act
            $this->artisan('combatlog:pollruns')->assertSuccessful();

            // Assert
            Bus::assertDispatched(ProcessCombatLogSegments::class);
        } finally {
            ParsedCombatLog::query()->where('run_id', $run->id)->delete();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenAllCriteriaAtThreshold_dispatchesNoJobs(): void
    {
        // Arrange
        Bus::fake();

        $criteriaService = $this->makeCriteriaService();
        $criteriaService->expects($this->never())->method('shouldParse');
        $criteriaService->expects($this->never())->method('recordParsed');
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService();

        // Act
        $this->artisan('combatlog:pollruns')->assertSuccessful();

        // Assert
        Bus::assertNotDispatched(ProcessCombatLogSegments::class);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenCriterionReachesThresholdMidLoop_skipsRemainingRuns(): void
    {
        // Arrange
        Bus::fake();

        $run1 = $this->makeRun(3001, $this->challengeModeId);
        $run2 = $this->makeRun(3002, $this->challengeModeId);

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        // Pre-check passes, but inner check fails after first run is processed
        $criteriaService->method('shouldParse')->willReturnOnConsecutiveCalls(true, true, false);
        $criteriaService->expects($this->once())->method('recordParsed');
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService(spreadRuns: [$run1, $run2]);

        try {
            // Act
            $this->artisan('combatlog:pollruns')->assertSuccessful();

            // Assert — only run1 dispatched; run2 skipped because criterion reached threshold
            Bus::assertDispatchedTimes(ProcessCombatLogSegments::class, 1);
        } finally {
            ParsedCombatLog::query()->whereIn('run_id', [$run1->id, $run2->id])->delete();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenCriterionAlreadyAtThresholdBeforeApiCall_skipsApiCall(): void
    {
        // Arrange
        Bus::fake();

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        // Pre-check fails immediately — criterion was filled by an earlier dispatch
        $criteriaService->method('shouldParse')->willReturn(false);
        $criteriaService->expects($this->never())->method('recordParsed');
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService();

        // Act
        $this->artisan('combatlog:pollruns')->assertSuccessful();

        // Assert — the only call left is the top band one, which never consults a budget
        Bus::assertNotDispatched(ProcessCombatLogSegments::class);
        $this->assertSame([$this->topBand->min], $this->capturedMythicLevelMins);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenThisHoursBand_queriesRaiderIOForThatBandOnly(): void
    {
        // Arrange
        Bus::fake();

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->method('shouldParse')->willReturn(true);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService();

        // Act
        $this->artisan('combatlog:pollruns')->assertSuccessful();

        // Assert — one call for this hour's spread band, one for the top band
        $this->assertSame([$this->spreadBand->min, $this->topBand->min], $this->capturedMythicLevelMins);
        $this->assertSame([$this->spreadBand->max, null], $this->capturedMythicLevelMaxes);
    }

    /**
     * The whole point of the top band: those runs are parsed no matter how full the day's budgets
     * already are.
     *
     * @throws Exception
     */
    #[Test]
    public function handle_givenTopBandRunAndExhaustedBudgets_dispatchesRunAnyway(): void
    {
        // Arrange
        Bus::fake();

        $run = $this->makeRun(4001, $this->challengeModeId, mythicLevel: 23);

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->method('shouldParse')->willReturn(false);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService(topRuns: [$run]);

        try {
            // Act
            $this->artisan('combatlog:pollruns')->assertSuccessful();

            // Assert
            Bus::assertDispatchedTimes(ProcessCombatLogSegments::class, 1);
        } finally {
            ParsedCombatLog::query()->where('run_id', $run->id)->delete();
        }
    }

    /**
     * Counting an always-parsed run against the spread bands would let the top band eat the budget
     * of the very bands it is supposed to leave alone.
     *
     * @throws Exception
     */
    #[Test]
    public function handle_givenTopBandRun_recordsItAgainstTheTopBandOnly(): void
    {
        // Arrange
        Bus::fake();

        $run = $this->makeRun(4002, $this->challengeModeId, mythicLevel: 23);

        /** @var array<int, CombatLogParsingCriterionCheck> $recordedCriteria */
        $recordedCriteria = [];

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->method('shouldParse')->willReturn(false);
        $criteriaService->method('recordParsed')->willReturnCallback(
            function (int $version, array $criteria) use (&$recordedCriteria): void {
                $recordedCriteria = array_merge($recordedCriteria, $criteria);
            },
        );
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService(topRuns: [$run]);

        try {
            // Act
            $this->artisan('combatlog:pollruns')->assertSuccessful();

            // Assert
            $this->assertNotEmpty($recordedCriteria);
            foreach ($recordedCriteria as $criterion) {
                $this->assertTrue($criterion->getBand()->isTopBand());
                $this->assertSame($this->topBand->min, $criterion->getBand()->min);
            }
        } finally {
            ParsedCombatLog::query()->where('run_id', $run->id)->delete();
        }
    }

    /**
     * An hour in which no new top run appeared finds nothing but already-parsed runs on page one,
     * and any top run pushed past page one by a burst would never be reached at all.
     *
     * @throws Exception
     */
    #[Test]
    public function handle_givenTopBandPageFullyParsed_pagesToTheNextOffset(): void
    {
        // Arrange
        Bus::fake();

        config(['keystoneguru.raider_io.combat_log_polling.limit' => 2]);

        $parsedRuns = [
            $this->makeRun(4101, $this->challengeModeId, mythicLevel: 23),
            $this->makeRun(4102, $this->challengeModeId, mythicLevel: 23),
        ];
        $freshRun = $this->makeRun(4103, $this->challengeModeId, mythicLevel: 23);

        $criteriaService = $this->makeCriteriaService();
        $criteriaService->method('shouldParse')->willReturn(false);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiServiceWithTopBandPages([$parsedRuns, [$freshRun]]);

        $runIds = [4101, 4102, 4103];

        try {
            foreach ($parsedRuns as $parsedRun) {
                ParsedCombatLog::create(['run_id' => $parsedRun->id]);
            }

            // Act
            $this->artisan('combatlog:pollruns')->assertSuccessful();

            // Assert
            $this->assertSame([0, 2], $this->capturedTopBandOffsets());
            Bus::assertDispatchedTimes(ProcessCombatLogSegments::class, 1);
        } finally {
            ParsedCombatLog::query()->whereIn('run_id', $runIds)->delete();
        }
    }

    /**
     * The top band consults no budget, so an unbounded walk over a result set of thousands would
     * queue every one of them.
     *
     * @throws Exception
     */
    #[Test]
    public function handle_givenEveryTopBandPageFullyParsed_stopsAtTheConfiguredPageCap(): void
    {
        // Arrange
        Bus::fake();

        config([
            'keystoneguru.raider_io.combat_log_polling.limit'              => 2,
            'keystoneguru.raider_io.combat_log_polling.top_band.max_pages' => 3,
        ]);

        $parsedRuns = [
            $this->makeRun(4111, $this->challengeModeId, mythicLevel: 23),
            $this->makeRun(4112, $this->challengeModeId, mythicLevel: 23),
        ];

        $criteriaService = $this->makeCriteriaService();
        $criteriaService->method('shouldParse')->willReturn(false);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        // Every page holds the same already-parsed runs, so no page ever dispatches anything
        $this->mockRaiderIOApiServiceWithTopBandPages([$parsedRuns], repeatLastPage: true);

        $runIds = [4111, 4112];

        try {
            foreach ($parsedRuns as $parsedRun) {
                ParsedCombatLog::create(['run_id' => $parsedRun->id]);
            }

            // Act
            $this->artisan('combatlog:pollruns')->assertSuccessful();

            // Assert
            $this->assertSame([0, 2, 4], $this->capturedTopBandOffsets());
            Bus::assertNotDispatched(ProcessCombatLogSegments::class);
        } finally {
            ParsedCombatLog::query()->whereIn('run_id', $runIds)->delete();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenTopBandPageYieldingADispatch_doesNotPageFurther(): void
    {
        // Arrange
        Bus::fake();

        config(['keystoneguru.raider_io.combat_log_polling.limit' => 2]);

        $freshRuns = [
            $this->makeRun(4121, $this->challengeModeId, mythicLevel: 23),
            $this->makeRun(4122, $this->challengeModeId, mythicLevel: 23),
        ];

        $criteriaService = $this->makeCriteriaService();
        $criteriaService->method('shouldParse')->willReturn(false);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiServiceWithTopBandPages([$freshRuns], repeatLastPage: true);

        $runIds = [4121, 4122];

        try {
            // Act
            $this->artisan('combatlog:pollruns')->assertSuccessful();

            // Assert
            $this->assertSame([0], $this->capturedTopBandOffsets());
            Bus::assertDispatchedTimes(ProcessCombatLogSegments::class, 2);
        } finally {
            ParsedCombatLog::query()->whereIn('run_id', $runIds)->delete();
        }
    }

    /**
     * Every poll well-formed, thousands of runs matching, and nothing dispatched. Without this
     * counter nothing observes that state, so nothing can report it either.
     *
     * @throws Exception
     */
    #[Test]
    public function handle_givenTopBandWithRunsAvailableAndNoneDispatched_recordsAnIdleTopBandPoll(): void
    {
        // Arrange
        Bus::fake();

        $run = $this->makeRun(4201, $this->challengeModeId, mythicLevel: 23);

        $criteriaService = $this->makeCriteriaService();
        $criteriaService->method('shouldParse')->willReturn(false);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService(topRuns: [$run]);

        $healthService = $this->createMockPublic(CombatLogPollingHealthServiceInterface::class);
        $healthService->expects($this->once())->method('recordTopBandPoll')->with(1, 0);
        app()->instance(CombatLogPollingHealthServiceInterface::class, $healthService);

        try {
            ParsedCombatLog::create(['run_id' => $run->id]);

            // Act + Assert
            $this->artisan('combatlog:pollruns')->assertSuccessful();
        } finally {
            ParsedCombatLog::query()->where('run_id', $run->id)->delete();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenTopBandDispatchingARun_recordsANonIdleTopBandPoll(): void
    {
        // Arrange
        Bus::fake();

        $run = $this->makeRun(4202, $this->challengeModeId, mythicLevel: 23);

        $criteriaService = $this->makeCriteriaService();
        $criteriaService->method('shouldParse')->willReturn(false);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService(topRuns: [$run]);

        $healthService = $this->createMockPublic(CombatLogPollingHealthServiceInterface::class);
        $healthService->expects($this->once())->method('recordTopBandPoll')->with(1, 1);
        app()->instance(CombatLogPollingHealthServiceInterface::class, $healthService);

        try {
            // Act + Assert
            $this->artisan('combatlog:pollruns')->assertSuccessful();
        } finally {
            ParsedCombatLog::query()->where('run_id', $run->id)->delete();
        }
    }

    /**
     * A search that came back malformed carries no total, and is already counted as a search
     * failure - counting it as "runs were available and we took none" too would raise a second,
     * misleading signal for one upstream error.
     *
     * @throws Exception
     */
    #[Test]
    public function handle_givenTopBandSearchFailure_recordsNoRunsAvailable(): void
    {
        // Arrange
        Bus::fake();

        $criteriaService = $this->makeCriteriaService();
        $criteriaService->method('shouldParse')->willReturn(false);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $raiderIOApiService = $this->createStubPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->method('searchAdvancedRuns')->willReturn(new SearchAdvancedRunsResponse([], null));
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        $healthService = $this->createMockPublic(CombatLogPollingHealthServiceInterface::class);
        $healthService->expects($this->once())->method('recordTopBandPoll')->with(0, 0);
        app()->instance(CombatLogPollingHealthServiceInterface::class, $healthService);

        // Act + Assert
        $this->artisan('combatlog:pollruns')->assertSuccessful();
    }

    /**
     * The same run legitimately comes back from several criterion queries and again from the top
     * band. Dispatching it more than once wastes a parse, and inserting it twice trips the unique
     * index on parsed_combat_logs.run_id.
     *
     * @throws Exception
     */
    #[Test]
    public function handle_givenSameRunReturnedByMultipleBands_dispatchesItOnce(): void
    {
        // Arrange
        Bus::fake();

        $run = $this->makeRun(5001, $this->challengeModeId, mythicLevel: 23);

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->method('shouldParse')->willReturn(true);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService(spreadRuns: [$run], topRuns: [$run]);

        try {
            // Act
            $this->artisan('combatlog:pollruns')->assertSuccessful();

            // Assert
            Bus::assertDispatchedTimes(ProcessCombatLogSegments::class, 1);
            $this->assertSame(1, ParsedCombatLog::query()->where('run_id', $run->id)->count());
        } finally {
            ParsedCombatLog::query()->where('run_id', $run->id)->delete();
        }
    }

    /**
     * --force deliberately re-queues runs that were parsed before, but re-queuing the same run
     * twice within one invocation is never what is wanted - and it must not insert a second row
     * against the unique index either.
     *
     * @throws Exception
     */
    #[Test]
    public function handle_givenForceAndARunInMultipleBands_dispatchesItOnceAndInsertsNothing(): void
    {
        // Arrange
        Bus::fake();

        $run = $this->makeRun(5003, $this->challengeModeId, mythicLevel: 23);

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->method('shouldParse')->willReturn(true);
        // ProcessCombatLogSegments is unique per run, so a second dispatch never reaches the bus - the budget it
        // would spend a second time does
        $criteriaService->expects($this->once())->method('recordParsed');
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService(spreadRuns: [$run], topRuns: [$run]);

        $selects = 0;
        DB::connection('combatlog')->listen(function (QueryExecuted $query) use (&$selects): void {
            if (str_contains($query->sql, 'parsed_combat_logs') && str_starts_with($query->sql, 'select')) {
                $selects++;
            }
        });

        try {
            // Act
            $this->artisan('combatlog:pollruns', ['--force' => true])->assertSuccessful();

            // Assert - forcing bypasses the already-parsed bookkeeping entirely
            Bus::assertDispatchedTimes(ProcessCombatLogSegments::class, 1);
            $this->assertSame(0, $selects);
            $this->assertSame(0, ParsedCombatLog::query()->where('run_id', $run->id)->count());
        } finally {
            ParsedCombatLog::query()->where('run_id', $run->id)->delete();
        }
    }

    /**
     * parsed_combat_logs grows into the many thousands of rows over a season, so the already-parsed
     * check must never load the table - it looks up only the run ids of the batch it just received.
     *
     * @throws Exception
     */
    #[Test]
    public function handle_givenRunsReturned_looksUpOnlyTheRunIdsOfThatBatch(): void
    {
        // Arrange
        Bus::fake();

        $run = $this->makeRun(5002, $this->challengeModeId);

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->method('shouldParse')->willReturn(true);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService(spreadRuns: [$run]);

        /** @var string[] $selects */
        $selects = [];
        DB::connection('combatlog')->listen(function (QueryExecuted $query) use (&$selects): void {
            if (str_contains($query->sql, 'parsed_combat_logs') && str_starts_with($query->sql, 'select')) {
                $selects[] = $query->sql;
            }
        });

        try {
            // Act
            $this->artisan('combatlog:pollruns')->assertSuccessful();

            // Assert - every read of the table is scoped to the run ids of a single response
            $this->assertNotEmpty($selects);
            foreach ($selects as $sql) {
                $this->assertStringContainsString('`run_id` in (', $sql);
            }
        } finally {
            ParsedCombatLog::query()->where('run_id', $run->id)->delete();
        }
    }

    /**
     * @param  Collection<int, Dungeon>|null                       $eligibleDungeons
     * @param  Collection<int, CharacterClassSpecialization>|null  $eligibleSpecs
     * @throws Exception
     * @return MockObject&CombatLogParsingCriteriaServiceInterface
     */
    /**
     * Raider.IO has no race dimension at all, so a race criterion polls the one race adjacent thing
     * its search API does offer: the faction shared by every member of the group (#4357).
     *
     * @throws Exception
     */
    #[Test]
    public function handle_givenRaceEligible_searchesFilteredOnTheRacesFaction(): void
    {
        // Arrange
        Bus::fake();

        $criteriaService = $this->makeCriteriaService(eligibleRaces: collect([$this->nightElf]));
        $criteriaService->method('shouldParse')->willReturn(true);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService();

        // Act
        $this->artisan('combatlog:pollruns')->assertSuccessful();

        // Assert
        $factionKeys = array_map(
            static fn(SearchAdvancedRunsFilter $filter): ?string => $filter->faction?->key,
            $this->capturedFilters,
        );
        $this->assertContains($this->nightElf->faction->key, $factionKeys);
    }

    /**
     * A faction is a property of the whole group, unlike a spec - so it may count exactly once,
     * however many of the group's five members share it.
     *
     * @throws Exception
     */
    #[Test]
    public function handle_givenRunOfTheRacesFaction_recordsThatRaceCriterionExactlyOnce(): void
    {
        // Arrange
        Bus::fake();

        $run = $this->makeRun(1101, $this->challengeModeId, faction: 0);

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->method('shouldParse')->willReturn(true);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService(spreadRuns: [$run]);

        try {
            // Act
            $this->artisan('combatlog:pollruns')->assertSuccessful();

            // Assert
            Bus::assertDispatched(ProcessCombatLogSegments::class, function (ProcessCombatLogSegments $job): bool {
                $this->assertSame(
                    [$this->nightElf->id],
                    $this->raceCriterionModelIds($job),
                );

                return true;
            });
        } finally {
            ParsedCombatLog::query()->where('run_id', $run->id)->delete();
        }
    }

    /**
     * A cross faction group carries no faction, so nothing about it says which races it held.
     *
     * @throws Exception
     */
    #[Test]
    public function handle_givenCrossFactionRun_recordsNoRaceCriterion(): void
    {
        // Arrange
        Bus::fake();

        $run = $this->makeRun(1102, $this->challengeModeId, faction: null);

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->method('shouldParse')->willReturn(true);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService(spreadRuns: [$run]);

        try {
            // Act
            $this->artisan('combatlog:pollruns')->assertSuccessful();

            // Assert
            Bus::assertDispatched(ProcessCombatLogSegments::class, function (ProcessCombatLogSegments $job): bool {
                $this->assertSame([], $this->raceCriterionModelIds($job));

                return true;
            });
        } finally {
            ParsedCombatLog::query()->where('run_id', $run->id)->delete();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenRunOfTheOtherFaction_recordsNoRaceCriterion(): void
    {
        // Arrange
        Bus::fake();

        $run = $this->makeRun(1103, $this->challengeModeId, faction: 1);

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->method('shouldParse')->willReturn(true);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService(spreadRuns: [$run]);

        try {
            // Act
            $this->artisan('combatlog:pollruns')->assertSuccessful();

            // Assert
            Bus::assertDispatched(ProcessCombatLogSegments::class, function (ProcessCombatLogSegments $job): bool {
                $this->assertSame([], $this->raceCriterionModelIds($job));

                return true;
            });
        } finally {
            ParsedCombatLog::query()->where('run_id', $run->id)->delete();
        }
    }

    /**
     * @return int[] the model ids of the race criteria the given job was dispatched with
     */
    private function raceCriterionModelIds(ProcessCombatLogSegments $job): array
    {
        /** @var CombatLogParsingCriterionCheck[] $criteria */
        $criteria = (new ReflectionClass($job))->getProperty('criteria')->getValue($job);

        $modelIds = [];

        foreach ($criteria as $criterion) {
            if ($criterion->getModelClass() === CharacterRace::class) {
                $modelIds[] = $criterion->getModelId();
            }
        }

        return $modelIds;
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenABandServiceBudgetWindow_passesThatWindowToTheCriteriaService(): void
    {
        // Arrange
        Bus::fake();

        $budgetWindow = new PollingBudgetWindow(2, 6);

        $bandService = $this->createStubPublic(CombatLogPollingBandServiceInterface::class);
        $bandService->method('getSpreadBands')->willReturn([$this->spreadBand]);
        $bandService->method('getSpreadBandForHour')->willReturn($this->spreadBand);
        $bandService->method('getTopBand')->willReturn($this->topBand);
        $bandService->method('getBudgetWindowForBand')->willReturn($budgetWindow);
        app()->instance(CombatLogPollingBandServiceInterface::class, $bandService);

        $run = $this->makeRun(1050, $this->challengeModeId);

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->expects($this->atLeastOnce())->method('shouldParse')
            ->with($this->anything(), $this->anything(), $this->identicalTo($budgetWindow))
            ->willReturn(true);
        $criteriaService->expects($this->atLeastOnce())
            ->method('getModelsEligibleForPolling')
            ->with($this->anything(), $this->anything(), $this->anything(), $this->anything(), $this->identicalTo($budgetWindow))
            ->willReturn(collect([$this->dungeon]));
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService(spreadRuns: [$run]);

        try {
            // Act
            $this->artisan('combatlog:pollruns')->assertSuccessful();

            // Assert
            Bus::assertDispatched(ProcessCombatLogSegments::class);
        } finally {
            ParsedCombatLog::query()->where('run_id', $run->id)->delete();
        }
    }

    /**
     * The band is selected from the hour, and pollSpreadBand() makes one Raider.IO call per
     * eligible model - so the loop can cross an hour boundary and budget this hour's band against
     * the next hour's window if the hour is read more than once.
     *
     * @throws Exception
     */
    #[Test]
    public function handle_givenTheHourOfTheDay_budgetsTheSameHourItSelectedTheBandFor(): void
    {
        // Arrange
        Bus::fake();
        Carbon::setTestNow(Carbon::now()->startOfDay()->addHours(7));

        $capturedHours = [];

        $bandService = $this->createStubPublic(CombatLogPollingBandServiceInterface::class);
        $bandService->method('getSpreadBands')->willReturn([$this->spreadBand]);
        $bandService->method('getSpreadBandForHour')->willReturnCallback(
            function (Season $season, int $hour) use (&$capturedHours): KeyLevelBand {
                $capturedHours[] = $hour;

                return $this->spreadBand;
            },
        );
        $bandService->method('getTopBand')->willReturn($this->topBand);
        $bandService->method('getBudgetWindowForBand')->willReturnCallback(
            function (Season $season, KeyLevelBand $band, int $hour) use (&$capturedHours): PollingBudgetWindow {
                $capturedHours[] = $hour;

                return PollingBudgetWindow::full();
            },
        );
        app()->instance(CombatLogPollingBandServiceInterface::class, $bandService);

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->method('shouldParse')->willReturn(false);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService();

        try {
            // Act
            $this->artisan('combatlog:pollruns')->assertSuccessful();

            // Assert
            $this->assertSame([7, 7], $capturedHours);
        } finally {
            Carbon::setTestNow(null);
        }
    }

    /**
     * The budget window is frozen at the hour the invocation started in, but the criteria service
     * keys on the current date - so a 23:00 run that outlives the day would hold a window that has
     * released a whole day's budget while spending it against a fresh day's rows.
     *
     * @throws Exception
     */
    #[Test]
    public function handle_givenTheDateRollsOverMidRun_stopsSpreadBandPolling(): void
    {
        // Arrange — the last minute of the day, with the API call pushing the clock over midnight
        Bus::fake();
        Carbon::setTestNow(Carbon::now()->startOfDay()->addHours(23)->addMinutes(59)->addSeconds(59));

        $run = $this->makeRun(1051, $this->challengeModeId);

        $raiderIOApiService = $this->createStubPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->method('searchAdvancedRuns')->willReturnCallback(
            function (SearchAdvancedRunsFilter $filter) use ($run): SearchAdvancedRunsResponse {
                Carbon::setTestNow(Carbon::now()->addSeconds(2));

                return $filter->mythicLevelMax === null
                    ? new SearchAdvancedRunsResponse([], 0)
                    : new SearchAdvancedRunsResponse([$run], 1);
            },
        );
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        $criteriaService = $this->makeCriteriaService(eligibleDungeons: collect([$this->dungeon]));
        $criteriaService->method('shouldParse')->willReturn(true);
        $criteriaService->expects($this->never())->method('recordParsed');
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        try {
            // Act
            $this->artisan('combatlog:pollruns')->assertSuccessful();

            // Assert — the run the spread band found is not dispatched against the new day's budget
            Bus::assertNotDispatched(ProcessCombatLogSegments::class);
        } finally {
            Carbon::setTestNow(null);
            ParsedCombatLog::query()->where('run_id', $run->id)->delete();
        }
    }

    /**
     * The top band has no budget for shouldParse() to consult, so a dispatch is the only thing that
     * ever creates its rows - and on a day without one the admin criteria page, which reads today's
     * rows, cannot show the band at all.
     *
     * @throws Exception
     */
    #[Test]
    public function handle_givenTopBandDispatchesNothing_stillCreatesTheTopBandCriterionRows(): void
    {
        // Arrange
        Bus::fake();

        $criteriaService = $this->makeCriteriaService();
        $criteriaService->expects($this->once())
            ->method('ensureCriteriaExist')
            ->with($this->anything(), $this->season, $this->topBand);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $this->mockRaiderIOApiService();

        // Act
        $this->artisan('combatlog:pollruns')->assertSuccessful();

        // Assert — the expectation above; nothing was dispatched to create the rows as a side effect
        Bus::assertNotDispatched(ProcessCombatLogSegments::class);
    }

    /**
     * @param  ?Collection<int, Dungeon>                      $eligibleDungeons
     * @param  ?Collection<int, CharacterClassSpecialization> $eligibleSpecs
     * @param  ?Collection<int, CharacterRace>                $eligibleRaces
     * @throws Exception
     */
    private function makeCriteriaService(?Collection $eligibleDungeons = null, ?Collection $eligibleSpecs = null, ?Collection $eligibleRaces = null): MockObject
    {
        $criteriaService = $this->createMockPublic(CombatLogParsingCriteriaServiceInterface::class);
        $criteriaService->method('getAllModelsForCriteria')->willReturnCallback(
            fn(string $modelClass) => match ($modelClass) {
                Dungeon::class                      => collect([$this->dungeon]),
                CharacterClassSpecialization::class => CharacterClassSpecialization::query()->get(),
                CharacterRace::class                => collect([$this->nightElf]),
                default                             => collect(),
            },
        );
        $criteriaService->method('getModelsEligibleForPolling')->willReturnCallback(
            fn(int $version, string $modelClass) => match ($modelClass) {
                Dungeon::class                      => $eligibleDungeons ?? collect(),
                CharacterClassSpecialization::class => $eligibleSpecs ?? collect(),
                CharacterRace::class                => $eligibleRaces ?? collect(),
                default                             => collect(),
            },
        );

        return $criteriaService;
    }

    /**
     * @param  SearchAdvancedRun[] $spreadRuns
     * @param  SearchAdvancedRun[] $topRuns
     * @throws Exception
     */
    private function mockRaiderIOApiService(array $spreadRuns = [], array $topRuns = []): void
    {
        $this->capturedMythicLevelMins  = [];
        $this->capturedMythicLevelMaxes = [];
        $this->capturedFilters          = [];

        $raiderIOApiService = $this->createStubPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->method('searchAdvancedRuns')->willReturnCallback(
            function (SearchAdvancedRunsFilter $filter) use ($spreadRuns, $topRuns): SearchAdvancedRunsResponse {
                $this->capturedMythicLevelMins[]  = $filter->mythicLevelMin;
                $this->capturedMythicLevelMaxes[] = $filter->mythicLevelMax;
                $this->capturedFilters[]          = $filter;

                $runs = $filter->mythicLevelMax === null ? $topRuns : $spreadRuns;

                return new SearchAdvancedRunsResponse($runs, count($runs));
            },
        );
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);
    }

    /**
     * Serves the top band one page per entry, keyed by the offset the command asks for. The spread
     * band gets nothing - these tests drive the top band alone.
     *
     * @param  SearchAdvancedRun[][] $topBandPages
     * @throws Exception
     */
    private function mockRaiderIOApiServiceWithTopBandPages(array $topBandPages, bool $repeatLastPage = false): void
    {
        $this->capturedMythicLevelMins  = [];
        $this->capturedMythicLevelMaxes = [];
        $this->capturedFilters          = [];

        $raiderIOApiService = $this->createStubPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->method('searchAdvancedRuns')->willReturnCallback(
            function (SearchAdvancedRunsFilter $filter) use ($topBandPages, $repeatLastPage): SearchAdvancedRunsResponse {
                $this->capturedMythicLevelMins[]  = $filter->mythicLevelMin;
                $this->capturedMythicLevelMaxes[] = $filter->mythicLevelMax;
                $this->capturedFilters[]          = $filter;

                if ($filter->mythicLevelMax !== null) {
                    return new SearchAdvancedRunsResponse([], 0);
                }

                $pageIndex = (int)($filter->offset / $filter->limit);
                $runs      = $topBandPages[$pageIndex] ?? ($repeatLastPage ? (end($topBandPages) ?: []) : []);

                return new SearchAdvancedRunsResponse($runs, 1000);
            },
        );
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);
    }

    /**
     * @return int[]
     */
    private function capturedTopBandOffsets(): array
    {
        $offsets = [];

        foreach ($this->capturedFilters as $filter) {
            if ($filter->mythicLevelMax === null) {
                $offsets[] = $filter->offset;
            }
        }

        return $offsets;
    }

    private function insertParsedCombatLogWithRetry(int $runId, Carbon $retryAfter, Carbon $updatedAt): void
    {
        ParsedCombatLog::query()->insert([
            'run_id'      => $runId,
            'retry_after' => $retryAfter,
            'created_at'  => $updatedAt,
            'updated_at'  => $updatedAt,
        ]);
    }

    /**
     * @param array<int, int> $memberSpecIds
     */
    private function makeRun(
        int   $id,
        int   $challengeModeId,
        array $memberSpecIds = [66, 70, 105, 250, 269],
        int   $mythicLevel = 14,
        ?int  $faction = null,
    ): SearchAdvancedRun {
        return new SearchAdvancedRun(
            id:              $id,
            challengeModeId: $challengeModeId,
            dungeonZoneId:   $this->dungeon->zone_id ?? 0,
            memberSpecIds:   $memberSpecIds,
            mythicLevel:     $mythicLevel,
            affixes:         [],
            faction:         $faction,
        );
    }
}
