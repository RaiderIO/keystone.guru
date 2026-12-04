<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('dungeon_routes', function (Blueprint $table) {
            $table->timestamp('content_updated_at')->nullable()->after('updated_at');

            // Used by DungeonRouteRepository::getFavoritedPublicRoutesChangedBetween(): WHERE published_state_id = ? AND expires_at IS NULL AND content_updated_at >= ? AND content_updated_at < ?
            $table->index(['published_state_id', 'expires_at', 'content_updated_at'], 'dungeon_routes_pub_exp_content_updated_index');
        });
    }

    public function down(): void
    {
        Schema::table('dungeon_routes', function (Blueprint $table) {
            $table->dropIndex('dungeon_routes_pub_exp_content_updated_index');
            $table->dropColumn('content_updated_at');
        });
    }
};
