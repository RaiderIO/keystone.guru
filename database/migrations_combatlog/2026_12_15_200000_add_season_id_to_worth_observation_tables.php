<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * NULL means the ingest did not know the run's season: rows written before the column existed and logs that did
     * not come from the Raider.IO poll.
     */
    private const array TABLES = [
        'combat_log_npc_worth_observations',
        'combat_log_pull_observations',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $tableName) {
            // MySQL refuses an ALGORITHM=INSTANT it cannot honour instead of copying the table
            DB::connection($this->getConnection())->statement(sprintf(
                'ALTER TABLE `%s` ADD COLUMN `season_id` INT NULL AFTER `affix_group_id`, ALGORITHM=INSTANT',
                $tableName,
            ));
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('season_id');
            });
        }
    }
};
