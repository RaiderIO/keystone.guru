<?php

namespace App\Service\CombatLog\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void getMaxKeyLevelProbeFailed(int $seasonId, ?int $lastKnown, string $exceptionClass, string $message)
 * @method void getMaxKeyLevelProbed(int $seasonId, int $maxKeyLevel, int $cacheMinutes)
 */
#[LogEvent('getMaxKeyLevelProbeFailed', Level::Warning)]
#[LogEvent('getMaxKeyLevelProbed', Level::Debug)]
interface CombatLogPollingBandServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
