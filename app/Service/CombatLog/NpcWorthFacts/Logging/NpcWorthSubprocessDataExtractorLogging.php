<?php

namespace App\Service\CombatLog\NpcWorthFacts\Logging;

use App\Logging\StructuredLogging;

class NpcWorthSubprocessDataExtractorLogging extends StructuredLogging implements NpcWorthSubprocessDataExtractorLoggingInterface
{
    public function extractFileSubprocessFailedFallingBack(string $combatLogFilePath, string $cause): void
    {
        $this->warning(__METHOD__, get_defined_vars());
    }
}
