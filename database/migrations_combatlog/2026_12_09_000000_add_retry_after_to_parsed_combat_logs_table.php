<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('parsed_combat_logs', function (Blueprint $table) {
            $table->timestamp('retry_after')->nullable()->after('run_id');
        });
    }

    public function down(): void
    {
        Schema::table('parsed_combat_logs', function (Blueprint $table) {
            $table->dropColumn('retry_after');
        });
    }
};
