<?php

namespace App\Service\Npc;

use Illuminate\Support\Collection;

interface NpcServiceInterface
{
    /**
     * @param  Collection<int, \App\Models\Dungeon> $dungeons
     * @return Collection<int, mixed>
     */
    public function getNpcsForDropdown(Collection $dungeons): Collection;

    /**
     * Moves what combat logs recorded about an NPC, its spells aside, to its new id: the characteristics, the
     * observations that keep combatlog:detectstaledata from deleting those, and the activity events.
     */
    public function moveCombatLogData(int $oldNpcId, int $newNpcId): void;
}
