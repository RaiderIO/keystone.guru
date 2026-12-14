<?php

namespace App\Console\Commands\Scheduler\Telemetry\Measurement;

use App\Models\Telemetry\TelemetryMetric;
use App\Service\Aws\AwsMetricsServiceInterface;
use App\Service\Telemetry\Dtos\TelemetryDataPoint;

class UploadStorageSize extends Measurement
{
    /**
     * {@inheritDoc}
     */
    public function getDataPoints(): array
    {
        $storage = app(AwsMetricsServiceInterface::class)->getUserUploadsStorage();
        if ($storage === null) {
            return [];
        }

        $result = [];
        if ($storage->sizeBytes !== null) {
            $result[] = new TelemetryDataPoint(TelemetryMetric::MEASUREMENT_UPLOAD_STORAGE, 'size_bytes', $storage->sizeBytes);
        }

        if ($storage->objectCount !== null) {
            $result[] = new TelemetryDataPoint(TelemetryMetric::MEASUREMENT_UPLOAD_STORAGE, 'object_count', $storage->objectCount);
        }

        return $result;
    }
}
