<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('npc_worth_metrics', function (Blueprint $table) {
            $table->id();
            $table->integer('dungeon_id');
            $table->integer('npc_id');
            $table->integer('key_level_min');
            $table->integer('key_level_max')->nullable();
            $table->integer('run_count');
            $table->integer('runs_seen');
            $table->integer('runs_killed');
            $table->integer('units_seen');
            $table->integer('units_summoned');
            $table->integer('units_engaged');
            $table->integer('units_killed');
            $table->unsignedBigInteger('killed_max_hp');
            $table->unsignedBigInteger('killed_damage_taken');
            $table->unsignedBigInteger('engaged_ms');
            $table->unsignedBigInteger('damage_done');
            $table->integer('player_deaths');
            $table->integer('casts_started');
            $table->integer('casts_interrupted');
            $table->integer('casts_completed');
            $table->integer('debuffs_applied');
            $table->integer('dispelled');
            $table->integer('purged');
            $table->unsignedBigInteger('healing');
            $table->integer('boss_attempts')->nullable();
            $table->integer('boss_kills')->nullable();
            $table->timestamps();

            $table->unique(['dungeon_id', 'npc_id', 'key_level_min'], 'nwm_dungeon_npc_bracket_unique');
            $table->index('npc_id', 'nwm_npc_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('npc_worth_metrics');
    }
};
