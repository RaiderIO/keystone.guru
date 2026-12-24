<?php

namespace Tests\Feature\Console\Commands\CombatLog;

use App\Models\Telemetry\TelemetryMetric;
use App\Service\CombatLog\CombatLogPollingHealthServiceInterface;
use App\Service\CombatLog\Dtos\CombatLogPollingHealthSummary;
use App\Service\CombatLog\Enums\CombatLogPollingFailureReason;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('CombatLog')]
#[Group(Tier::FULL)]
final class ReportCombatLogPollingHealthCommandTest extends PublicTestCase
{
    private int $telemetryMetricMaxIdBefore;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->telemetryMetricMaxIdBefore = (int)TelemetryMetric::query()->max('id');
    }

    #[\Override]
    protected function tearDown(): void
    {
        Carbon::setTestNow(null);

        // Every run records its own duration through trackTime()
        TelemetryMetric::query()
            ->where('id', '>', $this->telemetryMetricMaxIdBefore)
            ->where('measurement', TelemetryMetric::MEASUREMENT_SCHEDULER)
            ->where('name', 'combatlog:reportpollinghealth')
            ->delete();

        parent::tearDown();
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenDefaultOptions_reportsOnTheWindowEndingInThePreviousHour(): void
    {
        // Arrange - the current hour is still being written to, so it is the previous one that is reported on
        Carbon::setTestNow(Carbon::parse('2026-08-20 15:10:00'));

        $healthService = $this->createMockPublic(CombatLogPollingHealthServiceInterface::class);
        $healthService->expects($this->once())
            ->method('getSummary')
            ->with($this->callback(static fn(Carbon $endHour): bool => $endHour->format('Y-m-d-H') === '2026-08-20-14'))
            ->willReturn($this->makeSummary(dispatched: 10, failures: 2));
        $healthService->expects($this->once())->method('reportSummary')->willReturn(false);
        app()->instance(CombatLogPollingHealthServiceInterface::class, $healthService);

        // Act + Assert
        $this->artisan('combatlog:reportpollinghealth')->assertSuccessful();
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenNothingPolledInThatWindow_doesNotReport(): void
    {
        // Arrange - a window in which nothing happened has nothing to say, healthy or otherwise
        $healthService = $this->createMockPublic(CombatLogPollingHealthServiceInterface::class);
        $healthService->method('getSummary')->willReturn($this->makeSummary(dispatched: 0, failures: 0));
        $healthService->expects($this->never())->method('reportSummary');
        app()->instance(CombatLogPollingHealthServiceInterface::class, $healthService);

        // Act + Assert
        $this->artisan('combatlog:reportpollinghealth')->assertSuccessful();
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenHoursAgoOption_reportsOnTheWindowEndingInThatHour(): void
    {
        // Arrange
        Carbon::setTestNow(Carbon::parse('2026-08-20 15:10:00'));

        $healthService = $this->createMockPublic(CombatLogPollingHealthServiceInterface::class);
        $healthService->expects($this->once())
            ->method('getSummary')
            ->with($this->callback(static fn(Carbon $endHour): bool => $endHour->format('Y-m-d-H') === '2026-08-20-12'))
            ->willReturn($this->makeSummary(dispatched: 10, failures: 9));
        $healthService->method('reportSummary')->willReturn(true);
        app()->instance(CombatLogPollingHealthServiceInterface::class, $healthService);

        // Act + Assert
        $this->artisan('combatlog:reportpollinghealth', ['--hours-ago' => 3])->assertSuccessful();
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenHoursAgoZero_stillReportsOnTheWindowEndingInThePreviousHour(): void
    {
        // Arrange - the current hour is still being written to, whatever the option asks for
        Carbon::setTestNow(Carbon::parse('2026-08-20 15:10:00'));

        $reportedHour  = null;
        $healthService = $this->createStubPublic(CombatLogPollingHealthServiceInterface::class);
        $healthService->method('getSummary')->willReturnCallback(function (Carbon $endHour) use (&$reportedHour): CombatLogPollingHealthSummary {
            $reportedHour = $endHour->format('Y-m-d-H');

            return $this->makeSummary(dispatched: 10, failures: 2);
        });
        $healthService->method('reportSummary')->willReturn(false);
        app()->instance(CombatLogPollingHealthServiceInterface::class, $healthService);

        // Act
        $this->artisan('combatlog:reportpollinghealth', ['--hours-ago' => 0])->assertSuccessful();

        // Assert
        $this->assertSame('2026-08-20-14', $reportedHour);
    }

    /**
     * A window whose only content is an idle top band has every counter at zero, which is exactly
     * the shape the command treats as nothing to say.
     *
     * @throws Exception
     */
    #[Test]
    public function handle_givenNothingPolledButAnIdleTopBand_stillReports(): void
    {
        // Arrange
        $healthService = $this->createMockPublic(CombatLogPollingHealthServiceInterface::class);
        $healthService->method('getSummary')->willReturn($this->makeSummary(dispatched: 0, failures: 0, topBandConsecutiveIdlePolls: 24));
        $healthService->expects($this->once())->method('reportSummary')->willReturn(false);
        app()->instance(CombatLogPollingHealthServiceInterface::class, $healthService);

        // Act + Assert
        $this->artisan('combatlog:reportpollinghealth')->assertSuccessful();
    }

    private function makeSummary(int $dispatched, int $failures, int $topBandConsecutiveIdlePolls = 0): CombatLogPollingHealthSummary
    {
        $failuresByReason = [];
        foreach (CombatLogPollingFailureReason::cases() as $reason) {
            $failuresByReason[$reason->value] = 0;
        }
        $failuresByReason[CombatLogPollingFailureReason::ParseFailed->value] = $failures;

        return new CombatLogPollingHealthSummary(
            hour:                        '2026-08-20-14',
            dispatched:                  $dispatched,
            succeeded:                   max($dispatched - $failures, 0),
            failuresByReason:            $failuresByReason,
            topBandConsecutiveIdlePolls: $topBandConsecutiveIdlePolls,
        );
    }
}
