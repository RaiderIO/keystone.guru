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
    /**
     * The highest key each user timed with any of their characters, public or not, in a single query. Never hand these
     * levels to a visitor: they say something about characters their owner keeps private.
     *
     * @param  Collection<int, int>                    $userIds
     * @param  Collection<int, int>                    $seasonIds
     * @param  Collection<int, int>                    $dungeonIds
     * @return array<int, array<int, array<int, int>>> Key levels by user id, season id and dungeon id.
     */
    public function getHighestKeyLevels(Collection $userIds, Collection $seasonIds, Collection $dungeonIds): array;
}
