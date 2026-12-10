<?php

namespace Tests\Feature\Database\Migrations;

use App\Models\Metrics\MetricCategory;
use App\Models\Metrics\MetricTag;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

/**
 * The migration sweeps every metrics row, not just the fixtures, so each test runs inside a transaction that is
 * always rolled back.
 */
#[Group('Migrations')]
#[Group('Metric')]
final class DeleteMetricsWhoseTagIsNotAMetricTagTest extends PublicTestCase
{
    private const MIGRATION = 'migrations/2026_12_10_000000_delete_metrics_whose_tag_is_not_a_metric_tag.php';

    #[Test]
    public function up_givenARequestPathTagAndAMetricTag_deletesOnlyTheRequestPathRow(): void
    {
        // Arrange
        DB::beginTransaction();

        try {
            $legacyId  = $this->insertMetric(MetricCategory::ApiCall, 'api/v1/route');
            $validId   = $this->insertMetric(MetricCategory::DungeonRouteMdtCopy, MetricTag::MdtCopyView->value);
            $nullId    = $this->insertMetric(MetricCategory::DungeonRouteMdtCopy, null);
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

    private function insertMetric(MetricCategory $category, ?string $tag): int
    {
        return DB::table('metrics')->insertGetId([
            'model_id'    => null,
            'model_class' => null,
            'category'    => $category->value,
            'tag'         => $tag,
            'value'       => 1,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);
    }
}
