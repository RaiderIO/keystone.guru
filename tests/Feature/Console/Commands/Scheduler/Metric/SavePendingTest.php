<?php

namespace Tests\Feature\Console\Commands\Scheduler\Metric;

use App\Console\Commands\Scheduler\Metric\SavePending;
use App\Models\Metrics\Metric;
use App\Models\Metrics\MetricCategory;
use App\Models\Metrics\MetricTag;
use App\Service\Metric\MetricServiceInterface;
use App\Service\Telemetry\TelemetryServiceInterface;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('Metric')]
#[Group('SavePending')]
#[Group(Tier::FULL)]
final class SavePendingTest extends PublicTestCase
{
    private const string MODEL_CLASS = 'SavePendingTestModel';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(TelemetryServiceInterface::class, $this->createStubPublic(TelemetryServiceInterface::class));

        $this->travelTo(Carbon::parse('2026-01-01 12:00:10'));
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            Metric::query()->where('model_class', self::MODEL_CLASS)->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function handle_givenPendingMetrics_returnsThemStoredGroupedPerTagAndMinute(): void
    {
        // Arrange
        $metricService = app(MetricServiceInterface::class);
        $metricService->storeMetricAsync(1, self::MODEL_CLASS, MetricCategory::DungeonRouteMdtCopy, MetricTag::MdtCopyView, 1);
        $metricService->storeMetricAsync(1, self::MODEL_CLASS, MetricCategory::DungeonRouteMdtCopy, MetricTag::MdtCopyView, 1);
        $metricService->storeMetricAsync(2, self::MODEL_CLASS, MetricCategory::DungeonRouteMdtCopy, MetricTag::MdtCopyView, 1);

        // Act
        $this->artisan(SavePending::class)->assertSuccessful();

        // Assert
        $valuesByModelId = Metric::query()
            ->where('model_class', self::MODEL_CLASS)
            ->pluck('value', 'model_id')
            ->all();
        $this->assertSame([1 => 2, 2 => 1], $valuesByModelId);
    }

    #[Test]
    public function handle_givenPendingMetricsAlreadySaved_returnsNothingWrittenTwice(): void
    {
        // Arrange
        app(MetricServiceInterface::class)->storeMetricAsync(1, self::MODEL_CLASS, MetricCategory::DungeonRouteMdtCopy, MetricTag::MdtCopyView, 1);
        $this->artisan(SavePending::class)->assertSuccessful();

        // Act
        $this->artisan(SavePending::class)->assertSuccessful();

        // Assert
        $this->assertSame(1, Metric::query()->where('model_class', self::MODEL_CLASS)->count());
    }
}
