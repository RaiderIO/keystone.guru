<?php

namespace App\Http\Resources\Telemetry;

use App\Service\Telemetry\Dtos\SchedulerCommandRunSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property SchedulerCommandRunSummary $resource
 */
class SchedulerCommandRunSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'command'      => $this->resource->name,
            'runs'         => $this->resource->runs,
            'failed_runs'  => $this->resource->failedRuns,
            'total_ms'     => round($this->resource->totalMs, 2),
            'average_ms'   => round($this->resource->averageMs, 2),
            'minimum_ms'   => round($this->resource->minimumMs, 2),
            'maximum_ms'   => round($this->resource->maximumMs, 2),
            'first_run_at' => $this->resource->firstRunAt->toIso8601String(),
            'last_run_at'  => $this->resource->lastRunAt->toIso8601String(),
        ];
    }
}
