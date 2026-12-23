<?php

namespace App\Repositories\Interfaces;

use App\Models\UserCharacterBestRun;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method UserCharacterBestRun                  create(array<string, mixed> $attributes)
 * @method UserCharacterBestRun|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method UserCharacterBestRun                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method UserCharacterBestRun                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                                  save(UserCharacterBestRun $model)
 * @method bool                                  update(UserCharacterBestRun $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                                  delete(UserCharacterBestRun $model)
 * @method Collection<int, UserCharacterBestRun> all()
 * @method bool                                  exists(array<string, mixed> $columns)
 */
interface UserCharacterBestRunRepositoryInterface extends BaseRepositoryInterface
{
}
