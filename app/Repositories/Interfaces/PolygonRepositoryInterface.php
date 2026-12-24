<?php

namespace App\Repositories\Interfaces;

use App\Models\Polygon;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method Polygon                  create(array<string, mixed> $attributes)
 * @method Polygon|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method Polygon                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method Polygon                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                     save(Polygon $model)
 * @method bool                     update(Polygon $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                     delete(Polygon $model)
 * @method Collection<int, Polygon> all()
 * @method bool                     exists(array<int, string> $columns)
 */
interface PolygonRepositoryInterface extends BaseRepositoryInterface
{
}
