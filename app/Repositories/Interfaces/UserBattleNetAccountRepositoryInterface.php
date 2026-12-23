<?php

namespace App\Repositories\Interfaces;

use App\Models\UserBattleNetAccount;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method UserBattleNetAccount                  create(array<string, mixed> $attributes)
 * @method UserBattleNetAccount|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method UserBattleNetAccount                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method UserBattleNetAccount                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                                  save(UserBattleNetAccount $model)
 * @method bool                                  update(UserBattleNetAccount $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                                  delete(UserBattleNetAccount $model)
 * @method Collection<int, UserBattleNetAccount> all()
 * @method bool                                  exists(array<string, mixed> $columns)
 */
interface UserBattleNetAccountRepositoryInterface extends BaseRepositoryInterface
{
}
