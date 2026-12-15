<?php

namespace App\Service\CombatLog\FactSet;

use App\Models\CombatLog\CombatLogEncounterObservation;
use Illuminate\Support\Facades\DB;
use JsonException;

/**
 * Persists every section of a combat log file's FactSet. A failure here retries the whole file, so the sections whose
 * writes skip what an earlier attempt stored (NpcWorth's insertOrIgnore) go first, and the plain inserts of
 * EncounterMechanic and WalkGraph, which would store a retried file twice, go last, in one transaction on the
 * combatlog connection both tables live on. The sections share no rows, so the
 * order only matters to a retry: the per-line extractors of
 * {@see \App\Service\CombatLog\DataExtractors\DataExtractorFactory} persist WalkGraph, EncounterMechanic, NpcWorth.
 */
class FactSetApplier
{
    public function __construct(
        private readonly WalkGraphFactsPersister         $walkGraphFactsPersister,
        private readonly EncounterMechanicFactsPersister $encounterMechanicFactsPersister,
        private readonly NpcWorthFactsPersister          $npcWorthFactsPersister,
    ) {
    }

    /**
     * @param callable(int, list<int>|null): ?int $resolveAffixGroupId dungeon id and affix ids => affix group id
     *
     * @throws JsonException
     */
    public function apply(FactSet $factSet, string $combatLogFilePath, callable $resolveAffixGroupId): void
    {
        $this->npcWorthFactsPersister->persist($factSet->npcWorth, $combatLogFilePath, $resolveAffixGroupId);
        DB::connection((new CombatLogEncounterObservation())->getConnectionName())->transaction(function () use ($factSet, $combatLogFilePath, $resolveAffixGroupId): void {
            $this->encounterMechanicFactsPersister->persist($factSet->encounterMechanic, $combatLogFilePath, $resolveAffixGroupId);
            $this->walkGraphFactsPersister->persist($factSet->walkGraph, $combatLogFilePath);
        });
    }
}
