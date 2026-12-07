<?php

namespace App\Repositories\Database\WalkGraph;

use App\Models\WalkGraph\EnemyPackFloorSwitchWalkDistance;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Database\Traits\StoresFloorWalkDistances;
use App\Repositories\Interfaces\WalkGraph\EnemyPackFloorSwitchWalkDistanceRepositoryInterface;

class EnemyPackFloorSwitchWalkDistanceRepository extends DatabaseRepository implements EnemyPackFloorSwitchWalkDistanceRepositoryInterface
{
    use StoresFloorWalkDistances;

    public function __construct()
    {
        parent::__construct(EnemyPackFloorSwitchWalkDistance::class);
    }
}
