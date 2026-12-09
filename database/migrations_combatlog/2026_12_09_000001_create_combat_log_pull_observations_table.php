<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('combat_log_pull_observations', function (Blueprint $table) {
            $table->id();
            $table->integer('dungeon_id');
            $table->string('run_key');
            $table->string('combat_log_path');
            $table->unsignedSmallInteger('run_index');
            $table->unsignedSmallInteger('pull_index');
            $table->integer('key_level')->nullable();
            $table->integer('affix_group_id')->nullable();
            $table->integer('encounter_id')->nullable();
            $table->integer('duration_ms');
            $table->json('npcs');
            $table->unsignedBigInteger('killed_max_hp');
            $table->integer('player_deaths');
            $table->json('party_spec_ids');
            $table->timestamps();

            $table->unique(['combat_log_path', 'run_index', 'pull_index'], 'clpo_path_run_pull_unique');
            $table->index('dungeon_id', 'clpo_dungeon_index');
            $table->index('run_key', 'clpo_run_key_index');
            $table->index('created_at', 'clpo_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('combat_log_pull_observations');
    }
};
