<?php

namespace App\Logic\Spell\DuplicateSpells;

/**
 * Which of the undecided spells of a group is the best one to keep, for an admin to agree with or not.
 */
readonly class DuplicateSpellSuggestion
{
    /**
     * @param array<int, array<int, DuplicateSpellDifference>> $differencesBySpellId What the other undecided spells say and the
     *                                                                               kept one does not, keyed by spell id
     * @param array<int, int>                                  $mdtSpellIds          The undecided spells MDT lists
     */
    public function __construct(
        public int   $keptSpellId,
        public array $differencesBySpellId,
        public array $mdtSpellIds,
    ) {
    }

    public function isOnlyOneListedByMdt(): bool
    {
        return $this->mdtSpellIds === [$this->keptSpellId];
    }

    /**
     * Whether MDT lists one of the others and not the kept one: players may know the ability by that other spell.
     */
    public function isMissingFromMdt(): bool
    {
        return $this->mdtSpellIds !== [] && !in_array($this->keptSpellId, $this->mdtSpellIds, true);
    }

    /**
     * Whether the other spells add nothing but what combat logs showed about them.
     */
    public function differsInCombatLogFlagsOnly(): bool
    {
        foreach ($this->differencesBySpellId as $differences) {
            foreach ($differences as $difference) {
                if (!$difference->isCombatLogFlag()) {
                    return false;
                }
            }
        }

        return true;
    }
}
