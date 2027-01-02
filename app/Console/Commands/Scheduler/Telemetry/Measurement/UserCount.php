<?php

namespace App\Console\Commands\Scheduler\Telemetry\Measurement;

use App\Models\Telemetry\TelemetryMetric;
use App\Repositories\Interfaces\UserRepositoryInterface;
use App\Service\Telemetry\Dtos\TelemetryDataPoint;

class UserCount extends Measurement
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function getDataPoints(): array
    {
        return [
            new TelemetryDataPoint(TelemetryMetric::MEASUREMENT_USER_COUNT, 'all', $this->userRepository->countAll()),
            new TelemetryDataPoint(TelemetryMetric::MEASUREMENT_USER_COUNT, 'keystoneguru', $this->userRepository->countWithoutOauthId()),
            new TelemetryDataPoint(TelemetryMetric::MEASUREMENT_USER_COUNT, 'discord', $this->userRepository->countByOauthProvider('discord')),
            new TelemetryDataPoint(TelemetryMetric::MEASUREMENT_USER_COUNT, 'google', $this->userRepository->countByOauthProvider('google')),
            new TelemetryDataPoint(TelemetryMetric::MEASUREMENT_USER_COUNT, 'battlenet', $this->userRepository->countByOauthProvider('battlenet')),
        ];
    }
}
