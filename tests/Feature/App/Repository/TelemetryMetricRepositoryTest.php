<?php

namespace Tests\Feature\App\Repository;

use App\Models\Telemetry\TelemetryMetric;
use App\Repositories\Database\Telemetry\TelemetryMetricRepository;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Telemetry')]
#[Group(Tier::FULL)]
final class TelemetryMetricRepositoryTest extends PublicTestCase
{
    private const string TEST_COMMAND_NAME = 'test:telemetrymetricrepositorytest';

    #[Test]
    public function getSchedulerCommandRunMedian_givenOddNumberOfRuns_returnsTheMiddleDurationOfSuccessfulRunsInTheRange(): void
    {
        // Arrange
        $from = Carbon::parse('2020-03-01 00:00:00');
        $to   = Carbon::parse('2020-03-08 00:00:00');

        try {
            $this->createRun(500, $from->copy()->addHour());
            $this->createRun(100, $from->copy()->addHours(2));
            $this->createRun(90000, $from->copy()->addHours(3));
            // Outside the range or failed: never part of the median
            $this->createRun(1, $from->copy()->subSecond());
            $this->createRun(1, $to->copy());
            $this->createRun(1, $from->copy()->addHours(4), false);

            // Act
            $result = (new TelemetryMetricRepository())->getSchedulerCommandRunMedian(self::TEST_COMMAND_NAME, $from, $to);

            // Assert
            $this->assertSame(3, $result->runs);
            $this->assertSame(500.0, $result->medianMs);
        } finally {
            $this->deleteTestRows();
        }
    }

    #[Test]
    public function getSchedulerCommandRunMedian_givenEvenNumberOfRuns_returnsTheMeanOfTheTwoMiddleDurations(): void
    {
        // Arrange
        $from = Carbon::parse('2020-03-01 00:00:00');
        $to   = Carbon::parse('2020-03-08 00:00:00');

        try {
            $this->createRun(400, $from->copy()->addHour());
            $this->createRun(100, $from->copy()->addHours(2));
            $this->createRun(90000, $from->copy()->addHours(3));
            $this->createRun(200, $from->copy()->addHours(4));

            // Act
            $result = (new TelemetryMetricRepository())->getSchedulerCommandRunMedian(self::TEST_COMMAND_NAME, $from, $to);

            // Assert
            $this->assertSame(4, $result->runs);
            $this->assertSame(300.0, $result->medianMs);
        } finally {
            $this->deleteTestRows();
        }
    }

    #[Test]
    public function getSchedulerCommandRunMedian_givenNoRuns_returnsNoMedian(): void
    {
        // Act
        $result = (new TelemetryMetricRepository())->getSchedulerCommandRunMedian(
            self::TEST_COMMAND_NAME,
            Carbon::parse('2020-03-01 00:00:00'),
            Carbon::parse('2020-03-08 00:00:00'),
        );

        // Assert
        $this->assertSame(0, $result->runs);
        $this->assertNull($result->medianMs);
    }

    private function createRun(float $durationMs, Carbon $recordedAt, bool $success = true): void
    {
        TelemetryMetric::factory()->create([
            'name'        => self::TEST_COMMAND_NAME,
            'value'       => $durationMs,
            'success'     => $success,
            'recorded_at' => $recordedAt,
        ]);
    }

    private function deleteTestRows(): void
    {
        TelemetryMetric::query()->where('name', self::TEST_COMMAND_NAME)->delete();
    }
}
