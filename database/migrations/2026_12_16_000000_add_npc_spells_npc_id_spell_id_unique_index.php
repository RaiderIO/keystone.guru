<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const string INDEX_NAME = 'npc_spells_npc_id_spell_id_unique';

    private const int MAX_ATTEMPTS = 5;

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Lets a run that stopped after the index was created finish
        if (Schema::hasIndex('npc_spells', self::INDEX_NAME)) {
            return;
        }

        // The release still running during the deploy may insert a duplicate between the clean-up and the index
        for ($attempt = 1; ; $attempt++) {
            $this->deleteDuplicatePairs();

            try {
                Schema::table('npc_spells', function (Blueprint $table) {
                    $table->unique(['npc_id', 'spell_id'], self::INDEX_NAME);
                });

                return;
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt === self::MAX_ATTEMPTS) {
                    throw $e;
                }
            }
        }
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
