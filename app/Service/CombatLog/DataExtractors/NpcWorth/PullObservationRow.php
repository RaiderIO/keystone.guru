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

    public function toFacts(): PullObservation
    {
        $npcs = [];
        foreach ($this->pull->npcs as $npcId => $pullNpcCounts) {
            $npcs[$npcId] = $pullNpcCounts->jsonSerialize();
        }

        return new PullObservation(
            $this->pull->affixIds,
            $this->pull->dungeonId,
            $this->pull->getDurationMs(),
            $this->pull->encounterId,
            $this->pull->keyLevel,
            $this->pull->killedMaxHp,
            $npcs,
            $this->partySpecIds,
            $this->pull->playerDeaths,
            $this->pullIndex,
            $this->runIndex,
        );
    }
}
