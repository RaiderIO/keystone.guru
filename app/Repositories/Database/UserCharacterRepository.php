<?php

namespace App\Repositories\Database;

use App\Models\UserCharacter;
use App\Repositories\Interfaces\UserCharacterRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class UserCharacterRepository extends DatabaseRepository implements UserCharacterRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(UserCharacter::class);
    }

    public function getPublicCharactersWithTimedKey(Collection $userIds, int $seasonId): Collection
    {
        $inSeason = static fn(Builder $query): Builder => $query->where('season_id', $seasonId);

        return UserCharacter::query()
            ->shownPubliclyBy($userIds)
            ->whereHas('bestRuns', $inSeason)
            ->with(['characterClass'])
            ->withMax(['bestRuns as highest_key_level' => $inSeason], 'key_level')
            ->get()
            ->keyBy('public_user_id');
    }

    public function getPublicCharacters(Collection $userIds): Collection
    {
        return UserCharacter::query()
            ->shownPubliclyBy($userIds)
            ->with('gameServerRegion')
            ->get()
            ->keyBy('public_user_id');
    }
}
