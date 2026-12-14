<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('combat_log_npc_worth_observations', function (Blueprint $table) {
            $table->id();
            $table->integer('dungeon_id');
            $table->integer('npc_id');
            $table->string('run_key');
            $table->string('combat_log_path');
            $table->unsignedSmallInteger('run_index');
            $table->integer('key_level')->nullable();
            $table->integer('affix_group_id')->nullable();
            $table->integer('units_seen');
            $table->integer('units_summoned');
            $table->integer('units_engaged');
            $table->integer('units_killed');
            $table->unsignedBigInteger('max_hp');
            $table->unsignedBigInteger('killed_max_hp');
            $table->unsignedBigInteger('engaged_ms');
            $table->unsignedBigInteger('damage_taken');
            $table->unsignedBigInteger('killed_damage_taken');
            $table->unsignedBigInteger('damage_done');
            $table->integer('player_deaths');
            $table->json('spells');
            $table->timestamps();

            $table->unique(['combat_log_path', 'run_index', 'npc_id'], 'clnwo_path_run_npc_unique');
            $table->index(['dungeon_id', 'npc_id'], 'clnwo_dungeon_npc_index');
            $table->index('run_key', 'clnwo_run_key_index');
            $table->index('created_at', 'clnwo_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('combat_log_npc_worth_observations');
    }
};
