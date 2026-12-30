<?php

namespace Tests\Feature\App\Repository\Metrics;

use App\Models\Metrics\Metric;
use App\Models\Metrics\MetricAggregation;
use App\Models\Metrics\MetricCategory;
use App\Models\Metrics\MetricTag;
use App\Repositories\Database\Metrics\MetricAggregationRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use stdClass;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('MetricAggregationRepository')]
#[Group(Tier::FULL)]
final class MetricAggregationRepositoryTest extends PublicTestCase
{
    private MetricAggregationRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new MetricAggregationRepository();
    }

    #[Test]
    public function aggregateFromMetrics_givenOneChangedAndOneUnchangedGroup_writesOnlyTheChangedCount(): void
    {
        // Arrange
        $backdatedAt = '2020-01-01 00:00:00';

        try {
            $this->createMetric(MetricTag::MdtCopyView);
            $this->createMetric(MetricTag::MdtCopyEmbed);
            $this->repository->aggregateFromMetrics();
            MetricAggregation::query()->where('model_class', self::class)->toBase()->update(['updated_at' => $backdatedAt]);
            $this->createMetric(MetricTag::MdtCopyView);

            // Act
            $result = $this->repository->aggregateFromMetrics();

            // Assert
            $this->assertTrue($result);
            $changed   = $this->getAggregation(MetricTag::MdtCopyView);
            $unchanged = $this->getAggregation(MetricTag::MdtCopyEmbed);
            self::assertNotNull($changed);
            self::assertNotNull($unchanged);
            $this->assertSame(2, (int)$changed->value);
            $this->assertNotSame($backdatedAt, $changed->updated_at);
            $this->assertSame(1, (int)$unchanged->value);
            $this->assertSame($backdatedAt, $unchanged->updated_at);
        } finally {
            Metric::query()->where('model_class', self::class)->delete();
            MetricAggregation::query()->where('model_class', self::class)->delete();
        }
    }

    private function createMetric(MetricTag $tag): void
    {
        Metric::create([
            'model_id'    => 1,
            'model_class' => self::class,
            'category'    => MetricCategory::DungeonRouteMdtCopy,
            'tag'         => $tag,
            'value'       => 1,
        ]);
    }

    private function getAggregation(MetricTag $tag): ?stdClass
    {
        return MetricAggregation::query()
            ->where('model_class', self::class)
            ->where('tag', $tag)
            ->toBase()
            ->first();
    }
}
