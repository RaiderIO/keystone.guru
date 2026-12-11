<?php

use App\Models\Metrics\MetricCategory;
use App\Models\Metrics\MetricTag;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private const CHUNK_SIZE = 10000;

    public function up(): void
    {
        $categories = array_map(static fn(MetricCategory $category) => $category->value, MetricCategory::cases());
        $tags       = array_map(static fn(MetricTag $tag) => $tag->value, MetricTag::cases());

        foreach (['metrics', 'metric_aggregations'] as $table) {
            do {
                $deleted = DB::table($table)
                    ->where(static fn(Builder $query) => $query
                        ->whereNotIn('category', $categories)
                        ->orWhere(static fn(Builder $query) => $query
                            ->whereNotNull('tag')
                            ->whereNotIn('tag', $tags)))
                    ->limit(self::CHUNK_SIZE)
                    ->delete();
            } while ($deleted > 0);
        }
    }

    public function down(): void
    {
        // The deleted rows cannot be restored.
    }
};
