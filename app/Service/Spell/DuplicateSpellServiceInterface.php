<?php

namespace App\Service\Spell;

use App\Logic\Spell\DuplicateSpells\DuplicateSpellGroup;
use Illuminate\Support\Collection;

interface DuplicateSpellServiceInterface
{
    /**
     * Every group of visible same-name spells that some NPC has more than one of, ordered by name.
     *
     * @return Collection<int, DuplicateSpellGroup>
     */
    public function getGroups(): Collection;

    /**
     * Hides the spells the groups can do without, for every NPC.
     *
     * @param  Collection<int, DuplicateSpellGroup> $groups
     * @return int                                  The number of spells hidden
     */
    public function hideDuplicates(Collection $groups): int;

    /**
     * How many groups wait for an admin to choose. Cached, since every page an admin opens shows it.
     */
    public function getCandidateCount(): int;

    /**
     * Makes the next {@see self::getCandidateCount()} count again.
     */
    public function forgetCandidateCount(): void;
}
