<?php

namespace App\Service\Spell;

use App\Logic\Spell\DuplicateSpells\DuplicateSpellGroup;
use App\Logic\Spell\DuplicateSpells\MissingSpell;
use App\Models\Spell\Spell;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

interface DuplicateSpellServiceInterface
{
    /**
     * Every group of visible same-name spells that some NPC has more than one of, ordered by name.
     *
     * @return Collection<int, DuplicateSpellGroup>
     */
    public function getGroups(): Collection;

    /**
     * The spells npc:hideduplicatespells hid that are now the only ones of their name some NPC has.
     *
     * @return Collection<int, MissingSpell> Keyed by spell id
     */
    public function getMissing(): Collection;

    /**
     * Hides the spells the groups can do without, for every NPC.
     *
     * @param  Collection<int, DuplicateSpellGroup> $groups
     * @return int                                  The number of spells hidden
     */
    public function hideDuplicates(Collection $groups): int;

    /**
     * The one visible spell of the same name on the NPCs that have the hidden spell; null when there is none, or more
     * than one.
     */
    public function getSpellShownInstead(Spell $hiddenSpell): ?Spell;

    /**
     * The NPCs that would have no visible spell of a name any more, once these spells are shown and hidden.
     *
     * @param  Collection<int, int> $shownSpellIds
     * @param  Collection<int, int> $hiddenSpellIds
     * @return array<int, int>
     */
    public function getNpcIdsLeftWithout(Collection $shownSpellIds, Collection $hiddenSpellIds): array;

    /**
     * Shows and hides spells for every NPC as an admin chose, which nothing else changes afterwards.
     *
     * @param  Collection<int, int> $shownSpellIds
     * @param  Collection<int, int> $hiddenSpellIds
     * @throws ValidationException  When an NPC would have no visible spell of a name any more
     */
    public function saveChoice(Collection $shownSpellIds, Collection $hiddenSpellIds): void;

    /**
     * How many groups and missing spells wait for an admin. Cached, since every page an admin opens shows it.
     */
    public function getCandidateCount(): int;

    /**
     * Makes the next {@see self::getCandidateCount()} count again.
     */
    public function forgetCandidateCount(): void;
}
