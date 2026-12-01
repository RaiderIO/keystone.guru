<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('dungeon_routes', function (Blueprint $table) {
            // Used by DungeonRouteRepository::getFavoritedPublicRoutesChangedBetween(): WHERE published_state_id = ? AND expires_at IS NULL AND updated_at >= ? AND updated_at < ?
            $table->index(['published_state_id', 'expires_at', 'updated_at'], 'dungeon_routes_pub_exp_updated_index');
        });
    }

    public function down(): void
    {
        Schema::table('dungeon_routes', function (Blueprint $table) {
            $table->dropIndex('dungeon_routes_pub_exp_updated_index');
        });
    }
};
