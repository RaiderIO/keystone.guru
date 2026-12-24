<?php

namespace Tests\Feature\Service\Telemetry;

use App\Models\Telemetry\TelemetryMetric;
use App\Repositories\Interfaces\Telemetry\TelemetryMetricRepositoryInterface;
use App\Service\Telemetry\Dtos\TelemetryDataPoint;
use App\Service\Telemetry\Logging\TelemetryServiceLoggingInterface;
use App\Service\Telemetry\TelemetryService;
use App\Service\Telemetry\TelemetryServiceInterface;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Fixtures\LoggingFixtures;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Telemetry')]
final class TelemetryServiceTest extends PublicTestCase
{
    private const string TEST_COMMAND_NAME = 'test:telemetryservicetest';

    private const string SLOW_RUN_COMMAND_NAME = 'test:telemetryserviceslowrun';

    private const string SLOW_RUN_STARTED_AT = '2020-03-08 12:00:00';

    #[Test]
    #[Group(Tier::FULL)]
    public function recordCommandRun_givenSuccessfulRun_persistsSuccessfulRow(): void
    {
        // Arrange
        $telemetryService = $this->app->make(TelemetryServiceInterface::class);

        try {
            // Act
            $telemetryService->recordCommandRun(self::TEST_COMMAND_NAME, 1234.56, true);

            // Assert
            /** @var TelemetryMetric|null $telemetryMetric */
            $telemetryMetric = TelemetryMetric::query()
                ->where('measurement', TelemetryMetric::MEASUREMENT_SCHEDULER)
                ->where('name', self::TEST_COMMAND_NAME)
                ->first();

            $this->assertNotNull($telemetryMetric);
            $this->assertTrue($telemetryMetric->success);
            $this->assertEqualsWithDelta(1234.56, $telemetryMetric->value, 0.01);
            $this->assertNull($telemetryMetric->tag);
        } finally {
            $this->deleteTestRows();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function recordCommandRun_givenFailedRun_persistsSuccessFalseRow(): void
    {
        // Arrange
        $telemetryService = $this->app->make(TelemetryServiceInterface::class);

        try {
            // Act
            $telemetryService->recordCommandRun(self::TEST_COMMAND_NAME, 42.0, false);

            // Assert
            /** @var TelemetryMetric|null $telemetryMetric */
            $telemetryMetric = TelemetryMetric::query()
                ->where('measurement', TelemetryMetric::MEASUREMENT_SCHEDULER)
                ->where('name', self::TEST_COMMAND_NAME)
                ->first();

            $this->assertNotNull($telemetryMetric);
            $this->assertFalse($telemetryMetric->success);
        } finally {
            $this->deleteTestRows();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function recordCommandRun_givenAStartTime_recordsTheRunAtThatTime(): void
    {
        // Arrange
        $telemetryService = $this->app->make(TelemetryServiceInterface::class);
        $startedAt        = Carbon::parse('2020-01-01 12:34:56');

        try {
            // Act
            $telemetryService->recordCommandRun(self::TEST_COMMAND_NAME, 42.0, true, $startedAt);

            // Assert
            /** @var TelemetryMetric $telemetryMetric */
            $telemetryMetric = TelemetryMetric::query()
                ->where('measurement', TelemetryMetric::MEASUREMENT_SCHEDULER)
                ->where('name', self::TEST_COMMAND_NAME)
                ->firstOrFail();

            $this->assertSame($startedAt->toDateTimeString(), $telemetryMetric->recorded_at->toDateTimeString());
        } finally {
            $this->deleteTestRows();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function recordDataPoints_givenMultipleDataPoints_persistsAllRows(): void
    {
        // Arrange
        $telemetryService = $this->app->make(TelemetryServiceInterface::class);

        try {
            // Act
            $telemetryService->recordDataPoints([
                new TelemetryDataPoint(TelemetryMetric::MEASUREMENT_USER_COUNT, self::TEST_COMMAND_NAME, 10),
                new TelemetryDataPoint(TelemetryMetric::MEASUREMENT_QUEUE, self::TEST_COMMAND_NAME, 5, 'default'),
            ]);

            // Assert
            $this->assertSame(2, TelemetryMetric::query()->where('name', self::TEST_COMMAND_NAME)->count());
            $this->assertSame(
                1,
                TelemetryMetric::query()
                    ->where('name', self::TEST_COMMAND_NAME)
                    ->where('tag', 'default')
                    ->count(),
            );
            $this->assertSame(
                [
                    TelemetryMetric::MEASUREMENT_QUEUE      => 5.0,
                    TelemetryMetric::MEASUREMENT_USER_COUNT => 10.0,
                ],
                TelemetryMetric::query()
                    ->where('name', self::TEST_COMMAND_NAME)
                    ->orderBy('measurement')
                    ->get()
                    ->mapWithKeys(static fn(TelemetryMetric $telemetryMetric): array => [$telemetryMetric->measurement => $telemetryMetric->value])
                    ->all(),
            );
        } finally {
            $this->deleteTestRows();
        }
    }

    #[Test]
    public function recordDataPoints_givenRepositoryThrows_logsFailureAndDoesNotThrow(): void
    {
        // Arrange
        $telemetryMetricRepository = $this->createMockPublic(TelemetryMetricRepositoryInterface::class);
        $telemetryMetricRepository->expects($this->once())
            ->method('insertBatch')
            ->willThrowException(new RuntimeException('Database is down'));

        $log    = $this->createStubPublic(TelemetryServiceLoggingInterface::class);
        $events = LoggingFixtures::recordEvents($log);

        $telemetryService = new TelemetryService($telemetryMetricRepository, $this->app->make(CacheRepository::class), $log);

        // Act - no exception may escape
        $telemetryService->recordDataPoints([
            new TelemetryDataPoint(TelemetryMetric::MEASUREMENT_SCHEDULER, self::TEST_COMMAND_NAME, 1),
        ]);

        // Assert
        $this->assertSame(1, $events->count('recordDataPointsFailed'));
        $this->assertSame(['dataPointCount' => 1, 'exception' => 'Database is down'], $events->context('recordDataPointsFailed'));
    }

    #[Test]
    public function recordDataPoints_givenNoDataPoints_doesNotInsert(): void
    {
        // Arrange
        $telemetryMetricRepository = $this->createMockPublic(TelemetryMetricRepositoryInterface::class);
        $telemetryMetricRepository->expects($this->never())
            ->method('insertBatch');

        $log = $this->createStubPublic(TelemetryServiceLoggingInterface::class);

        $telemetryService = new TelemetryService($telemetryMetricRepository, $this->app->make(CacheRepository::class), $log);

        // Act & Assert
        $telemetryService->recordDataPoints([]);
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function recordCommandRun_givenRunAtTheFactorOfTheMedian_logsSlowRun(): void
    {
        // Arrange
        $startedAt = Carbon::parse(self::SLOW_RUN_STARTED_AT);
        $this->createSlowRunHistory($startedAt, [3000, 3000, 3000, 3000, 3000, 3000, 3000, 3000, 3000, 3000]);

        $log    = $this->createStubPublic(TelemetryServiceLoggingInterface::class);
        $events = LoggingFixtures::recordEvents($log);
        $this->app->instance(TelemetryServiceLoggingInterface::class, $log);

        $telemetryService = $this->app->make(TelemetryServiceInterface::class);

        try {
            // Act
            $telemetryService->recordCommandRun(self::SLOW_RUN_COMMAND_NAME, 15000.0, true, $startedAt);

            // Assert
            $this->assertSame(1, $events->count('checkCommandRunDurationSlowRun'));
            $this->assertSame(['commandName' => self::SLOW_RUN_COMMAND_NAME, 'elapsedMs' => 15000.0, 'medianMs' => 3000.0, 'runs' => 10, 'factor' => 5.0], $events->context('checkCommandRunDurationSlowRun'));
            $this->assertSame(0, $events->count('checkCommandRunDurationFailed'));
        } finally {
            $this->deleteSlowRunRows();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function recordCommandRun_givenRunJustBelowTheFactorOfTheMedian_doesNotLogSlowRun(): void
    {
        // Arrange
        $startedAt = Carbon::parse(self::SLOW_RUN_STARTED_AT);
        $this->createSlowRunHistory($startedAt, [3000, 3000, 3000, 3000, 3000, 3000, 3000, 3000, 3000, 3000]);

        $log    = $this->createStubPublic(TelemetryServiceLoggingInterface::class);
        $events = LoggingFixtures::recordEvents($log);
        $this->app->instance(TelemetryServiceLoggingInterface::class, $log);

        $telemetryService = $this->app->make(TelemetryServiceInterface::class);

        try {
            // Act
            $telemetryService->recordCommandRun(self::SLOW_RUN_COMMAND_NAME, 14999.0, true, $startedAt);

            // Assert
            $this->assertSame(0, $events->count('checkCommandRunDurationSlowRun'));
            $this->assertSame(0, $events->count('checkCommandRunDurationFailed'));
        } finally {
            $this->deleteSlowRunRows();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function recordCommandRun_givenSlowRunUnderTheAbsoluteFloor_doesNotLogSlowRun(): void
    {
        // Arrange - 100x the median, but shorter than the 10 s floor
        $startedAt = Carbon::parse(self::SLOW_RUN_STARTED_AT);
        $this->createSlowRunHistory($startedAt, [99, 99, 99, 99, 99, 99, 99, 99, 99, 99]);

        $log    = $this->createStubPublic(TelemetryServiceLoggingInterface::class);
        $events = LoggingFixtures::recordEvents($log);
        $this->app->instance(TelemetryServiceLoggingInterface::class, $log);

        $telemetryService = $this->app->make(TelemetryServiceInterface::class);

        try {
            // Act
            $telemetryService->recordCommandRun(self::SLOW_RUN_COMMAND_NAME, 9999.0, true, $startedAt);

            // Assert
            $this->assertSame(0, $events->count('checkCommandRunDurationSlowRun'));
            $this->assertSame(0, $events->count('checkCommandRunDurationFailed'));
        } finally {
            $this->deleteSlowRunRows();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function recordCommandRun_givenTooFewRunsInTheWindow_doesNotLogSlowRun(): void
    {
        // Arrange - nine runs in the window; the tenth is older than the 7 day window and the eleventh failed
        $startedAt = Carbon::parse(self::SLOW_RUN_STARTED_AT);
        $this->createSlowRunHistory($startedAt, [1000, 1000, 1000, 1000, 1000, 1000, 1000, 1000, 1000]);
        TelemetryMetric::factory()->create([
            'name'        => self::SLOW_RUN_COMMAND_NAME,
            'value'       => 1000,
            'recorded_at' => $startedAt->copy()->subDays(7)->subMinute(),
        ]);
        TelemetryMetric::factory()->create([
            'name'        => self::SLOW_RUN_COMMAND_NAME,
            'value'       => 1000,
            'success'     => false,
            'recorded_at' => $startedAt->copy()->subDay(),
        ]);

        $log    = $this->createStubPublic(TelemetryServiceLoggingInterface::class);
        $events = LoggingFixtures::recordEvents($log);
        $this->app->instance(TelemetryServiceLoggingInterface::class, $log);

        $telemetryService = $this->app->make(TelemetryServiceInterface::class);

        try {
            // Act
            $telemetryService->recordCommandRun(self::SLOW_RUN_COMMAND_NAME, 60000.0, true, $startedAt);

            // Assert
            $this->assertSame(0, $events->count('checkCommandRunDurationSlowRun'));
            $this->assertSame(0, $events->count('checkCommandRunDurationFailed'));
        } finally {
            $this->deleteSlowRunRows();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function recordCommandRun_givenTwoSlowRunsWithinTheCooldown_logsSlowRunOnce(): void
    {
        // Arrange
        $startedAt = Carbon::parse(self::SLOW_RUN_STARTED_AT);
        $this->createSlowRunHistory($startedAt, [1000, 1000, 1000, 1000, 1000, 1000, 1000, 1000, 1000, 1000]);

        $log    = $this->createStubPublic(TelemetryServiceLoggingInterface::class);
        $events = LoggingFixtures::recordEvents($log);
        $this->app->instance(TelemetryServiceLoggingInterface::class, $log);

        $telemetryService = $this->app->make(TelemetryServiceInterface::class);

        try {
            // Act
            $telemetryService->recordCommandRun(self::SLOW_RUN_COMMAND_NAME, 60000.0, true, $startedAt);
            $telemetryService->recordCommandRun(self::SLOW_RUN_COMMAND_NAME, 60000.0, true, $startedAt->copy()->addMinute());

            // Assert
            $this->assertSame(1, $events->count('checkCommandRunDurationSlowRun'));
            $this->assertSame(0, $events->count('checkCommandRunDurationFailed'));
        } finally {
            $this->deleteSlowRunRows();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function recordCommandRun_givenFailedSlowRun_doesNotLogSlowRun(): void
    {
        // Arrange
        $startedAt = Carbon::parse(self::SLOW_RUN_STARTED_AT);
        $this->createSlowRunHistory($startedAt, [1000, 1000, 1000, 1000, 1000, 1000, 1000, 1000, 1000, 1000]);

        $log    = $this->createStubPublic(TelemetryServiceLoggingInterface::class);
        $events = LoggingFixtures::recordEvents($log);
        $this->app->instance(TelemetryServiceLoggingInterface::class, $log);

        $telemetryService = $this->app->make(TelemetryServiceInterface::class);

        try {
            // Act
            $telemetryService->recordCommandRun(self::SLOW_RUN_COMMAND_NAME, 60000.0, false, $startedAt);

            // Assert
            $this->assertSame(0, $events->count('checkCommandRunDurationSlowRun'));
            $this->assertSame(0, $events->count('checkCommandRunDurationFailed'));
        } finally {
            $this->deleteSlowRunRows();
        }
    }

    #[Test]
    public function recordCommandRun_givenMedianLookupThrows_logsCheckFailureAndDoesNotThrow(): void
    {
        // Arrange
        $telemetryMetricRepository = $this->createMockPublic(TelemetryMetricRepositoryInterface::class);
        $telemetryMetricRepository->expects($this->once())
            ->method('getSchedulerCommandRunMedian')
            ->willThrowException(new RuntimeException('Database is down'));

        $log    = $this->createStubPublic(TelemetryServiceLoggingInterface::class);
        $events = LoggingFixtures::recordEvents($log);

        $telemetryService = new TelemetryService($telemetryMetricRepository, $this->app->make(CacheRepository::class), $log);

        // Act - no exception may escape
        $telemetryService->recordCommandRun(self::SLOW_RUN_COMMAND_NAME, 60000.0, true);

        // Assert
        $this->assertSame(1, $events->count('checkCommandRunDurationFailed'));
        $this->assertSame(['commandName' => self::SLOW_RUN_COMMAND_NAME, 'exception' => 'Database is down'], $events->context('checkCommandRunDurationFailed'));
    }

    private function deleteTestRows(): void
    {
        TelemetryMetric::query()->where('name', self::TEST_COMMAND_NAME)->delete();
    }

    /**
     * @param array<int, float|int> $durationsMs One successful run per entry, an hour apart, all before $startedAt
     */
    private function createSlowRunHistory(Carbon $startedAt, array $durationsMs): void
    {
        foreach ($durationsMs as $index => $durationMs) {
            TelemetryMetric::factory()->create([
                'name'        => self::SLOW_RUN_COMMAND_NAME,
                'value'       => $durationMs,
                'recorded_at' => $startedAt->copy()->subHours($index + 1),
            ]);
        }
    }

    private function deleteSlowRunRows(): void
    {
        TelemetryMetric::query()->where('name', self::SLOW_RUN_COMMAND_NAME)->delete();
    }
}
