<?php

namespace App\Service\Telemetry\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void recordDataPointsFailed(int $dataPointCount, string $exception)
 * @method void checkCommandRunDurationSlowRun(string $commandName, float $elapsedMs, float $medianMs, int $runs, float $factor)
 * @method void checkCommandRunDurationFailed(string $commandName, string $exception)
 */
#[LogEvent('recordDataPointsFailed', Level::Error)]
#[LogEvent('checkCommandRunDurationSlowRun', Level::Error)]
#[LogEvent('checkCommandRunDurationFailed', Level::Error)]
interface TelemetryServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
