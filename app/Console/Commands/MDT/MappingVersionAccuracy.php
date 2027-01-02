<?php

namespace App\Console\Commands\MDT;

use App\Models\Floor\FloorUnion;
use App\Repositories\Interfaces\Floor\FloorRepositoryInterface;
use App\Repositories\Interfaces\Mapping\MappingVersionRepositoryInterface;
use App\Service\MDT\MDTMappingVersionServiceInterface;
use Illuminate\Console\Command;

class MappingVersionAccuracy extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mdt:accuracy {mappingVersionId} {--jitter=}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Get the accuracy of a mapping version compared to MDT';

    /**
     * Execute the console command.
     */
    public function handle(
        MDTMappingVersionServiceInterface $mdtMappingVersionService,
        MappingVersionRepositoryInterface $mappingVersionRepository,
        FloorRepositoryInterface          $floorRepository,
    ): void {
        $mappingVersionId = $this->argument('mappingVersionId');
        $jitter           = $this->option('jitter');

        $mappingVersion = $mappingVersionRepository->find((int)$mappingVersionId);
        if (!$mappingVersion) {
            $this->error('Mapping version not found');

            return;
        }

        if ($jitter) {
            $floor = $floorRepository->findOrFail((int)$jitter);
            /** @var FloorUnion $floorUnion */
            $floorUnion = $mappingVersion->getFloorUnionsForFloor($floor)->first();
            $step       = 0.1;
            $count      = 20;
            $size       = $floorUnion->size - (($count / 2) * $step);
            for ($i = 0; $i < $count; $i++) {
                $size += $step;
                $accuracyOfFloor = $mdtMappingVersionService->getFloorAccuracy($mappingVersion, $floor, $size);

                $this->info(
                    sprintf(
                        'Floor %d: %f%% (%f, %d, %s)',
                        $floor->index,
                        $accuracyOfFloor,
                        $size,
                        $floor->id,
                        __($floor->name),
                    ),
                );
            }
        } else {
            $accuracyByFloor = $mdtMappingVersionService->getMappingVersionAccuracy($mappingVersion);
            foreach ($accuracyByFloor ?? [] as $floorId => $accuracy) {
                $floor = $floorRepository->findOrFail($floorId);

                $this->info(
                    sprintf(
                        'Floor %d: %f%% (%d, %s)',
                        $floor->index,
                        $accuracy,
                        $floor->id,
                        __($floor->name),
                    ),
                );
            }
        }
    }
}
