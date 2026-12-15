<?php

namespace App\Service\CombatLog\NpcWorthFacts;

use App\Models\Dungeon;
use App\Models\Npc\Npc;
use App\Models\Spell\KnownSpell;
use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthFactsReference;
use App\Service\CombatLog\Filters\UnitDefeatedFilter;

/**
 * The reference data of NpcWorth facts as the database and the code have it now.
 */
class NpcWorthFactsReferenceFactory
{
    public function create(): NpcWorthFactsReference
    {
        $dungeonIdsByChallengeModeId = [];
        $dungeonIdsByMapId           = [];
        foreach (Dungeon::query()->orderBy('id')->get(['id', 'challenge_mode_id', 'map_id']) as $dungeon) {
            if ($dungeon->challenge_mode_id !== null) {
                $dungeonIdsByChallengeModeId[(int)$dungeon->challenge_mode_id] ??= $dungeon->id;
            }

            if ($dungeon->map_id !== null) {
                $dungeonIdsByMapId[(int)$dungeon->map_id] ??= $dungeon->id;
            }
        }

        $encounterNpcIds = [];
        foreach (Npc::query()->whereNotNull('encounter_id')->orderBy('id')->pluck('encounter_id', 'id') as $npcId => $encounterId) {
            $encounterNpcIds[(int)$encounterId][] = (int)$npcId;
        }

        return new NpcWorthFactsReference(
            $dungeonIdsByChallengeModeId,
            $dungeonIdsByMapId,
            $encounterNpcIds,
            KnownSpell::combatLogBlockedSpellIds(),
            KnownSpell::CHARM_SPELLS,
            UnitDefeatedFilter::DEFEATED_PERCENTAGE,
        );
    }
}
