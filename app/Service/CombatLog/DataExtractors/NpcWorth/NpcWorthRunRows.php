<?php

namespace App\Service\CombatLog\DataExtractors\NpcWorth;

/**
 * The rows one run writes.
 */
final readonly class NpcWorthRunRows
{
    /**
     * @param list<NpcWorthObservationRow> $npcRows
     * @param list<PullObservationRow>     $pullRows
     */
    public function __construct(
        public array $npcRows,
        public array $pullRows,
    ) {
    }
}
