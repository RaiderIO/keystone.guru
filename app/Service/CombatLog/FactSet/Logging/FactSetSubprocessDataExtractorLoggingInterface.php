<?php

namespace App\Service\CombatLog\FactSet\Logging;

interface FactSetSubprocessDataExtractorLoggingInterface
{
    public function extractFileSubprocessFailedFallingBack(string $combatLogFilePath, string $cause): void;

    public function extractFileBinaryMissingFallingBack(string $combatLogFilePath, string $cause): void;

    public function extractFileSchemaUnavailableFallingBack(string $combatLogFilePath, string $cause): void;
}
