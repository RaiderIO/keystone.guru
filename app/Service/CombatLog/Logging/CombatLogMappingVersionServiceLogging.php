<?php

namespace App\Service\CombatLog\Logging;

use App\Logging\EventStructuredLogging;

class CombatLogMappingVersionServiceLogging extends EventStructuredLogging implements CombatLogMappingVersionServiceLoggingInterface
{
    public function createMappingVersionFromDungeonOrRaidStart(string $filePath): void
    {
        $this->start(__METHOD__, get_defined_vars(), false);
    }
}
