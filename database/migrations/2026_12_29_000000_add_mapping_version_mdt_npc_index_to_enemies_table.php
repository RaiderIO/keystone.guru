<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const string INDEX_NAME = 'enemies_mv_mdt_npc_idx';

    /**
     * mdt_npc_id and npc_id are not looked up through the index: they are in it so that MySQL filters on
     * `coalesce(mdt_npc_id, npc_id) = ?` inside the index instead of reading every enemy sharing the mdt_id.
     */
    public function up(): void
    {
        if (!Schema::hasIndex('enemies', self::INDEX_NAME)) {
            Schema::table('enemies', function (Blueprint $table) {
                $table->index(['mapping_version_id', 'mdt_id', 'mdt_npc_id', 'npc_id'], self::INDEX_NAME);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('enemies', self::INDEX_NAME)) {
            Schema::table('enemies', function (Blueprint $table) {
                $table->dropIndex(self::INDEX_NAME);
            });
        }
    }
};
