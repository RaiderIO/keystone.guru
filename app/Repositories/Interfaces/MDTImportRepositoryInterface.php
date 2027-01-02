<?php

namespace App\Repositories\Interfaces;

use App\Models\MDTImport;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * @method MDTImport                  create(array<string, mixed> $attributes)
 * @method MDTImport|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method MDTImport                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method MDTImport                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                       save(MDTImport $model)
 * @method bool                       update(MDTImport $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                       delete(MDTImport $model)
 * @method Collection<int, MDTImport> all()
 * @method bool                       exists(array<int, string> $columns)
 */
interface MDTImportRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * A page of the imports that failed, newest first.
     *
     * @return LengthAwarePaginator<int, MDTImport>
     */
    public function paginateFailedNewestFirst(int $perPage): LengthAwarePaginator;

    public function deleteByDungeonRouteId(int $dungeonRouteId): int;

    /**
     * Makes the imports of one route those of another.
     *
     * @return int The amount of imports that got the new route.
     */
    public function updateDungeonRouteId(int $oldDungeonRouteId, int $newDungeonRouteId): int;
}
