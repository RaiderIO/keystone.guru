<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private const int CHUNK_SIZE = 10000;

    /** Pennant stores a flag under its class name. */
    private const array REMOVED_FEATURES = [
        'App\Features\ApiTokens',
        'App\Features\Mcp',
        'App\Features\WalkGraphLayer',
        'App\Features\WalkGraphAggroReachability',
    ];

    public function up(): void
    {
        do {
            $deleted = DB::table('features')
                ->whereIn('name', self::REMOVED_FEATURES)
                ->limit(self::CHUNK_SIZE)
                ->delete();
        } while ($deleted > 0);
    }

    public function down(): void
    {
        // The deleted rows cannot be restored.
    }
};
