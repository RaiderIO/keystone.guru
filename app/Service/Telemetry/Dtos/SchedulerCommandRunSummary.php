<?php

namespace App\Service\Telemetry\Dtos;

use Illuminate\Support\Carbon;

/**
 * The aggregated runs of one scheduled command over a time range, as recorded by `SchedulerCommand::trackTime()`.
 */
final readonly class SchedulerCommandRunSummary
{
    public function __construct(
        public string $name,
        public int    $runs,
        public int    $failedRuns,
        public float  $totalMs,
        public float  $averageMs,
        public float  $minimumMs,
        public float  $maximumMs,
        public Carbon $firstRunAt,
        public Carbon $lastRunAt,
    ) {
    }
}
