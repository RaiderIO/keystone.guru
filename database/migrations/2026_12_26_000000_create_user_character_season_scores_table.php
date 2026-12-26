<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('user_character_season_scores', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('user_character_id');
            $table->integer('season_id');
            $table->decimal('score', 6, 1);
            $table->char('color', 7);

            $table->unique(['user_character_id', 'season_id'], 'ucss_character_season_unq');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_character_season_scores');
    }
};
