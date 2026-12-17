<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const string INDEX_NAME = 'npc_spells_npc_id_spell_id_unique';

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->deleteDuplicatePairs();

        // The release still running during the deploy may insert a duplicate after the first pass
        $this->deleteDuplicatePairs();

        Schema::table('npc_spells', function (Blueprint $table) {
            $table->unique(['npc_id', 'spell_id'], self::INDEX_NAME);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('npc_spells', function (Blueprint $table) {
            $table->dropUnique(self::INDEX_NAME);
        });
    }

    private function deleteDuplicatePairs(): void
    {
        // A row only holds (npc_id, spell_id), so duplicates are identical: keep the lowest id of each pair. A
        // self-joined multi-table DELETE leaves rows behind once a pair has three or more copies.
        $duplicatePairs = DB::table('npc_spells')
            ->select(['npc_id', 'spell_id'])
            ->selectRaw('MIN(id) AS original_id')
            ->groupBy(['npc_id', 'spell_id'])
            ->havingRaw('COUNT(*) > 1')
            ->get();

        foreach ($duplicatePairs as $duplicatePair) {
            DB::table('npc_spells')
                ->where('npc_id', $duplicatePair->npc_id)
                ->where('spell_id', $duplicatePair->spell_id)
                ->where('id', '>', $duplicatePair->original_id)
                ->delete();
        }
    }
};
