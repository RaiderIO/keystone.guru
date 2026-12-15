<?php

namespace App\Service\CombatLog\FactSet\Logging;

use App\Logging\StructuredLogging;

class FactSetSubprocessDataExtractorLogging extends StructuredLogging implements FactSetSubprocessDataExtractorLoggingInterface
{
    public function extractFileSubprocessFailedFallingBack(string $combatLogFilePath, string $cause): void
    {
        $this->warning(__METHOD__, get_defined_vars());
    }

    public function extractFileBinaryMissingFallingBack(string $combatLogFilePath, string $cause): void
    {
        $this->error(__METHOD__, get_defined_vars());
    }

    public function extractFileSchemaUnavailableFallingBack(string $combatLogFilePath, string $cause): void
    {
        $this->error(__METHOD__, get_defined_vars());
    }
}
