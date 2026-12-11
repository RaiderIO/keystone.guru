<?php

namespace Tests\Unit\App\Models\Metrics;

use App\Models\Metrics\MetricAggregation;
use App\Models\Metrics\MetricCategory;
use App\Models\Metrics\MetricTag;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

/**
 * metric_aggregations.category and .tag read as enum cases, and serialize back to the stored scalars that the
 * dungeon route JSON exposes through the metricAggregations relation.
 */
#[Group('Models')]
#[Group('Metric')]
final class MetricAggregationCastsTest extends PublicTestCase
{
    #[Test]
    public function getAttribute_givenAStoredCategory_returnsTheMetricCategoryCase(): void
    {
        // Arrange
        $metricAggregation = $this->createMetricAggregation();

        // Act
        $result = $metricAggregation->getAttribute('category');

        // Assert
        $this->assertSame(MetricCategory::DungeonRouteMdtCopy, $result);
    }

    #[Test]
    public function getAttribute_givenAStoredTag_returnsTheMetricTagCase(): void
    {
        // Arrange
        $metricAggregation = $this->createMetricAggregation();

        // Act
        $result = $metricAggregation->getAttribute('tag');

        // Assert
        $this->assertSame(MetricTag::MdtCopyEmbed, $result);
    }

    #[Test]
    public function toArray_givenAStoredAggregation_returnsTheStoredScalars(): void
    {
        // Arrange
        $metricAggregation = $this->createMetricAggregation();

        // Act
        $result = $metricAggregation->toArray();

        // Assert
        $this->assertSame(['category' => 1, 'tag' => 'embed', 'value' => 3], $result);
    }

    private function createMetricAggregation(): MetricAggregation
    {
        $metricAggregation = new MetricAggregation();
        $metricAggregation->setRawAttributes([
            'model_id'    => 1,
            'model_class' => 'App\\Models\\DungeonRoute\\DungeonRoute',
            'category'    => 1,
            'tag'         => 'embed',
            'value'       => 3,
        ]);

        return $metricAggregation;
    }
}
