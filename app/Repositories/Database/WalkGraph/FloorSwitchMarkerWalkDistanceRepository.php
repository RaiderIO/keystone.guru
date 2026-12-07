<?php

namespace App\Repositories\Database\WalkGraph;

use App\Models\WalkGraph\FloorSwitchMarkerWalkDistance;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Database\Traits\StoresFloorWalkDistances;
use App\Repositories\Interfaces\WalkGraph\FloorSwitchMarkerWalkDistanceRepositoryInterface;

class FloorSwitchMarkerWalkDistanceRepository extends DatabaseRepository implements FloorSwitchMarkerWalkDistanceRepositoryInterface
{
    use StoresFloorWalkDistances;

    public function __construct()
    {
        parent::__construct(FloorSwitchMarkerWalkDistance::class);
    }
}
