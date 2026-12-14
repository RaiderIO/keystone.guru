<?php

namespace App\Console\Commands\Scheduler\Telemetry\Measurement;

use App\Models\Telemetry\TelemetryMetric;
use App\Service\Aws\AwsMetricsServiceInterface;
use App\Service\Telemetry\Dtos\TelemetryDataPoint;

class EcsWorkerCount extends Measurement
{
    /**
     * {@inheritDoc}
     */
    public function getDataPoints(): array
    {
        $result = [];
        foreach (app(AwsMetricsServiceInterface::class)->getEcsServiceTaskCounts() as $serviceTaskCount) {
            $result[] = new TelemetryDataPoint(
                TelemetryMetric::MEASUREMENT_ECS,
                'running_count',
                $serviceTaskCount->runningCount,
                $serviceTaskCount->serviceName,
            );
            $result[] = new TelemetryDataPoint(
                TelemetryMetric::MEASUREMENT_ECS,
                'desired_count',
                $serviceTaskCount->desiredCount,
                $serviceTaskCount->serviceName,
            );
        }

        return $result;
    }
}
