<?php

namespace App\Http\Resources\Telemetry;

use App\Service\Telemetry\Dtos\TelemetryLatestValue;
use App\Service\Telemetry\Dtos\TelemetrySeries;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One sampled gauge: its average and maximum per bucket, and its most recent value. A bucket without samples is
 * absent rather than zero.
 *
 * @property TelemetrySeries $resource
 */
class TelemetryGaugeResource extends JsonResource
{
    public function __construct(
        private readonly string                $measurement,
        TelemetrySeries                        $series,
        private readonly ?TelemetryLatestValue $latestValue,
    ) {
        parent::__construct($series);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $points = [];
        foreach ($this->resource->buckets as $index => $bucket) {
            $points[] = [
                'bucket'  => $bucket,
                'average' => round($this->resource->averages[$index], 2),
                'maximum' => round($this->resource->maximums[$index], 2),
            ];
        }

        return [
            'measurement' => $this->measurement,
            'name'        => $this->resource->name,
            'tag'         => $this->resource->tag,
            'latest'      => $this->latestValue === null ? null : [
                'value'       => round($this->latestValue->value, 2),
                'recorded_at' => $this->latestValue->recordedAt->toIso8601String(),
            ],
            'points' => $points,
        ];
    }
}
