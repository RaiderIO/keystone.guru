<?php

namespace App\Http\Resources\Queue;

use App\Service\Queue\Dtos\FailedJobSummary;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property FailedJobSummary $resource
 */
class FailedJobSummaryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'job_class'                 => $this->resource->jobClass,
            'queue'                     => $this->resource->queue,
            'failures'                  => $this->resource->failures,
            'first_failed_at'           => $this->resource->firstFailedAt->toIso8601String(),
            'last_failed_at'            => $this->resource->lastFailedAt->toIso8601String(),
            'latest_exception_class'    => $this->resource->latestExceptionClass,
            'latest_exception_location' => $this->resource->latestExceptionLocation,
        ];
    }
}
