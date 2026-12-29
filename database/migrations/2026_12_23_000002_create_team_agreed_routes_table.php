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
        Schema::create('team_agreed_routes', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('team_id');
            $table->integer('team_lineup_id')->nullable();
            $table->integer('dungeon_id');
            $table->integer('dungeon_route_id');
            $table->integer('level_min');
            $table->integer('level_max');
            $table->timestamps();

            $table->index(['team_id', 'dungeon_id', 'team_lineup_id'], 'team_agreed_routes_team_dungeon_lineup_index');
            $table->index('team_lineup_id', 'team_agreed_routes_lineup_id_index');
            $table->index('dungeon_route_id', 'team_agreed_routes_route_id_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('team_agreed_routes');
    }
};
