<?php

namespace App\Service\CombatLog\FactSet\Logging;

interface FactSetSubprocessDataExtractorLoggingInterface
{
    public function extractFileSubprocessFailedFallingBack(string $combatLogFilePath, string $cause): void;
}
