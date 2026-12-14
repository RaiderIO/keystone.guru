<?php

namespace App\Http\Requests\Api\V1\Telemetry;

use App\Models\Telemetry\TelemetryMetric;
use Illuminate\Validation\Rule;
use Override;

/**
 * The gauges `scheduler:telemetry` samples over a day range, optionally limited to one measurement.
 */
class APITelemetryGaugesRequest extends APITelemetryBucketedRangeRequest
{
    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'measurement' => ['nullable', 'string', Rule::in(TelemetryMetric::GAUGE_MEASUREMENTS)],
        ]);
    }

    /**
     * Null for every gauge measurement.
     */
    public function getMeasurement(): ?string
    {
        $measurement = $this->validated('measurement');

        return $measurement === null ? null : (string)$measurement;
    }
}
