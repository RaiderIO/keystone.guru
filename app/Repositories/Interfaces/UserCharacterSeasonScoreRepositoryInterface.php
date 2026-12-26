<?php

namespace App\Repositories\Interfaces;

use App\Models\UserCharacterSeasonScore;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method UserCharacterSeasonScore                  create(array<string, mixed> $attributes)
 * @method UserCharacterSeasonScore|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method UserCharacterSeasonScore                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method UserCharacterSeasonScore                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                                      save(UserCharacterSeasonScore $model)
 * @method bool                                      update(UserCharacterSeasonScore $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                                      delete(UserCharacterSeasonScore $model)
 * @method Collection<int, UserCharacterSeasonScore> all()
 * @method bool                                      exists(array<string, mixed> $columns)
 */
interface UserCharacterSeasonScoreRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * @param  Collection<int, int>                                       $userCharacterIds
     * @param  Collection<int, int>                                       $seasonIds
     * @return Collection<int, Collection<int, UserCharacterSeasonScore>> By character id and season id.
     */
    public function getScoresBySeason(Collection $userCharacterIds, Collection $seasonIds): Collection;
}
