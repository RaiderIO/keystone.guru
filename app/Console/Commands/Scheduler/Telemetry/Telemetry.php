<?php

namespace App\Console\Commands\Scheduler\Telemetry;

use App\Console\Commands\Scheduler\SchedulerCommand;
use App\Console\Commands\Scheduler\Telemetry\Measurement\DungeonRouteCount;
use App\Console\Commands\Scheduler\Telemetry\Measurement\EcsWorkerCount;
use App\Console\Commands\Scheduler\Telemetry\Measurement\Measurement;
use App\Console\Commands\Scheduler\Telemetry\Measurement\MySqlStats;
use App\Console\Commands\Scheduler\Telemetry\Measurement\QueueSize;
use App\Console\Commands\Scheduler\Telemetry\Measurement\RedisSize;
use App\Console\Commands\Scheduler\Telemetry\Measurement\TeamCount;
use App\Console\Commands\Scheduler\Telemetry\Measurement\UserCount;
use App\Service\Telemetry\TelemetryServiceInterface;

class Telemetry extends SchedulerCommand
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'scheduler:telemetry';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Samples site gauges into the telemetry metrics store';

    /**
     * Execute the console command.
     */
    public function handle(
        TelemetryServiceInterface $telemetryService,
        UserCount                 $userCount,
        TeamCount                 $teamCount,
        DungeonRouteCount         $dungeonRouteCount,
    ): int {
        /** @var Measurement[] $measurements */
        $measurements = [
            // Site stats
            $userCount,
            $teamCount,
            $dungeonRouteCount,
            new QueueSize(),

            // MySql
            new MySqlStats(),

            // Redis
            new RedisSize(),

            // AWS
            new EcsWorkerCount(),
        ];

        return $this->trackTime(function () use ($telemetryService, $measurements) {
            $dataPoints = [];

            foreach ($measurements as $measurement) {
                $dataPoints = array_merge($dataPoints, $measurement->getDataPoints());
            }

            $telemetryService->recordDataPoints($dataPoints);

            return 0;
        });
    }
}
