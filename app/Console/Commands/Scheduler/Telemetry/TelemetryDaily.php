<?php

namespace App\Console\Commands\Scheduler\Telemetry;

use App\Console\Commands\Scheduler\SchedulerCommand;
use App\Console\Commands\Scheduler\Telemetry\Measurement\Measurement;
use App\Console\Commands\Scheduler\Telemetry\Measurement\UploadStorageSize;
use App\Service\Telemetry\TelemetryServiceInterface;

class TelemetryDaily extends SchedulerCommand
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'scheduler:telemetrydaily';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Samples the site gauges that change once a day into the telemetry metrics store';

    /** @var Measurement[] */
    private array $measurements;

    /**
     * Create a new command instance.
     */
    public function __construct()
    {
        parent::__construct();

        $this->measurements = [
            // S3 publishes its storage metrics once a day
            new UploadStorageSize(),
        ];
    }

    /**
     * Execute the console command.
     */
    public function handle(TelemetryServiceInterface $telemetryService): int
    {
        return $this->trackTime(function () use ($telemetryService) {
            $dataPoints = [];

            foreach ($this->measurements as $measurement) {
                $dataPoints = array_merge($dataPoints, $measurement->getDataPoints());
            }

            $telemetryService->recordDataPoints($dataPoints);

            return 0;
        });
    }
}
