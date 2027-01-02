<?php

namespace App\Service\Npc\Logging;

use App\Logging\StructuredLogging;

class NpcWorthMetricServiceLogging extends StructuredLogging implements NpcWorthMetricServiceLoggingInterface
{
    public function buildDungeonNoRuns(int $dungeonId): void
    {
        $this->debug(__METHOD__, get_defined_vars());
    }

    public function buildDungeonUnattributedRuns(int $dungeonId, int $runCount): void
    {
        $this->info(__METHOD__, get_defined_vars());
    }

    public function buildAllPruned(int $rowCount): void
    {
        $this->info(__METHOD__, get_defined_vars());
    }

    public function buildDungeonBuilt(int $dungeonId, int $runCount, int $rowCount): void
    {
        $this->info(__METHOD__, get_defined_vars());
    }
}
