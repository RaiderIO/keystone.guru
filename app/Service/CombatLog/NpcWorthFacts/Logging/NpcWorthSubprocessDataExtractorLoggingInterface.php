<?php

namespace App\Service\CombatLog\NpcWorthFacts\Logging;

interface NpcWorthSubprocessDataExtractorLoggingInterface
{
    public function extractFileSubprocessFailedFallingBack(string $combatLogFilePath, string $cause): void;
}
