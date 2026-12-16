<?php

namespace App\Service\CombatLog\Splitters\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void generateTargetCombatLogFileNameAttempt(string $saveFilePath)
 */
#[LogEvent('generateTargetCombatLogFileNameAttempt', Level::Debug)]
interface CombatLogSplitterLoggingInterface extends EventStructuredLoggingInterface
{
}
