<?php

namespace App\Repositories\Database;

use App\Models\EnemyPack;
use App\Repositories\Interfaces\EnemyPackRepositoryInterface;
use Illuminate\Support\Collection;

class EnemyPackRepository extends DatabaseRepository implements EnemyPackRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(EnemyPack::class);
    }

    public function getWithEnemyLocationsOnFloor(int $mappingVersionId, int $floorId): Collection
    {
        return EnemyPack::query()
            ->with('enemies:id,enemy_pack_id,floor_id,lat,lng')
            ->where('mapping_version_id', $mappingVersionId)
            ->where('floor_id', $floorId)
            ->get(['id', 'floor_id']);
    }

    public function getByIdsWithFloor(Collection $enemyPackIds): Collection
    {
        return EnemyPack::query()
            ->with('floor')
            ->whereIn('id', $enemyPackIds)
            ->get();
    }
}
