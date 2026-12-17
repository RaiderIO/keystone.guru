<?php

namespace App\Service\CombatLog\DataExtractors\NpcWorth;

/**
 * What one run of a combat log file observed of one pull, before the file's identity (run key, path), the affix group
 * and the timestamps are added.
 */
final readonly class PullObservation
{
    /**
     * @param list<int>|null                 $affixIds
     * @param array<int, array<string, int>> $npcs         NPC id => its counts, see {@see PullNpcCounts}
     * @param list<int>                      $partySpecIds
     */
    public function __construct(
        public ?array $affixIds,
        public int    $dungeonId,
        public int    $durationMs,
        public ?int   $encounterId,
        public ?int   $keyLevel,
        public int    $killedMaxHp,
        public array  $npcs,
        public array  $partySpecIds,
        public int    $playerDeaths,
        public int    $pullIndex,
        public int    $runIndex,
    ) {
    }

    /**
     * @param array<string, mixed> $row as the FactSet schema validated it
     */
    public static function fromArray(array $row): self
    {
        return new self(
            $row['affix_ids'],
            $row['dungeon_id'],
            $row['duration_ms'],
            $row['encounter_id'],
            $row['key_level'],
            $row['killed_max_hp'],
            $row['npcs'],
            $row['party_spec_ids'],
            $row['player_deaths'],
            $row['pull_index'],
            $row['run_index'],
        );
    }

    /**
     * @return array<string, mixed> in key order, `npcs` an object in key order
     */
    public function toArray(): array
    {
        return [
            'affix_ids'      => $this->affixIds,
            'dungeon_id'     => $this->dungeonId,
            'duration_ms'    => $this->durationMs,
            'encounter_id'   => $this->encounterId,
            'key_level'      => $this->keyLevel,
            'killed_max_hp'  => $this->killedMaxHp,
            'npcs'           => NpcWorthFacts::canonicalMap($this->npcs),
            'party_spec_ids' => $this->partySpecIds,
            'player_deaths'  => $this->playerDeaths,
            'pull_index'     => $this->pullIndex,
            'run_index'      => $this->runIndex,
        ];
    }
}
