<?php

namespace App\Service\CombatLog\DataExtractors\NpcWorth;

use JsonException;

/**
 * One combat_log_npc_worth_observations row: one NPC id in one run.
 */
final readonly class NpcWorthObservationRow
{
    /**
     * @param array<int, SpellCounts> $spells spell id => counts
     */
    public function __construct(
        public int           $dungeonId,
        public int           $npcId,
        public RunIdentifier $run,
        public ?int          $keyLevel,
        public ?int          $affixGroupId,
        public int           $unitsSeen,
        public int           $unitsSummoned,
        public NpcUnitTotals $unitTotals,
        public int           $damageDone,
        public int           $playerDeaths,
        public array         $spells,
    ) {
    }

    /**
     * @return array<string, mixed>
     *
     * @throws JsonException
     */
    public function toDatabaseRow(): array
    {
        return [
            'dungeon_id'          => $this->dungeonId,
            'npc_id'              => $this->npcId,
            'run_key'             => $this->run->runKey,
            'combat_log_path'     => $this->run->combatLogPath,
            'run_index'           => $this->run->runIndex,
            'key_level'           => $this->keyLevel,
            'affix_group_id'      => $this->affixGroupId,
            'units_seen'          => $this->unitsSeen,
            'units_summoned'      => $this->unitsSummoned,
            'units_engaged'       => $this->unitTotals->engaged,
            'units_killed'        => $this->unitTotals->killed,
            'max_hp'              => $this->unitTotals->maxHp,
            'killed_max_hp'       => $this->unitTotals->killedMaxHp,
            'engaged_ms'          => $this->unitTotals->engagedMs,
            'damage_taken'        => $this->unitTotals->damageTaken,
            'killed_damage_taken' => $this->unitTotals->killedDamageTaken,
            'damage_done'         => $this->damageDone,
            'player_deaths'       => $this->playerDeaths,
            'spells'              => json_encode((object)$this->spells, JSON_THROW_ON_ERROR),
        ];
    }
}
