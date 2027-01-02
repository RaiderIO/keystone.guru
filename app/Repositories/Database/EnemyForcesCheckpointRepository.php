<?php

namespace App\Repositories\Database;

use App\Models\EnemyForcesCheckpoint;
use App\Repositories\Interfaces\EnemyForcesCheckpointRepositoryInterface;
use Illuminate\Support\Collection;

class EnemyForcesCheckpointRepository extends DatabaseRepository implements EnemyForcesCheckpointRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(EnemyForcesCheckpoint::class);
    }

    public function deleteByIds(Collection $enemyForcesCheckpointIds): int
    {
        return EnemyForcesCheckpoint::query()
            ->whereIn('id', $enemyForcesCheckpointIds)
            ->delete();
    }
}
