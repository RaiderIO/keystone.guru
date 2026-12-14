<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('dungeon_routes', 'ai_source')) {
            return;
        }

        $this->backfillProviderFromAiSource();
        $this->copyProviderOntoCopiesOfAiRoutes('clone_of', 'public_key');
        $this->copyProviderOntoCopiesOfAiRoutes('upgrade_of_dungeon_route_id', 'id');

        Schema::table('dungeon_routes', function (Blueprint $table) {
            $table->dropColumn('ai_source');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('dungeon_routes', 'ai_source')) {
            return;
        }

        Schema::table('dungeon_routes', function (Blueprint $table) {
            $table->string('ai_source', 16)->nullable()->after('published_state_id');
        });
    }

    private function backfillProviderFromAiSource(): void
    {
        DB::table('dungeon_routes')
            ->whereNotNull('ai_source')
            ->whereNull('ai_provider')
            ->update([
                'ai_provider' => DB::raw("CASE ai_source WHEN 'claude' THEN 'anthropic' WHEN 'codex' THEN 'openai' ELSE 'unknown' END"),
            ]);
    }

    private function copyProviderOntoCopiesOfAiRoutes(string $copyColumn, string $sourceColumn): void
    {
        DB::table('dungeon_routes as copies')
            ->join('dungeon_routes as sources', sprintf('sources.%s', $sourceColumn), '=', sprintf('copies.%s', $copyColumn))
            ->whereNull('copies.ai_provider')
            ->whereNotNull('copies.ai_client_name')
            ->whereNotNull('sources.ai_provider')
            ->update([
                'copies.ai_provider' => DB::raw('sources.ai_provider'),
                'copies.ai_model'    => DB::raw('sources.ai_model'),
            ]);
    }
};
