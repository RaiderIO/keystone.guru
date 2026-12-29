<?php

namespace App\Repositories\Interfaces;

use App\Models\Polyline;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method Polyline                  create(array<string, mixed> $attributes)
 * @method Polyline|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method Polyline                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method Polyline                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                      save(Polyline $model)
 * @method bool                      update(Polyline $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                      delete(Polyline $model)
 * @method Collection<int, Polyline> all()
 * @method bool                      exists(array<int, string> $columns)
 */
interface PolylineRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Inserts the polylines, then reads back the ids of every polyline of the given owners in the order they were
     * inserted. The owners must not have had any polylines before, or theirs come back as well.
     *
     * @param  array<int, array<string, mixed>>          $attributes
     * @param  array<class-string, Collection<int, int>> $modelIdsByModelClass The owners' ids, by their model class
     * @return Collection<int, int>
     */
    public function insertAndGetIds(array $attributes, array $modelIdsByModelClass): Collection;
}
