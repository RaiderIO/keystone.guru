<?php

namespace App\Service\CombatLog\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void reportSummaryHealthy(string $hour, int $dispatched, int $succeeded, int $failures, float $failureRate, array<string, int> $failuresByReason)
 * @method void reportSummaryDegraded(string $hour, int $dispatched, int $succeeded, int $failures, float $failureRate, array<string, int> $failuresByReason)
 * @method void reportTopBandIdle(string $hour, int $consecutiveIdlePolls, int $thresholdPolls)
 */
#[LogEvent('reportSummaryHealthy')]
#[LogEvent('reportSummaryDegraded', Level::Error)]
#[LogEvent('reportTopBandIdle', Level::Warning)]
interface CombatLogPollingHealthServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
