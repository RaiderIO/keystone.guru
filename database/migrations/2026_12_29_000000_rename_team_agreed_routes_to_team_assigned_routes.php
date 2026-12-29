<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const array INDEX_SUFFIXES = ['team_dungeon_lineup_index', 'lineup_id_index', 'route_id_index'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->rename('team_agreed_routes', 'team_assigned_routes');
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $this->rename('team_assigned_routes', 'team_agreed_routes');
    }

    private function rename(string $from, string $to): void
    {
        Schema::rename($from, $to);

        Schema::table($to, function (Blueprint $table) use ($from, $to) {
            foreach (self::INDEX_SUFFIXES as $suffix) {
                $table->renameIndex(sprintf('%s_%s', $from, $suffix), sprintf('%s_%s', $to, $suffix));
            }
        });
    }
};
