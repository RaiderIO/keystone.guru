<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * NULL means unknown: rows written before the column existed (all of them Retail) and the removal events of the
     * staleness sweep, which no single log produced.
     */
    private const array TABLES = [
        'combat_log_npc_events'   => 'npc_id',
        'combat_log_spell_events' => 'spell_id',
        'parsed_combat_logs'      => 'run_id',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $tableName => $after) {
            // The event tables are large: MySQL refuses an ALGORITHM=INSTANT it cannot honour instead of copying them
            DB::connection($this->getConnection())->statement(sprintf(
                'ALTER TABLE `%s` ADD COLUMN `game_version_id` INT UNSIGNED NULL AFTER `%s`, ALGORITHM=INSTANT',
                $tableName,
                $after,
            ));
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
