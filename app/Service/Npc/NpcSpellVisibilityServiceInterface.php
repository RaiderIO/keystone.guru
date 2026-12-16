<?php

namespace App\Service\Npc;

use App\Models\Npc\NpcSpell;
use App\Models\Spell\Spell;
use App\Service\Npc\Dtos\NpcSpellVisibilityChange;
use Illuminate\Support\Collection;

interface NpcSpellVisibilityServiceInterface
{
    /**
     * Per NPC, groups its spells by English name and keeps only the most informative spell of each group visible for
     * that NPC. Never changes a row an admin set by hand, `spells.hidden_on_map`, or another NPC's rows.
     *
     * @param  int|null                                  $npcId  Only this NPC; every NPC when null
     * @param  bool                                      $dryRun Report the changes without writing them
     * @return Collection<int, NpcSpellVisibilityChange>
     */
    public function hideDuplicateSpells(?int $npcId = null, bool $dryRun = false): Collection;

    /**
     * Sets whether the NPC hides the spell, as an admin decision the duplicate detection keeps from then on.
     */
    public function setHiddenForNpcManually(NpcSpell $npcSpell, bool $hiddenForNpc): void;

    /**
     * How much a spell tells a player: one point per filled-in property. Higher is more informative.
     */
    public function getInformationScore(Spell $spell): int;
}
