<?php

namespace App\Service\Npc\Logging;

use Throwable;

interface NpcWorthScoreServiceLoggingInterface
{
    public function getMapContextScoresFailed(int $dungeonId, int $mappingVersionId, Throwable $e): void;
}
