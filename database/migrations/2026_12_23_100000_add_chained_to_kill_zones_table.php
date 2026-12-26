<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Added as the last column: MySQL then changes only the metadata of this large table instead of rebuilding it
        Schema::table('kill_zones', function (Blueprint $table) {
            $table->boolean('chained')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('kill_zones', function (Blueprint $table) {
            $table->dropColumn('chained');
        });
    }
};
