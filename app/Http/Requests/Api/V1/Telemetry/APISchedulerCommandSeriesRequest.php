<?php

namespace App\Http\Requests\Api\V1\Telemetry;

use App\Models\Telemetry\TelemetryMetric;
use Illuminate\Validation\Rule;
use Override;

/**
 * One scheduled command's runs over a day range, bucketed per hour or per day.
 */
class APISchedulerCommandSeriesRequest extends APISchedulerCommandRunsRequest
{
    public const string BUCKET_HOUR = 'hour';
    public const string BUCKET_DAY  = 'day';

    private const array BUCKET_SIZE_MINUTES = [
        self::BUCKET_HOUR => 60,
        self::BUCKET_DAY  => 1440,
    ];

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
            'bucket' => ['nullable', Rule::in(array_keys(self::BUCKET_SIZE_MINUTES))],
        ]);
    }

    public function getCommand(): string
    {
        return (string)$this->validated('command');
    }

    public function getBucket(): string
    {
        return (string)($this->validated('bucket') ?? self::BUCKET_HOUR);
    }

    public function getBucketSizeMinutes(): int
    {
        return self::BUCKET_SIZE_MINUTES[$this->getBucket()];
    }
}
