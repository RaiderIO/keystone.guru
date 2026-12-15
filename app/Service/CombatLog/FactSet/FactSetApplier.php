<?php

namespace App\Service\CombatLog\FactSet;

use JsonException;

/**
 * Persists every section of a combat log file's FactSet, in the order the per-line extractors of
 * {@see \App\Service\CombatLog\DataExtractors\DataExtractorFactory} persist them: WalkGraph, then NpcWorth.
 */
class FactSetApplier
{
    public function __construct(
        private readonly WalkGraphFactsPersister $walkGraphFactsPersister,
        private readonly NpcWorthFactsPersister  $npcWorthFactsPersister,
    ) {
    }

    /**
     * @param callable(int, list<int>|null): ?int $resolveAffixGroupId dungeon id and affix ids => affix group id
     *
     * @throws JsonException
     */
    public function apply(FactSet $factSet, string $combatLogFilePath, callable $resolveAffixGroupId): void
    {
        $this->walkGraphFactsPersister->persist($factSet->walkGraph, $combatLogFilePath);
        $this->npcWorthFactsPersister->persist($factSet->npcWorth, $combatLogFilePath, $resolveAffixGroupId);
    }
}
