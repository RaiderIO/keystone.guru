<?php

namespace App\Service\CombatLog\DataExtractors\NpcWorth;

/**
 * One combat_log_npc_worth_observations row: one NPC id in one run.
 */
final readonly class NpcWorthObservationRow
{
    /**
     * @param int                     $runIndex the run's position in the file, from 0
     * @param list<int>|null          $affixIds
     * @param array<int, SpellCounts> $spells   spell id => counts
     */
    public function __construct(
        public int           $dungeonId,
        public int           $npcId,
        public int           $runIndex,
        public ?int          $keyLevel,
        public ?array        $affixIds,
        public int           $unitsSeen,
        public int           $unitsSummoned,
        public NpcUnitTotals $unitTotals,
        public int           $damageDone,
        public int           $playerDeaths,
        public array         $spells,
    ) {
    }

    public function toFacts(): NpcWorthObservation
    {
        $spells = [];
        foreach ($this->spells as $spellId => $spellCounts) {
            $spells[$spellId] = $spellCounts->jsonSerialize();
        }

        return new NpcWorthObservation(
            $this->affixIds,
            $this->damageDone,
            $this->unitTotals->damageTaken,
            $this->dungeonId,
            $this->unitTotals->engagedMs,
            $this->keyLevel,
            $this->unitTotals->killedDamageTaken,
            $this->unitTotals->killedMaxHp,
            $this->unitTotals->maxHp,
            $this->npcId,
            $this->playerDeaths,
            $this->runIndex,
            $spells,
            $this->unitTotals->engaged,
            $this->unitTotals->killed,
            $this->unitsSeen,
            $this->unitsSummoned,
        );
    }
}
