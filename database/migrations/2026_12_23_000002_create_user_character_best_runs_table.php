<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('user_character_best_runs', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('user_character_id');
            $table->integer('season_id');
            $table->integer('dungeon_id');
            $table->unsignedSmallInteger('key_level');
            $table->dateTime('completed_at');

            $table->unique(['user_character_id', 'season_id', 'dungeon_id'], 'ucbr_character_season_dungeon_unq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_character_best_runs');
    }
};
