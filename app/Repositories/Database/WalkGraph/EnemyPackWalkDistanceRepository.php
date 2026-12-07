<?php

namespace App\Repositories\Database\WalkGraph;

use App\Models\WalkGraph\EnemyPackWalkDistance;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Database\Traits\StoresFloorWalkDistances;
use App\Repositories\Interfaces\WalkGraph\EnemyPackWalkDistanceRepositoryInterface;

class EnemyPackWalkDistanceRepository extends DatabaseRepository implements EnemyPackWalkDistanceRepositoryInterface
{
    use StoresFloorWalkDistances;

    public function __construct()
    {
        parent::__construct(EnemyPackWalkDistance::class);
    }
}
