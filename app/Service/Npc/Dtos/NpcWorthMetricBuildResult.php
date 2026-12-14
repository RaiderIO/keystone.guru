<?php

namespace App\Service\Npc\Dtos;

readonly class NpcWorthMetricBuildResult
{
    /**
     * @param int|null $rowCount the rows written, or null when the dungeon had no runs in any bracket and kept its rows
     */
    public function __construct(
        public int  $dungeonId,
        public int  $runCount,
        public ?int $rowCount,
    ) {
    }
}
