<?php

namespace App\Service\CombatLog\FactSet\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void extractFileSubprocessFailedFallingBack(string $combatLogFilePath, string $cause)
 * @method void extractFileBinaryMissingFallingBack(string $combatLogFilePath, string $cause)
 * @method void extractFileSchemaUnavailableFallingBack(string $combatLogFilePath, string $cause)
 */
#[LogEvent('extractFileSubprocessFailedFallingBack', Level::Warning)]
#[LogEvent('extractFileBinaryMissingFallingBack', Level::Error)]
#[LogEvent('extractFileSchemaUnavailableFallingBack', Level::Error)]
interface FactSetSubprocessDataExtractorLoggingInterface extends EventStructuredLoggingInterface
{
}
