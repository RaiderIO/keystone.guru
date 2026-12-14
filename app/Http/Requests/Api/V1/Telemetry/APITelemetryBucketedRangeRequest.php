<?php

namespace App\Http\Requests\Api\V1\Telemetry;

use App\Http\Requests\Api\V1\APIDayRangeRequest;
use Illuminate\Validation\Rule;
use Override;

/**
 * A day range over `telemetry_metrics`, bucketed per hour or per day.
 */
abstract class APITelemetryBucketedRangeRequest extends APIDayRangeRequest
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
            'bucket' => ['nullable', Rule::in(array_keys(self::BUCKET_SIZE_MINUTES))],
        ]);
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
