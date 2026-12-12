<?php

namespace App\Http\Resources\Telemetry;

use App\Service\Telemetry\Dtos\TelemetrySeries;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One scheduled command's run durations per bucket. A bucket without runs is absent rather than zero.
 *
 * @property TelemetrySeries|null $resource Null when the command did not run in range
 */
class SchedulerCommandSeriesResource extends JsonResource
{
    /**
     * @param array<int, string> $failureBuckets
     */
    public function __construct(
        ?TelemetrySeries       $series,
        private readonly array $failureBuckets,
    ) {
        parent::__construct($series);
    }

    /**
     * @return array<int, array{bucket: string, average_ms: float, maximum_ms: float, has_failure: bool}>
     */
    public function toArray(Request $request): array
    {
        if ($this->resource === null) {
            return [];
        }

        $failureBuckets = array_flip($this->failureBuckets);

        $points = [];
        foreach ($this->resource->buckets as $index => $bucket) {
            $points[] = [
                'bucket'      => $bucket,
                'average_ms'  => round($this->resource->averages[$index], 2),
                'maximum_ms'  => round($this->resource->maximums[$index], 2),
                'has_failure' => isset($failureBuckets[$bucket]),
            ];
        }

        return $points;
    }
}
