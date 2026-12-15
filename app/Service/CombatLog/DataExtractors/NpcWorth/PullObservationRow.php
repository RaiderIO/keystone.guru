<?php

namespace App\Service\CombatLog\DataExtractors\NpcWorth;

/**
 * One combat_log_pull_observations row: one pull in one run.
 */
final readonly class PullObservationRow
{
    /**
     * @param int       $runIndex     the run's position in the file, from 0
     * @param list<int> $partySpecIds sorted
     */
    public function __construct(
        public int   $runIndex,
        public int   $pullIndex,
        public Pull  $pull,
        public array $partySpecIds,
    ) {
    }

    /**
     * @return array<string, mixed> the row as a fact, see {@see NpcWorthFacts}
     */
    public function toFacts(): array
    {
        $npcs = [];
        foreach ($this->pull->npcs as $npcId => $pullNpcCounts) {
            $npcs[$npcId] = $pullNpcCounts->jsonSerialize();
        }

        return [
            'affix_ids'      => $this->pull->affixIds,
            'dungeon_id'     => $this->pull->dungeonId,
            'duration_ms'    => $this->pull->getDurationMs(),
            'encounter_id'   => $this->pull->encounterId,
            'key_level'      => $this->pull->keyLevel,
            'killed_max_hp'  => $this->pull->killedMaxHp,
            'npcs'           => $npcs,
            'party_spec_ids' => $this->partySpecIds,
            'player_deaths'  => $this->pull->playerDeaths,
            'pull_index'     => $this->pullIndex,
            'run_index'      => $this->runIndex,
        ];
    }
}
