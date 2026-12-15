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

    /**
     * @return array<string, mixed> the row as a fact, see {@see NpcWorthFacts}
     */
    public function toFacts(): array
    {
        $spells = [];
        foreach ($this->spells as $spellId => $spellCounts) {
            $spells[$spellId] = $spellCounts->jsonSerialize();
        }

        return [
            'affix_ids'           => $this->affixIds,
            'damage_done'         => $this->damageDone,
            'damage_taken'        => $this->unitTotals->damageTaken,
            'dungeon_id'          => $this->dungeonId,
            'engaged_ms'          => $this->unitTotals->engagedMs,
            'key_level'           => $this->keyLevel,
            'killed_damage_taken' => $this->unitTotals->killedDamageTaken,
            'killed_max_hp'       => $this->unitTotals->killedMaxHp,
            'max_hp'              => $this->unitTotals->maxHp,
            'npc_id'              => $this->npcId,
            'player_deaths'       => $this->playerDeaths,
            'run_index'           => $this->runIndex,
            'spells'              => $spells,
            'units_engaged'       => $this->unitTotals->engaged,
            'units_killed'        => $this->unitTotals->killed,
            'units_seen'          => $this->unitsSeen,
            'units_summoned'      => $this->unitsSummoned,
        ];
    }
}
