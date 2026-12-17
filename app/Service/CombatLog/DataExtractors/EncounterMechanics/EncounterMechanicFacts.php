<?php

namespace App\Service\CombatLog\DataExtractors\EncounterMechanics;

/**
 * The EncounterMechanic facts of one combat log file: one row per boss encounter attempt that ended in the file, in
 * file order, before the file's identity (run key, path), the affix group and the timestamps are added.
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
     * @param array<string, mixed> $facts as the FactSet schema validated it
     */
    public static function fromArray(array $facts): self
    {
        return new self(array_values(array_map(EncounterObservationRow::fromArray(...), $facts['encounter_observations'])));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'encounter_observations' => array_map(static fn(EncounterObservationRow $observation) => $observation->toArray(), $this->observations),
            'extractor'              => self::EXTRACTOR,
        ];
    }
}
