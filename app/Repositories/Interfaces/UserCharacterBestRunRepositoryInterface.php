<?php

namespace App\Repositories\Interfaces;

use App\Models\UserCharacterBestRun;
use App\Repositories\BaseRepositoryInterface;
use App\Repositories\Database\Dtos\PublicCharacterTimedRun;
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
     * The highest key each user timed with the character they show publicly, in a single query. Users who show none, or
     * whose shown character timed nothing here, are absent.
     *
     * @param  Collection<int, int>                                        $userIds
     * @param  Collection<int, int>                                        $seasonIds
     * @param  Collection<int, int>                                        $dungeonIds
     * @return array<int, array<int, array<int, PublicCharacterTimedRun>>> By user id, season id and dungeon id.
     */
    public function getPublicCharacterTimedRuns(Collection $userIds, Collection $seasonIds, Collection $dungeonIds): array;
}
