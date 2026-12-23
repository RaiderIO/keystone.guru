<?php

namespace App\Repositories\Interfaces;

use App\Models\UserCharacter;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method UserCharacter                  create(array<string, mixed> $attributes)
 * @method UserCharacter|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method UserCharacter                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method UserCharacter                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                           save(UserCharacter $model)
 * @method bool                           update(UserCharacter $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                           delete(UserCharacter $model)
 * @method Collection<int, UserCharacter> all()
 * @method bool                           exists(array<string, mixed> $columns)
 */
interface UserCharacterRepositoryInterface extends BaseRepositoryInterface
{
}
