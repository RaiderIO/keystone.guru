<?php

namespace App\Console\Commands\Scheduler\Notification;

use App\Console\Commands\Scheduler\SchedulerCommand;
use App\Service\Notification\MappingVersion\MappingVersionNotificationScanServiceInterface;
use Illuminate\Support\Carbon;

class ScanNewMappingVersions extends SchedulerCommand
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'notification:scannewmappingversions';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Notifies route owners of mapping updates and everyone of new dungeons, for mapping versions that arrived since the last scan.';

    public function handle(
        MappingVersionNotificationScanServiceInterface $mappingVersionNotificationScanService,
    ): int {
        return $this->trackTime(function () use ($mappingVersionNotificationScanService) {
            $result = $mappingVersionNotificationScanService->scan(Carbon::now());

            $this->info(sprintf(
                'Mapping version scan: %s; mapping updates for %d dungeon(s), %d new dungeon(s) announced',
                $result->status->value,
                count($result->upgradableDungeonIds),
                count($result->newDungeonIds),
            ));
        });
    }
}
