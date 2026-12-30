<?php

namespace App\Console\Commands\Scheduler\Telemetry\Measurement;

use App\Models\Telemetry\TelemetryMetric;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\PublishedStateRepositoryInterface;
use App\Service\Telemetry\Dtos\TelemetryDataPoint;

class DungeonRouteCount extends Measurement
{
    public function __construct(
        private readonly DungeonRouteRepositoryInterface   $dungeonRouteRepository,
        private readonly PublishedStateRepositoryInterface $publishedStateRepository,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function getDataPoints(): array
    {
        $publishedStates = $this->publishedStateRepository->all();

        $result = [
            new TelemetryDataPoint(TelemetryMetric::MEASUREMENT_DUNGEON_ROUTE_COUNT, 'all', $this->dungeonRouteRepository->countAll()),
            new TelemetryDataPoint(TelemetryMetric::MEASUREMENT_DUNGEON_ROUTE_COUNT, 'temporary', $this->dungeonRouteRepository->countWithoutAuthor()),
        ];

        // Get a count of routes by published state
        foreach ($publishedStates as $publishedState) {
            $result[] = new TelemetryDataPoint(
                TelemetryMetric::MEASUREMENT_DUNGEON_ROUTE_COUNT,
                sprintf('published_%s', $publishedState->key),
                $this->dungeonRouteRepository->countWithAuthorByPublishedState($publishedState->id),
            );
        }

        return $result;
    }
}
