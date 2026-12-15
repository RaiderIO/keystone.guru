<?php

namespace App\Service\CombatLog\DataExtractors\EncounterMechanics;

/**
 * The EncounterMechanic facts of one combat log file: one row per boss encounter attempt that ended in the file, in
 * file order, before the file's identity (run key, path), the affix group and the timestamps are added. `data` is the
 * exact JSON string the row stores, so its float formatting is part of the facts.
 *
 * @phpstan-type EncounterObservationRow array{
 *     affix_ids: list<int>|null,
 *     data: string,
 *     dungeon_id: int,
 *     duration_ms: int,
 *     encounter_id: int,
 *     key_level: int|null,
 *     success: bool,
 * }
 * @phpstan-type EncounterMechanicFactsArray array{encounter_observations: list<EncounterObservationRow>, extractor: string}
 */
final readonly class EncounterMechanicFacts
{
    public const string EXTRACTOR = 'encountermechanic';

    /**
     * @param list<EncounterObservationRow> $observations
     */
    public function __construct(public array $observations)
    {
    }

    /**
     * @param EncounterMechanicFactsArray $facts as the FactSet schema validated it
     */
    public static function fromArray(array $facts): self
    {
        return new self(array_map(static fn(array $observation) => [
            'affix_ids'    => $observation['affix_ids'],
            'data'         => $observation['data'],
            'dungeon_id'   => $observation['dungeon_id'],
            'duration_ms'  => $observation['duration_ms'],
            'encounter_id' => $observation['encounter_id'],
            'key_level'    => $observation['key_level'],
            'success'      => $observation['success'],
        ], $facts['encounter_observations']));
    }

    /**
     * @return array{extractor: string, encounter_observations: list<EncounterObservationRow>}
     */
    public function toArray(): array
    {
        return [
            'encounter_observations' => array_map(static fn(array $observation) => [
                'affix_ids'    => $observation['affix_ids'],
                'data'         => $observation['data'],
                'dungeon_id'   => $observation['dungeon_id'],
                'duration_ms'  => $observation['duration_ms'],
                'encounter_id' => $observation['encounter_id'],
                'key_level'    => $observation['key_level'],
                'success'      => $observation['success'],
            ], $this->observations),
            'extractor' => self::EXTRACTOR,
        ];
    }
}
