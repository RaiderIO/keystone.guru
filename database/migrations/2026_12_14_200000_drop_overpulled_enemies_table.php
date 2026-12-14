<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::dropIfExists('overpulled_enemies');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('overpulled_enemies')) {
            return;
        }

        Schema::create('overpulled_enemies', static function (Blueprint $table) {
            $table->id();
            $table->integer('live_session_id');
            $table->integer('kill_zone_id');
            $table->integer('npc_id')->nullable();
            $table->integer('mdt_id')->nullable();
            $table->integer('enemy_id');

            $table->index('live_session_id', 'overpulled_enemies_live_session_id_index');
            $table->index('kill_zone_id', 'overpulled_enemies_kill_zone_id_index');
            $table->index('enemy_id', 'overpulled_enemies_enemy_id_index');
            $table->index(
                ['live_session_id', 'kill_zone_id', 'enemy_id'],
                'overpulled_enemies_live_session_id_kill_zone_id_enemy_id_index',
            );
            $table->index(['npc_id', 'mdt_id'], 'overpulled_enemies_npc_id_mdt_id_index');
        });

        // `enemy_id` is NOT NULL without a default; 0 stands in for an npc/mdt pair that matches no enemy of the
        // session's mapping version.
        DB::statement('
            INSERT INTO `overpulled_enemies` (`live_session_id`, `kill_zone_id`, `npc_id`, `mdt_id`, `enemy_id`)
            SELECT `lsoe`.`live_session_id`, `lsoe`.`kill_zone_id`, `lsoe`.`npc_id`, `lsoe`.`mdt_id`, COALESCE((
                SELECT MIN(`enemies`.`id`)
                FROM `live_sessions`
                JOIN `dungeon_routes` ON `dungeon_routes`.`id` = `live_sessions`.`dungeon_route_id`
                JOIN `enemies` ON `enemies`.`mapping_version_id` = `dungeon_routes`.`mapping_version_id`
                WHERE `live_sessions`.`id` = `lsoe`.`live_session_id`
                  AND `enemies`.`npc_id` = `lsoe`.`npc_id`
                  AND `enemies`.`mdt_id` = `lsoe`.`mdt_id`
            ), 0)
            FROM `live_session_overpulled_enemies` `lsoe`
        ');
    }
};
