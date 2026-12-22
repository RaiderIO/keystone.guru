<?php

namespace Tests\Feature\App\Service\CombatLog;

use App\Service\CombatLog\CombatLogPollingHealthService;
use App\Service\CombatLog\CombatLogPollingHealthServiceInterface;
use App\Service\CombatLog\Enums\CombatLogPollingFailureReason;
use App\Service\CombatLog\Logging\CombatLogPollingHealthServiceLoggingInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\MockObject\MockObject;
use Tests\Fixtures\LoggedEvents;
use Tests\Fixtures\LoggingFixtures;
use Tests\TestCases\PublicTestCase;

#[Group('CombatLog')]
#[Group('CombatLogPollingHealthService')]
#[AllowMockObjectsWithoutExpectations]
final class CombatLogPollingHealthServiceTest extends PublicTestCase
{
    private CombatLogPollingHealthServiceLoggingInterface&MockObject $log;

    private LoggedEvents $events;

    private CombatLogPollingHealthServiceInterface $service;

    /**
     * @throws Exception
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->log     = $this->createMockPublic(CombatLogPollingHealthServiceLoggingInterface::class);
        $this->events  = LoggingFixtures::recordEvents($this->log);
        $this->service = new CombatLogPollingHealthService($this->log);
    }

    #[\Override]
    protected function tearDown(): void
    {
        Cache::flush();
        Carbon::setTestNow(null);

        parent::tearDown();
    }

    #[Test]
    public function getSummary_givenRecordedOutcomes_returnsCountsForThatHour(): void
    {
        // Arrange
        Carbon::setTestNow(Carbon::parse('2026-08-20 14:30:00'));
        $this->service->recordDispatched();
        $this->service->recordDispatched();
        $this->service->recordSucceeded();
        $this->service->recordFailure(CombatLogPollingFailureReason::ParseFailed);

        // Act
        $summary = $this->service->getSummary(Carbon::parse('2026-08-20 14:59:59'), windowHours: 1);

        // Assert
        $this->assertSame(2, $summary->dispatched);
        $this->assertSame(1, $summary->succeeded);
        $this->assertSame(1, $summary->getTotalFailures());
        $this->assertSame(1, $summary->getFailureCount(CombatLogPollingFailureReason::ParseFailed));
        $this->assertSame(0, $summary->getFailureCount(CombatLogPollingFailureReason::SearchApiError));
        $this->assertEqualsWithDelta(0.5, $summary->getFailureRate(), 0.001);
        $this->assertFalse($summary->isEmpty());
    }

    #[Test]
    public function getSummary_givenOutcomesOutsideTheWindow_returnsEmptySummary(): void
    {
        // Arrange - counters are bucketed per hour, and a window only reads the buckets it covers
        Carbon::setTestNow(Carbon::parse('2026-08-20 14:30:00'));
        $this->service->recordDispatched();

        // Act
        $summary = $this->service->getSummary(Carbon::parse('2026-08-20 15:30:00'), windowHours: 1);

        // Assert
        $this->assertTrue($summary->isEmpty());
        $this->assertSame(0.0, $summary->getFailureRate());
    }

    #[Test]
    public function getSummary_givenOutcomeRecordedAnHourAfterItsDispatch_countsBothInOneWindow(): void
    {
        // Arrange - a backed-up or retried job records its outcome in a later hour than its dispatch,
        // which read hour by hour would leave the failure with no dispatches to measure it against
        Carbon::setTestNow(Carbon::parse('2026-08-20 13:50:00'));
        $this->service->recordDispatched();
        Carbon::setTestNow(Carbon::parse('2026-08-20 14:05:00'));
        $this->service->recordFailure(CombatLogPollingFailureReason::ParseFailed);

        // Act
        $summary = $this->service->getSummary(Carbon::parse('2026-08-20 14:30:00'), windowHours: 3);

        // Assert
        $this->assertSame(1, $summary->dispatched);
        $this->assertSame(1, $summary->getTotalFailures());
        $this->assertSame(1.0, $summary->getFailureRate());
        $this->assertSame('2026-08-20-12..2026-08-20-14', $summary->hour);
    }

    #[Test]
    public function reportSummary_givenFailuresAboveBothThresholds_reportsDegraded(): void
    {
        // Arrange
        config([
            'keystoneguru.raider_io.combat_log_polling.health.min_failures'     => 5,
            'keystoneguru.raider_io.combat_log_polling.health.min_failure_rate' => 0.5,
        ]);
        Carbon::setTestNow(Carbon::parse('2026-08-20 14:30:00'));
        for ($i = 0; $i < 10; $i++) {
            $this->service->recordDispatched();
        }
        for ($i = 0; $i < 6; $i++) {
            $this->service->recordFailure(CombatLogPollingFailureReason::SegmentsNotUploadedYet);
        }

        // Act
        $degraded = $this->service->reportSummary($this->service->getSummary(Carbon::now(), windowHours: 1));

        // Assert
        $this->assertTrue($degraded);
        $this->assertSame(1, $this->events->count('reportSummaryDegraded'));
        $this->assertSame(0, $this->events->count('reportSummaryHealthy'));
    }

    #[Test]
    public function reportSummary_givenUpstreamErrors_listsThemSeparately(): void
    {
        // Arrange
        config([
            'keystoneguru.raider_io.combat_log_polling.health.min_failures'     => 5,
            'keystoneguru.raider_io.combat_log_polling.health.min_failure_rate' => 0.5,
        ]);
        Carbon::setTestNow(Carbon::parse('2026-08-20 14:30:00'));
        for ($i = 0; $i < 10; $i++) {
            $this->service->recordDispatched();
        }
        for ($i = 0; $i < 4; $i++) {
            $this->service->recordFailure(CombatLogPollingFailureReason::SegmentsUpstreamError);
        }
        $this->service->recordFailure(CombatLogPollingFailureReason::SegmentsNotUploadedYet);
        $this->service->recordFailure(CombatLogPollingFailureReason::SegmentsAccessDenied);

        // Act
        $this->service->reportSummary($this->service->getSummary(Carbon::now(), windowHours: 1));

        // Assert
        $this->assertSame(1, $this->events->count('reportSummaryDegraded'));
        $failuresByReason = $this->events->context('reportSummaryDegraded')['failuresByReason'];
        $this->assertSame(4, $failuresByReason[CombatLogPollingFailureReason::SegmentsUpstreamError->value] ?? null);
        $this->assertSame(1, $failuresByReason[CombatLogPollingFailureReason::SegmentsNotUploadedYet->value] ?? null);
        $this->assertSame(1, $failuresByReason[CombatLogPollingFailureReason::SegmentsAccessDenied->value] ?? null);
        $this->assertSame(0, $failuresByReason[CombatLogPollingFailureReason::SegmentsEmpty->value] ?? null);
    }

    #[Test]
    public function reportSummary_givenHighRateButFewFailures_reportsHealthy(): void
    {
        // Arrange - two failures out of two runs is noise, not an outage worth waking up for
        config([
            'keystoneguru.raider_io.combat_log_polling.health.min_failures'     => 5,
            'keystoneguru.raider_io.combat_log_polling.health.min_failure_rate' => 0.5,
        ]);
        Carbon::setTestNow(Carbon::parse('2026-08-20 14:30:00'));
        $this->service->recordDispatched();
        $this->service->recordDispatched();
        $this->service->recordFailure(CombatLogPollingFailureReason::SegmentsNotUploadedYet);
        $this->service->recordFailure(CombatLogPollingFailureReason::SegmentsNotUploadedYet);

        // Act
        $degraded = $this->service->reportSummary($this->service->getSummary(Carbon::now(), windowHours: 1));

        // Assert
        $this->assertFalse($degraded);
        $this->assertSame(1, $this->events->count('reportSummaryHealthy'));
        $this->assertSame(0, $this->events->count('reportSummaryDegraded'));
    }

    #[Test]
    public function reportSummary_givenManyFailuresButLowRate_reportsHealthy(): void
    {
        // Arrange - a busy hour that mostly worked is not degraded, however many failures it holds
        config([
            'keystoneguru.raider_io.combat_log_polling.health.min_failures'     => 5,
            'keystoneguru.raider_io.combat_log_polling.health.min_failure_rate' => 0.5,
        ]);
        Carbon::setTestNow(Carbon::parse('2026-08-20 14:30:00'));
        for ($i = 0; $i < 100; $i++) {
            $this->service->recordDispatched();
        }
        for ($i = 0; $i < 10; $i++) {
            $this->service->recordFailure(CombatLogPollingFailureReason::ParseFailed);
        }

        // Act
        $degraded = $this->service->reportSummary($this->service->getSummary(Carbon::now(), windowHours: 1));

        // Assert
        $this->assertFalse($degraded);
        $this->assertSame(1, $this->events->count('reportSummaryHealthy'));
        $this->assertSame(0, $this->events->count('reportSummaryDegraded'));
    }

    #[Test]
    public function recordTopBandPoll_givenRunsAvailableAndNoneDispatched_growsTheIdleStreak(): void
    {
        // Arrange
        Carbon::setTestNow(Carbon::parse('2026-08-20 14:30:00'));

        // Act
        $this->service->recordTopBandPoll(available: 2279, dispatched: 0);
        $this->service->recordTopBandPoll(available: 2279, dispatched: 0);
        $this->service->recordTopBandPoll(available: 2279, dispatched: 0);

        // Assert
        $this->assertSame(3, $this->service->getSummary(Carbon::now(), windowHours: 1)->topBandConsecutiveIdlePolls);
    }

    #[Test]
    public function recordTopBandPoll_givenARunDispatched_clearsTheIdleStreak(): void
    {
        // Arrange
        Carbon::setTestNow(Carbon::parse('2026-08-20 14:30:00'));
        $this->service->recordTopBandPoll(available: 2279, dispatched: 0);
        $this->service->recordTopBandPoll(available: 2279, dispatched: 0);

        // Act
        $this->service->recordTopBandPoll(available: 2279, dispatched: 4);

        // Assert
        $this->assertSame(0, $this->service->getSummary(Carbon::now(), windowHours: 1)->topBandConsecutiveIdlePolls);
    }

    #[Test]
    public function recordTopBandPoll_givenNothingAvailable_doesNotGrowTheIdleStreak(): void
    {
        // Arrange - a band with nothing available has correctly found nothing; only silence with
        // runs on the table is a signal
        Carbon::setTestNow(Carbon::parse('2026-08-20 14:30:00'));

        // Act
        $this->service->recordTopBandPoll(available: 0, dispatched: 0);
        $this->service->recordTopBandPoll(available: 0, dispatched: 0);

        // Assert
        $this->assertSame(0, $this->service->getSummary(Carbon::now(), windowHours: 1)->topBandConsecutiveIdlePolls);
    }

    #[Test]
    public function recordTopBandPoll_givenIdlePollsSpanningTheCounterTtl_keepsTheStreak(): void
    {
        // Arrange - an incident that outlives the counter's TTL is the one this signal is for; the
        // streak must not expire out from under it and restart the threshold from zero
        Carbon::setTestNow(Carbon::parse('2026-08-20 14:30:00'));
        $this->service->recordTopBandPoll(available: 2279, dispatched: 0);

        // Act
        Carbon::setTestNow(Carbon::parse('2026-08-22 13:30:00'));
        $this->service->recordTopBandPoll(available: 2279, dispatched: 0);

        Carbon::setTestNow(Carbon::parse('2026-08-24 12:30:00'));
        $this->service->recordTopBandPoll(available: 2279, dispatched: 0);

        // Assert
        $this->assertSame(3, $this->service->getSummary(Carbon::now(), windowHours: 1)->topBandConsecutiveIdlePolls);
    }

    #[Test]
    public function recordTopBandPoll_givenNoPollForLongerThanTheCounterTtl_forgetsTheStreak(): void
    {
        // Arrange - polling stopped entirely rather than the band recovering, so the count is stale
        Carbon::setTestNow(Carbon::parse('2026-08-20 14:30:00'));
        $this->service->recordTopBandPoll(available: 2279, dispatched: 0);

        // Act
        Carbon::setTestNow(Carbon::parse('2026-08-22 15:30:00'));

        // Assert
        $this->assertSame(0, $this->service->getSummary(Carbon::now(), windowHours: 1)->topBandConsecutiveIdlePolls);
    }

    #[Test]
    public function reportSummary_givenIdleStreakPastTheThreshold_reportsTheIdleTopBand(): void
    {
        // Arrange
        config(['keystoneguru.raider_io.combat_log_polling.health.top_band_idle_polls' => 3]);
        Carbon::setTestNow(Carbon::parse('2026-08-20 14:30:00'));
        for ($i = 0; $i < 3; $i++) {
            $this->service->recordTopBandPoll(available: 2279, dispatched: 0);
        }

        // Act
        $degraded = $this->service->reportSummary($this->service->getSummary(Carbon::now(), windowHours: 1));

        // Assert - an idle top band is its own signal and does not make the window degraded
        $this->assertFalse($degraded);
        $this->assertSame(1, $this->events->count('reportTopBandIdle'));
        $this->assertSame(
            ['hour' => '2026-08-20-14', 'consecutiveIdlePolls' => 3, 'thresholdPolls' => 3],
            $this->events->context('reportTopBandIdle'),
        );
    }

    #[Test]
    public function reportSummary_givenIdleStreakBelowTheThreshold_doesNotReportTheIdleTopBand(): void
    {
        // Arrange - the top band legitimately has nothing to do in an hour where no new run appeared
        config(['keystoneguru.raider_io.combat_log_polling.health.top_band_idle_polls' => 12]);
        Carbon::setTestNow(Carbon::parse('2026-08-20 14:30:00'));
        for ($i = 0; $i < 11; $i++) {
            $this->service->recordTopBandPoll(available: 2279, dispatched: 0);
        }

        // Act
        $this->service->reportSummary($this->service->getSummary(Carbon::now(), windowHours: 1));

        // Assert
        $this->assertSame(0, $this->events->count('reportTopBandIdle'));
        $this->assertContains('reportSummaryHealthy', $this->events->names());
    }

    #[Test]
    public function reportSummary_givenIdleThresholdOfZero_neverReportsTheIdleTopBand(): void
    {
        // Arrange - a threshold of 0 switches the idle top band signal off
        config(['keystoneguru.raider_io.combat_log_polling.health.top_band_idle_polls' => 0]);
        Carbon::setTestNow(Carbon::parse('2026-08-20 14:30:00'));
        for ($i = 0; $i < 3; $i++) {
            $this->service->recordTopBandPoll(available: 2279, dispatched: 0);
        }

        // Act
        $degraded = $this->service->reportSummary($this->service->getSummary(Carbon::now(), windowHours: 1));

        // Assert
        $this->assertFalse($degraded);
        $this->assertSame(0, $this->events->count('reportTopBandIdle'));
        $this->assertContains('reportSummaryHealthy', $this->events->names());
    }

    #[Test]
    public function getSummary_givenNothingButAnIdleTopBand_isNotEmpty(): void
    {
        // Arrange - an hour in which the only thing that happened is the top band staying silent is
        // exactly what combatlog:reportpollinghealth must not skip over
        Carbon::setTestNow(Carbon::parse('2026-08-20 14:30:00'));
        $this->service->recordTopBandPoll(available: 2279, dispatched: 0);

        // Act
        $summary = $this->service->getSummary(Carbon::now(), windowHours: 1);

        // Assert
        $this->assertFalse($summary->isEmpty());
    }

    #[Test]
    public function getFailureRate_givenFailuresWithoutDispatchedRuns_returnsOne(): void
    {
        // Arrange - search API errors happen before any run is picked, so nothing was dispatched
        Carbon::setTestNow(Carbon::parse('2026-08-20 14:30:00'));
        $this->service->recordFailure(CombatLogPollingFailureReason::SearchApiError);
        $this->service->recordFailure(CombatLogPollingFailureReason::SearchApiError);

        // Act
        $summary = $this->service->getSummary(Carbon::now(), windowHours: 1);

        // Assert
        $this->assertSame(1.0, $summary->getFailureRate());
    }
}
