<?php

namespace App\Repositories\Database;

use App\Models\UserCharacter;
use App\Repositories\Database\Dtos\PublicCharacterScore;
use App\Repositories\Interfaces\UserCharacterRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class UserCharacterRepository extends DatabaseRepository implements UserCharacterRepositoryInterface
{
    /** A character below the level cap is not read, so without a limit its score of a past season would stay. */
    private const int MAX_SCORE_AGE_DAYS = 3;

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

    public function getPublicCharacterScores(Collection $userIds): array
    {
        return UserCharacter::query()
            ->shownPubliclyBy($userIds)
            ->whereNotNull('mythic_plus_score')
            ->whereNotNull('mythic_plus_score_color')
            ->where('best_runs_checked_at', '>=', now()->subDays(self::MAX_SCORE_AGE_DAYS))
            ->get()
            ->mapWithKeys(static fn(UserCharacter $userCharacter): array => [
                (int)$userCharacter->public_user_id => new PublicCharacterScore(
                    (float)$userCharacter->mythic_plus_score,
                    (string)$userCharacter->mythic_plus_score_color,
                    $userCharacter->getRaiderIOProfileUrl(),
                ),
            ])
            ->all();
    }
}
