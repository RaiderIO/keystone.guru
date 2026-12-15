<?php

namespace App\Service\Npc\Logging;

use App\Logging\StructuredLogging;
use Throwable;

class NpcWorthScoreServiceLogging extends StructuredLogging implements NpcWorthScoreServiceLoggingInterface
{
    public function getMapContextScoresFailed(int $dungeonId, int $mappingVersionId, Throwable $e): void
    {
        $this->warning(__METHOD__, get_defined_vars());
    }
}
