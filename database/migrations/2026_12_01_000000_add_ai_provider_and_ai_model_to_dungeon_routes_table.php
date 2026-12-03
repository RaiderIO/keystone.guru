<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('dungeon_routes', 'ai_provider')) {
            Schema::table('dungeon_routes', function (Blueprint $table) {
                $table->string('ai_provider', 16)->nullable()->after('ai_client_name');
                $table->string('ai_model', 100)->nullable()->after('ai_provider');
            });
        }

        DB::table('dungeon_routes')
            ->whereNotNull('ai_source')
            ->whereNull('ai_provider')
            ->update([
                'ai_provider' => DB::raw("CASE ai_source WHEN 'claude' THEN 'anthropic' WHEN 'codex' THEN 'openai' ELSE 'unknown' END"),
            ]);
    }

    public function down(): void
    {
        Schema::table('dungeon_routes', function (Blueprint $table) {
            $table->dropColumn(['ai_provider', 'ai_model']);
        });
    }
};
