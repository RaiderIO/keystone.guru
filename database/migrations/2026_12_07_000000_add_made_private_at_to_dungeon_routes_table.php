<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('dungeon_routes', function (Blueprint $table) {
            $table->timestamp('made_private_at')->nullable()->after('content_updated_at');

            // Used by DungeonRouteRepository::getFavoritedRoutesMadePrivateBetween(): WHERE made_private_at >= ? AND made_private_at < ?
            $table->index(['made_private_at'], 'dungeon_routes_made_private_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('dungeon_routes', function (Blueprint $table) {
            $table->dropIndex('dungeon_routes_made_private_at_index');
            $table->dropColumn('made_private_at');
        });
    }
};
