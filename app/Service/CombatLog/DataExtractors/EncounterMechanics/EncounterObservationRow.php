<?php

namespace App\Service\CombatLog\DataExtractors\EncounterMechanics;

/**
 * One boss encounter attempt that ended in a combat log file. `data` is the exact JSON string the row stores, so its
 * float formatting is part of the facts.
 */
final readonly class EncounterObservationRow
{
    /**
     * @param list<int>|null $affixIds
     */
    public function __construct(
        public ?array $affixIds,
        public string $data,
        public int    $dungeonId,
        public int    $durationMs,
        public int    $encounterId,
        public ?int   $keyLevel,
        public bool   $success,
    ) {
    }

    /**
     * @param array<string, mixed> $row as the FactSet schema validated it
     */
    public static function fromArray(array $row): self
    {
        return new self($row['affix_ids'], $row['data'], $row['dungeon_id'], $row['duration_ms'], $row['encounter_id'], $row['key_level'], $row['success']);
    }

    /**
     * @return array<string, mixed> in key order
     */
    public function toArray(): array
    {
        return [
            'affix_ids'    => $this->affixIds,
            'data'         => $this->data,
            'dungeon_id'   => $this->dungeonId,
            'duration_ms'  => $this->durationMs,
            'encounter_id' => $this->encounterId,
            'key_level'    => $this->keyLevel,
            'success'      => $this->success,
        ];
    }
}
