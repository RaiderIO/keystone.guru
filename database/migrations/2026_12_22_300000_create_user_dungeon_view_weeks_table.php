<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('user_dungeon_view_weeks', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('user_id');
            $table->date('week_start');
            $table->integer('dungeon_id');
            $table->unsignedInteger('views');
            $table->unsignedInteger('routes_viewed');

            $table->unique(['user_id', 'week_start', 'dungeon_id'], 'user_dungeon_view_weeks_user_week_dungeon_unique');
            $table->index('week_start');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_dungeon_view_weeks');
    }
};
