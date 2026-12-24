<?php

namespace Tests\Feature\Service\Metric;

use App\Models\Metrics\MetricCategory;
use App\Models\Metrics\MetricTag;
use App\Service\Metric\MetricServiceInterface;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Metric')]
final class MetricServiceTest extends PublicTestCase
{
    private const string TEST_MODEL_CLASS = 'Tests\\Feature\\Service\\Metric\\MetricServiceTest';

    private const int TEST_MODEL_ID = 999999001;

    private const string BACKDATED_AT = '2020-01-01 00:00:00';

    #[Test]
    #[Group(Tier::FULL)]
    public function aggregateMetrics_givenNewGroup_insertsItsCount(): void
    {
        // Arrange
        $metricService = $this->app->make(MetricServiceInterface::class);

        try {
            $this->storeTestMetric($metricService, MetricTag::MdtCopyView);
            $this->storeTestMetric($metricService, MetricTag::MdtCopyView);

            // Act
            $metricService->aggregateMetrics();

            // Assert
            $aggregation = $this->getAggregation(MetricTag::MdtCopyView);
            $this->assertNotNull($aggregation);
            $this->assertSame(2, (int)$aggregation->value);
        } finally {
            $this->deleteTestRows();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function aggregateMetrics_givenNoNewMetrics_leavesAggregationRowUntouched(): void
    {
        // Arrange
        $metricService = $this->app->make(MetricServiceInterface::class);

        try {
            $this->storeTestMetric($metricService, MetricTag::MdtCopyView);
            $this->storeTestMetric($metricService, MetricTag::MdtCopyView);
            $metricService->aggregateMetrics();
            $this->backdateAggregations();

            // Act
            $metricService->aggregateMetrics();

            // Assert
            $aggregation = $this->getAggregation(MetricTag::MdtCopyView);
            self::assertNotNull($aggregation);
            $this->assertSame(2, (int)$aggregation->value);
            $this->assertSame(self::BACKDATED_AT, $aggregation->updated_at);
        } finally {
            $this->deleteTestRows();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function aggregateMetrics_givenNewMetricInOneGroup_updatesOnlyThatGroup(): void
    {
        // Arrange
        $metricService = $this->app->make(MetricServiceInterface::class);

        try {
            $this->storeTestMetric($metricService, MetricTag::MdtCopyView);
            $this->storeTestMetric($metricService, MetricTag::MdtCopyEmbed);
            $metricService->aggregateMetrics();
            $this->backdateAggregations();
            $this->storeTestMetric($metricService, MetricTag::MdtCopyView);

            // Act
            $metricService->aggregateMetrics();

            // Assert
            $changedAggregation = $this->getAggregation(MetricTag::MdtCopyView);
            self::assertNotNull($changedAggregation);
            $this->assertSame(2, (int)$changedAggregation->value);
            $this->assertNotSame(self::BACKDATED_AT, $changedAggregation->updated_at);

            $unchangedAggregation = $this->getAggregation(MetricTag::MdtCopyEmbed);
            self::assertNotNull($unchangedAggregation);
            $this->assertSame(1, (int)$unchangedAggregation->value);
            $this->assertSame(self::BACKDATED_AT, $unchangedAggregation->updated_at);
        } finally {
            $this->deleteTestRows();
        }
    }

    #[Test]
    public function flushPendingMetrics_givenAnAsyncMetric_returnsTheStoredCategoryAndTagScalars(): void
    {
        // Arrange
        $metricService = $this->app->make(MetricServiceInterface::class);
        $metricService->flushPendingMetrics();
        $metricService->storeMetricAsync(
            self::TEST_MODEL_ID,
            self::TEST_MODEL_CLASS,
            MetricCategory::DungeonRouteMdtCopy,
            MetricTag::MdtCopyEmbed,
            1,
        );

        // Act
        $result = $metricService->flushPendingMetrics();

        // Assert
        $this->assertCount(1, $result);
        $this->assertSame(1, $result[0]['category']);
        $this->assertSame('embed', $result[0]['tag']);
    }

    private function storeTestMetric(MetricServiceInterface $metricService, MetricTag $tag): void
    {
        $metricService->storeMetric(
            self::TEST_MODEL_ID,
            self::TEST_MODEL_CLASS,
            MetricCategory::DungeonRouteMdtCopy,
            $tag,
            1,
        );
    }

    private function getAggregation(MetricTag $tag): ?stdClass
    {
        return DB::table('metric_aggregations')
            ->where('model_id', self::TEST_MODEL_ID)
            ->where('model_class', self::TEST_MODEL_CLASS)
            ->where('category', MetricCategory::DungeonRouteMdtCopy->value)
            ->where('tag', $tag->value)
            ->first();
    }

    private function backdateAggregations(): void
    {
        DB::table('metric_aggregations')
            ->where('model_class', self::TEST_MODEL_CLASS)
            ->update(['updated_at' => self::BACKDATED_AT]);
    }

    private function deleteTestRows(): void
    {
        DB::table('metrics')->where('model_class', self::TEST_MODEL_CLASS)->delete();
        DB::table('metric_aggregations')->where('model_class', self::TEST_MODEL_CLASS)->delete();
    }
}
