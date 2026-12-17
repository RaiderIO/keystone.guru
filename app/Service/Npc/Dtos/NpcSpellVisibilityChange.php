<?php

namespace App\Service\Npc\Dtos;

/**
 * One npc_spells row whose `hidden_for_npc` the duplicate spell detection changes.
 */
readonly class NpcSpellVisibilityChange
{
    public function __construct(
        public int    $npcSpellId,
        public int    $npcId,
        public int    $spellId,
        public string $spellName,
        public bool   $hiddenForNpc,
        public int    $keptSpellId,
    ) {
    }
}
