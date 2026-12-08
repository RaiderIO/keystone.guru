<?php

namespace Tests\Unit\App\Models\Metrics;

use App\Models\Metrics\Metric;
use App\Models\Metrics\MetricCategory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

/**
 * metrics.category reads as a MetricCategory case and serializes back to the stored int; metrics.tag stays a plain
 * string because MetricCategory::ApiCall rows store a request path there.
 */
#[Group('Models')]
#[Group('Metric')]
final class MetricCategoryCastTest extends PublicTestCase
{
    #[Test]
    #[DataProvider('metricCategoryProvider')]
    public function getAttribute_givenAStoredMetricCategory_returnsTheEnumCase(int $storedValue, MetricCategory $expectedCase): void
    {
        // Arrange
        $metric = new Metric();
        $metric->setRawAttributes(['category' => $storedValue]);

        // Act
        $result = $metric->getAttribute('category');

        // Assert
        $this->assertSame($expectedCase, $result);
    }

    #[Test]
    #[DataProvider('metricCategoryProvider')]
    public function attributesToArray_givenAStoredMetricCategory_returnsTheStoredInt(int $storedValue, MetricCategory $expectedCase): void
    {
        // Arrange
        $metric = new Metric();
        $metric->setRawAttributes(['category' => $storedValue]);

        // Act
        $result = $metric->attributesToArray();

        // Assert
        $this->assertSame($storedValue, $result['category'] ?? null);
    }

    /**
     * @return array<string, array{int, MetricCategory}>
     */
    public static function metricCategoryProvider(): array
    {
        return [
            'dungeon route mdt copy' => [1, MetricCategory::DungeonRouteMdtCopy],
            'api call'               => [10, MetricCategory::ApiCall],
        ];
    }

    #[Test]
    public function getAttribute_givenAStoredRequestPathTag_returnsTheStoredString(): void
    {
        // Arrange
        $metric = new Metric();
        $metric->setRawAttributes([
            'category' => MetricCategory::ApiCall->value,
            'tag'      => 'api/v1/route',
        ]);

        // Act
        $result = $metric->getAttribute('tag');

        // Assert
        $this->assertSame('api/v1/route', $result);
    }
}
