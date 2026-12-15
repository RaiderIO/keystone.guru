<?php

namespace App\Service\Npc\Dtos;

readonly class NpcWorthMetricBuildResult
{
    public function __construct(
        public int $dungeonId,
        public int $runCount,
        public int $rowCount,
    ) {
    }
}
