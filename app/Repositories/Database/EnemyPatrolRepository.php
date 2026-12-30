<?php

namespace App\Repositories\Database;

use App\Models\EnemyPatrol;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Interfaces\EnemyPatrolRepositoryInterface;
use Illuminate\Support\Collection;

class EnemyPatrolRepository extends DatabaseRepository implements EnemyPatrolRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(EnemyPatrol::class);
    }

    public function getWithPolylineByIds(Collection $enemyPatrolIds): Collection
    {
        return EnemyPatrol::query()
            ->with('polyline')
            ->whereIn('id', $enemyPatrolIds)
            ->get();
    }

    public function countByMappingVersion(MappingVersion $mappingVersion): int
    {
        return EnemyPatrol::query()->where('mapping_version_id', $mappingVersion->id)->count();
    }
}
