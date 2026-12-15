<?php

namespace App\Service\CombatLog\DataExtractors\EncounterMechanics;

use UnexpectedValueException;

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
     * @param array<mixed> $facts
     *
     * @throws UnexpectedValueException when it is not EncounterMechanic facts
     */
    public static function fromArray(array $facts): self
    {
        $observations = $facts['encounter_observations'] ?? null;
        if (($facts['extractor'] ?? null) !== self::EXTRACTOR || !is_array($observations) || !array_is_list($observations)) {
            throw new UnexpectedValueException(sprintf('Not %s facts', self::EXTRACTOR));
        }

        $result = [];
        foreach ($observations as $index => $observation) {
            $affixIds = is_array($observation) ? ($observation['affix_ids'] ?? null) : null;
            if (!is_array($observation) ||
                !is_int($observation['dungeon_id'] ?? null) ||
                !is_int($observation['encounter_id'] ?? null) ||
                !is_int($observation['duration_ms'] ?? null) ||
                !is_bool($observation['success'] ?? null) ||
                !is_string($observation['data'] ?? null) ||
                !array_key_exists('key_level', $observation) ||
                !($observation['key_level'] === null || is_int($observation['key_level'])) ||
                !array_key_exists('affix_ids', $observation) ||
                !($affixIds === null || (is_array($affixIds) && array_is_list($affixIds) && array_all($affixIds, static fn(mixed $affixId) => is_int($affixId))))) {
                throw new UnexpectedValueException(sprintf('encounter_observations row %d is malformed', $index));
            }

            $result[] = [
                'affix_ids'    => $affixIds,
                'data'         => $observation['data'],
                'dungeon_id'   => $observation['dungeon_id'],
                'duration_ms'  => $observation['duration_ms'],
                'encounter_id' => $observation['encounter_id'],
                'key_level'    => $observation['key_level'],
                'success'      => $observation['success'],
            ];
        }

        return new self($result);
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
