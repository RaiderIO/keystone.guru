<?php

namespace App\Http\Requests\Api\V1\Telemetry;

use App\Models\Telemetry\TelemetryMetric;
use Illuminate\Validation\Rule;
use Override;

/**
 * One scheduled command's runs over a day range, bucketed per hour or per day.
 */
class APISchedulerCommandSeriesRequest extends APITelemetryBucketedRangeRequest
{
    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function rules(): array
    {
        return array_merge(parent::rules(), [
            'command' => [
                'required',
                'string',
                Rule::exists(TelemetryMetric::class, 'name')->where('measurement', TelemetryMetric::MEASUREMENT_SCHEDULER),
            ],
        ]);
    }

    public function getCommand(): string
    {
        return (string)$this->validated('command');
    }
}
