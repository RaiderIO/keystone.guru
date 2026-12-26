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
    /**
     * The characters these users chose to show publicly and that timed a key in the season, with their class
     * loaded and that key's level as `highest_key_level`.
     *
     * @param  Collection<int, int>           $userIds
     * @return Collection<int, UserCharacter> Keyed by user id.
     */
    public function getPublicCharactersWithTimedKey(Collection $userIds, int $seasonId): Collection;

    /**
     * The characters these users chose to show publicly, with their region loaded.
     *
     * @param  Collection<int, int>           $userIds
     * @return Collection<int, UserCharacter> Keyed by user id.
     */
    public function getPublicCharacters(Collection $userIds): Collection;
}
