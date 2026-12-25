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
     * @param bool                                             $isOnlyOneListedByMdt MDT lists the kept spell and none of the others
     */
    public function __construct(
        public int   $keptSpellId,
        public array $differencesBySpellId,
        public bool  $isOnlyOneListedByMdt,
    ) {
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
