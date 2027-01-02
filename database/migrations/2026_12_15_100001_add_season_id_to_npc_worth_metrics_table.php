<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('npc_worth_metrics', function (Blueprint $table) {
            $table->integer('season_id')->nullable()->after('id');

            $table->dropUnique('nwm_dungeon_npc_bracket_unique');
            $table->unique(['dungeon_id', 'season_id', 'npc_id', 'key_level_min'], 'nwm_dungeon_season_npc_bracket_unique');
        });
    }

    public function down(): void
    {
        // Derived rows: two seasons of one dungeon would collide on the narrower key
        DB::table('npc_worth_metrics')->truncate();

        Schema::table('npc_worth_metrics', function (Blueprint $table) {
            $table->dropUnique('nwm_dungeon_season_npc_bracket_unique');
            $table->dropColumn('season_id');
            $table->unique(['dungeon_id', 'npc_id', 'key_level_min'], 'nwm_dungeon_npc_bracket_unique');
        });
    }
};
