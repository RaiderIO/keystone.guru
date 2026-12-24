<?php

namespace Tests\Feature\Database\Migrations;

use App\Models\Metrics\MetricCategory;
use App\Models\Metrics\MetricTag;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * The migration sweeps every metrics and metric_aggregations row, not just the fixtures, so each test runs inside a
 * transaction that is always rolled back.
 */
#[Group('Migrations')]
#[Group('Metric')]
#[Group(Tier::FULL)]
final class DeleteMetricRowsTheMetricEnumsCannotRepresentTest extends PublicTestCase
{
    private const MIGRATION = 'migrations/2026_12_10_000000_delete_metric_rows_the_metric_enums_cannot_represent.php';

    private const MODEL_CLASS = 'DeleteMetricRowsTestModel';

    private const UNKNOWN_CATEGORY = 999;

    #[Test]
    public function up_givenMetricsWithARequestPathTagAndAMetricTag_deletesOnlyTheRequestPathRow(): void
    {
        // Arrange
        DB::beginTransaction();

        try {
            $legacyId  = $this->insertMetric(MetricCategory::ApiCall->value, 'api/v1/route');
            $validId   = $this->insertMetric(MetricCategory::DungeonRouteMdtCopy->value, MetricTag::MdtCopyView->value);
            $nullId    = $this->insertMetric(MetricCategory::DungeonRouteMdtCopy->value, null);
            $migration = require database_path(self::MIGRATION);

            // Act
            $migration->up();

            // Assert
            $this->assertFalse(DB::table('metrics')->where('id', $legacyId)->exists());
            $this->assertTrue(DB::table('metrics')->where('id', $validId)->exists());
            $this->assertTrue(DB::table('metrics')->where('id', $nullId)->exists());
        } finally {
            DB::rollBack();
        }
    }

    #[Test]
    public function up_givenAMetricWithAnUnknownCategory_deletesIt(): void
    {
        // Arrange
        DB::beginTransaction();

        try {
            $unknownId = $this->insertMetric(self::UNKNOWN_CATEGORY, MetricTag::MdtCopyView->value);
            $migration = require database_path(self::MIGRATION);

            // Act
            $migration->up();

            // Assert
            $this->assertFalse(DB::table('metrics')->where('id', $unknownId)->exists());
        } finally {
            DB::rollBack();
        }
    }

    #[Test]
    public function up_givenAggregationsWithARequestPathTagAnUnknownCategoryAndAMetricTag_deletesOnlyTheUnrepresentableRows(): void
    {
        // Arrange
        DB::beginTransaction();

        try {
            $this->insertAggregation(1, MetricCategory::ApiCall->value, 'api/v1/route');
            $this->insertAggregation(2, self::UNKNOWN_CATEGORY, MetricTag::MdtCopyView->value);
            $this->insertAggregation(3, MetricCategory::DungeonRouteMdtCopy->value, MetricTag::MdtCopyView->value);
            $migration = require database_path(self::MIGRATION);

            // Act
            $migration->up();

            // Assert
            $this->assertSame(
                [3],
                DB::table('metric_aggregations')->where('model_class', self::MODEL_CLASS)->orderBy('model_id')->pluck('model_id')->all(),
            );
        } finally {
            DB::rollBack();
        }
    }

    private function insertMetric(int $category, ?string $tag): int
    {
        return DB::table('metrics')->insertGetId([
            'model_id'    => null,
            'model_class' => null,
            'category'    => $category,
            'tag'         => $tag,
            'value'       => 1,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
    }

    private function insertAggregation(int $modelId, int $category, string $tag): void
    {
        DB::table('metric_aggregations')->insert([
            'model_id'    => $modelId,
            'model_class' => self::MODEL_CLASS,
            'category'    => $category,
            'tag'         => $tag,
            'value'       => 1,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
    }
}
