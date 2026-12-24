<?php

namespace Tests\Feature\Console\Commands\Scheduler\Metric;

use App\Console\Commands\Scheduler\Metric\Aggregate;
use App\Models\Metrics\Metric;
use App\Models\Metrics\MetricAggregation;
use App\Models\Metrics\MetricCategory;
use App\Models\Metrics\MetricTag;
use App\Service\Telemetry\TelemetryServiceInterface;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('Metric')]
#[Group('MetricAggregate')]
#[Group(Tier::FULL)]
final class AggregateTest extends PublicTestCase
{
    private const string MODEL_CLASS = 'AggregateTestModel';

    private const string UNCHANGED_SINCE = '2020-01-01 00:00:00';

    #[\Override]
    protected function tearDown(): void
    {
        try {
            Metric::query()->where('model_class', self::MODEL_CLASS)->delete();
            MetricAggregation::query()->where('model_class', self::MODEL_CLASS)->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function handle_givenMetrics_returnsOneAggregationPerModelWithItsMetricCount(): void
    {
        // Arrange
        $this->createMetrics(1, 3);
        $this->createMetrics(2, 1);

        // Act
        $this->artisan(Aggregate::class)->assertSuccessful();

        // Assert
        $this->assertSame([1 => 3, 2 => 1], $this->getAggregatedValuesByModelId());
    }

    #[Test]
    public function handle_givenAggregationWhoseCountDidNotChange_returnsItsUpdatedAtKept(): void
    {
        // Arrange
        $this->createMetrics(1, 2);
        $this->createMetrics(2, 2);
        $this->createAggregation(1, 2);
        $this->createAggregation(2, 1);

        // Act
        $this->artisan(Aggregate::class)->assertSuccessful();

        // Assert
        $this->assertSame([1 => 2, 2 => 2], $this->getAggregatedValuesByModelId());
        $this->assertSame(self::UNCHANGED_SINCE, $this->getAggregationUpdatedAt(1));
        $this->assertNotSame(self::UNCHANGED_SINCE, $this->getAggregationUpdatedAt(2));
    }

    private function createMetrics(int $modelId, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            Metric::create([
                'model_id'    => $modelId,
                'model_class' => self::MODEL_CLASS,
                'category'    => MetricCategory::DungeonRouteMdtCopy,
                'tag'         => MetricTag::MdtCopyView,
                'value'       => 1,
            ]);
        }
    }

    private function createAggregation(int $modelId, int $value): void
    {
        DB::table('metric_aggregations')->insert([
            'model_id'    => $modelId,
            'model_class' => self::MODEL_CLASS,
            'category'    => MetricCategory::DungeonRouteMdtCopy->value,
            'tag'         => MetricTag::MdtCopyView->value,
            'value'       => $value,
            'created_at'  => self::UNCHANGED_SINCE,
            'updated_at'  => self::UNCHANGED_SINCE,
        ]);
    }

    /**
     * @return array<int, int>
     */
    private function getAggregatedValuesByModelId(): array
    {
        return MetricAggregation::query()
            ->where('model_class', self::MODEL_CLASS)
            ->orderBy('model_id')
            ->pluck('value', 'model_id')
            ->all();
    }

    private function getAggregationUpdatedAt(int $modelId): ?string
    {
        return DB::table('metric_aggregations')
            ->where('model_class', self::MODEL_CLASS)
            ->where('model_id', $modelId)
            ->value('updated_at');
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(TelemetryServiceInterface::class, $this->createStubPublic(TelemetryServiceInterface::class));
    }
}
