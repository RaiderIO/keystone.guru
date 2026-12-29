<?php

namespace App\Repositories\Interfaces\DungeonRoute;

use App\Repositories\BaseRepositoryInterface;

/**
 * A repository of a model whose rows each belong to one route.
 */
interface DungeonRouteChildRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * @return int The amount of rows that were deleted.
     */
    public function deleteByDungeonRouteId(int $dungeonRouteId): int;
}
