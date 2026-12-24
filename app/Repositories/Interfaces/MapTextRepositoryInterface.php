<?php

namespace App\Repositories\Interfaces;

use App\Models\MapText;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method MapText                  create(array<string, mixed> $attributes)
 * @method MapText|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method MapText                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method MapText                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                     save(MapText $model)
 * @method bool                     update(MapText $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                     delete(MapText $model)
 * @method Collection<int, MapText> all()
 * @method bool                     exists(array<int, string> $columns)
 */
interface MapTextRepositoryInterface extends BaseRepositoryInterface
{
}
