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
        Schema::table('team_lineups', function (Blueprint $table) {
            // Lineups that share a position are listed oldest first
            $table->integer('position')->default(0)->after('name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('team_lineups', function (Blueprint $table) {
            $table->dropColumn('position');
        });
    }
};
