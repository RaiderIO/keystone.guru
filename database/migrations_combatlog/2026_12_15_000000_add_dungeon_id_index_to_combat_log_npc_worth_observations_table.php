<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('combat_log_npc_worth_observations', function (Blueprint $table) {
            $table->index(['dungeon_id', 'id'], 'clnwo_dungeon_id_index');
        });
    }

    public function down(): void
    {
        Schema::table('combat_log_npc_worth_observations', function (Blueprint $table) {
            $table->dropIndex('clnwo_dungeon_id_index');
        });
    }
};
