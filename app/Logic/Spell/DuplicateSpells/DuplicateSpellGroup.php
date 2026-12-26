<?php

namespace App\Logic\Spell\DuplicateSpells;

use App\Models\Spell\Spell;
use Illuminate\Support\Collection;

/**
 * The visible spells of one name that at least one NPC has more than one of.
 */
readonly class DuplicateSpellGroup
{
    /**
     * @param Collection<int, Spell>        $spells           Keyed by spell id
     * @param array<int, array<int, int>>   $npcIdsBySpellId  Every NPC that has the spell
     * @param array<int, int>               $keptIdByHiddenId The spells that can be hidden, with the spell that says the same
     * @param Collection<int, Spell>        $undecidedSpells  Keyed by spell id: still doubled on an NPC after hiding those, and
     *                                                        not all of them set by an admin
     * @param array<int, array<int, int>>   $lastOfNpcIds     The NPCs that have the undecided spell and no other visible one
     *                                                        of the name, for the spells that have such NPCs
     * @param DuplicateSpellSuggestion|null $suggestion       Null when nothing is undecided
     */
    public function __construct(
        public string                    $name,
        public Collection                $spells,
        public array                     $npcIdsBySpellId,
        public array                     $keptIdByHiddenId,
        public Collection                $undecidedSpells,
        public array                     $lastOfNpcIds,
        public ?DuplicateSpellSuggestion $suggestion,
    ) {
    }

    public function isCandidate(): bool
    {
        return $this->undecidedSpells->isNotEmpty();
    }
}
