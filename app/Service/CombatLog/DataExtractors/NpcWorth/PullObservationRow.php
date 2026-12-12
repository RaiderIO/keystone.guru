<?php

namespace App\Service\CombatLog\DataExtractors\NpcWorth;

use JsonException;

/**
 * One combat_log_pull_observations row: one pull in one run.
 */
final readonly class PullObservationRow
{
    /**
     * @param list<int> $partySpecIds sorted
     */
    public function __construct(
        public RunIdentifier $run,
        public int           $pullIndex,
        public Pull          $pull,
        public array         $partySpecIds,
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
            'dungeon_id'      => $this->pull->dungeonId,
            'run_key'         => $this->run->runKey,
            'combat_log_path' => $this->run->combatLogPath,
            'run_index'       => $this->run->runIndex,
            'pull_index'      => $this->pullIndex,
            'key_level'       => $this->pull->keyLevel,
            'affix_group_id'  => $this->pull->affixGroupId,
            'encounter_id'    => $this->pull->encounterId,
            'duration_ms'     => $this->pull->getDurationMs(),
            'npcs'            => json_encode((object)$this->pull->npcs, JSON_THROW_ON_ERROR),
            'killed_max_hp'   => $this->pull->killedMaxHp,
            'player_deaths'   => $this->pull->playerDeaths,
            'party_spec_ids'  => json_encode($this->partySpecIds, JSON_THROW_ON_ERROR),
        ];
    }
}
