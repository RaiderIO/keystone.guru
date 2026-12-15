<?php

namespace App\Service\CombatLog\FactSet;

use App\Repositories\Interfaces\CombatLog\CombatLogEncounterObservationRepositoryInterface;
use App\Service\CombatLog\DataExtractors\EncounterMechanics\EncounterMechanicFacts;
use App\Service\CombatLog\DataExtractors\WalkGraphDataExtractor;
use Illuminate\Support\Carbon;

/**
 * Writes the EncounterMechanic facts of one combat log file to combat_log_encounter_observations, under the file's run
 * key.
 */
class EncounterMechanicFactsPersister
{
    public function __construct(
        private readonly CombatLogEncounterObservationRepositoryInterface $combatLogEncounterObservationRepository,
    ) {
    }

    /**
     * @param callable(int, list<int>|null): ?int $resolveAffixGroupId dungeon id and affix ids => affix group id
     */
    public function persist(EncounterMechanicFacts $facts, string $combatLogFilePath, callable $resolveAffixGroupId): void
    {
        $now     = Carbon::now();
        $runKey  = WalkGraphDataExtractor::getRunKey($combatLogFilePath);
        $records = [];
        foreach ($facts->observations as $observation) {
            $records[] = [
                'dungeon_id'      => $observation['dungeon_id'],
                'encounter_id'    => $observation['encounter_id'],
                'run_key'         => $runKey,
                'combat_log_path' => $combatLogFilePath,
                'key_level'       => $observation['key_level'],
                'affix_group_id'  => $resolveAffixGroupId($observation['dungeon_id'], $observation['affix_ids']),
                'success'         => $observation['success'],
                'duration_ms'     => $observation['duration_ms'],
                'data'            => $observation['data'],
                'created_at'      => $now,
                'updated_at'      => $now,
            ];
        }

        if ($records !== []) {
            $this->combatLogEncounterObservationRepository->insert($records);
        }
    }
}
