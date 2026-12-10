<?php

use App\Models\Metrics\MetricTag;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private const CHUNK_SIZE = 10000;

    public function up(): void
    {
        $tags = array_map(static fn(MetricTag $tag) => $tag->value, MetricTag::cases());

        do {
            $deleted = DB::table('metrics')
                ->whereNotNull('tag')
                ->whereNotIn('tag', $tags)
                ->limit(self::CHUNK_SIZE)
                ->delete();
        } while ($deleted > 0);
    }

    public function down(): void
    {
        // The deleted rows cannot be restored.
    }
};
