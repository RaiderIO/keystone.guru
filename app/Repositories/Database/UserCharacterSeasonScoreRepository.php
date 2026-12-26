<?php

namespace App\Repositories\Database;

use App\Models\UserCharacterSeasonScore;
use App\Repositories\Interfaces\UserCharacterSeasonScoreRepositoryInterface;
use Illuminate\Support\Collection;

class UserCharacterSeasonScoreRepository extends DatabaseRepository implements UserCharacterSeasonScoreRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(UserCharacterSeasonScore::class);
    }

    public function getScoresBySeason(Collection $userCharacterIds, Collection $seasonIds): Collection
    {
        $scores = UserCharacterSeasonScore::query()
            ->whereIn('user_character_id', $userCharacterIds)
            ->whereIn('season_id', $seasonIds)
            ->get();

        $scoresBySeason = [];
        foreach ($scores as $score) {
            $scoresBySeason[$score->user_character_id][$score->season_id] = $score;
        }

        return collect($scoresBySeason)->map(static fn(array $characterScores): Collection => collect($characterScores));
    }
}
