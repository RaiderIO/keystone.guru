<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('dungeon_routes', 'ai_managed')) {
            Schema::table('dungeon_routes', function (Blueprint $table) {
                $table->boolean('ai_managed')->default(false)->after('ai_client_name');
            });
        }

        // create_route is the only writer of ai_source (or, once it exists, ai_provider) on a route without clone_of or
        // upgrade_of_dungeon_route_id: a website clone always sets clone_of and an upgrade draft always sets
        // upgrade_of_dungeon_route_id
        $hasAiProvider = Schema::hasColumn('dungeon_routes', 'ai_provider');
        DB::table('dungeon_routes')
            ->where(static function (Builder $builder) use ($hasAiProvider): void {
                $builder->whereNotNull('ai_source');
                if ($hasAiProvider) {
                    $builder->orWhereNotNull('ai_provider');
                }
            })
            ->whereNull('clone_of')
            ->whereNull('upgrade_of_dungeon_route_id')
            ->where('ai_managed', false)
            ->update(['ai_managed' => true]);
    }

    public function down(): void
    {
        Schema::table('dungeon_routes', function (Blueprint $table) {
            $table->dropColumn('ai_managed');
        });
    }
};
