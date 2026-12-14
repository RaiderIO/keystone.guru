<?php

namespace App\Service\Telemetry\Logging;

interface TelemetryServiceLoggingInterface
{
    public function recordDataPointsFailed(int $dataPointCount, string $exception): void;

    public function checkCommandRunDurationSlowRun(string $commandName, float $elapsedMs, float $medianMs, int $runs, float $factor): void;

    public function checkCommandRunDurationFailed(string $commandName, string $exception): void;
}
