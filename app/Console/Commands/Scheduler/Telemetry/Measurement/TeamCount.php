<?php

namespace App\Console\Commands\Scheduler\Telemetry\Measurement;

use App\Models\Telemetry\TelemetryMetric;
use App\Repositories\Interfaces\TeamRepositoryInterface;
use App\Service\Telemetry\Dtos\TelemetryDataPoint;

class TeamCount extends Measurement
{
    public function __construct(
        private readonly TeamRepositoryInterface $teamRepository,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function getDataPoints(): array
    {
        return [
            new TelemetryDataPoint(TelemetryMetric::MEASUREMENT_TEAM_COUNT, 'all', $this->teamRepository->countAll()),
        ];
    }
}
