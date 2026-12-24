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
        Schema::table('season_dungeons', function (Blueprint $table): void {
            $table->integer('mapping_version_id')->nullable()->after('dungeon_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('season_dungeons', function (Blueprint $table): void {
            $table->dropColumn('mapping_version_id');
        });
    }
};
