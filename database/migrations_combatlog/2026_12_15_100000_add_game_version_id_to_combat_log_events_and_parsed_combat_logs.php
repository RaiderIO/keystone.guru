<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * NULL is everything ingested before the column existed, which was all Retail.
     */
    private const array TABLES = [
        'combat_log_npc_events'   => 'npc_id',
        'combat_log_spell_events' => 'spell_id',
        'parsed_combat_logs'      => 'run_id',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $tableName => $after) {
            Schema::table($tableName, function (Blueprint $table) use ($after) {
                $table->unsignedInteger('game_version_id')->nullable()->after($after);
            });
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::TABLES) as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('game_version_id');
            });
        }
    }
};
