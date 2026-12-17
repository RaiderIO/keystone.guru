<?php

namespace App\Service\Npc\Logging;

interface NpcWorthMetricServiceLoggingInterface
{
    public function buildDungeonNoRuns(int $dungeonId): void;

    public function buildDungeonUnattributedRuns(int $dungeonId, int $runCount): void;

    public function buildAllPruned(int $rowCount): void;

    public function buildDungeonBuilt(int $dungeonId, int $runCount, int $rowCount): void;
}
