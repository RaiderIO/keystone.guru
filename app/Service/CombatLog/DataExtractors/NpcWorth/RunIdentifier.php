<?php

namespace App\Service\CombatLog\DataExtractors\NpcWorth;

/**
 * Which run of which combat log file a set of observation rows belongs to.
 */
final readonly class RunIdentifier
{
    /**
     * @param int $runIndex the run's position in the file, from 0
     */
    public function __construct(
        public string $runKey,
        public string $combatLogPath,
        public int    $runIndex,
    ) {
    }
}
