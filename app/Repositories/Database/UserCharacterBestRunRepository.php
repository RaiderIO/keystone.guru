<?php

namespace App\Repositories\Database;

use App\Models\UserCharacter;
use App\Models\UserCharacterBestRun;
use App\Repositories\Database\Dtos\PublicCharacterTimedRun;
use App\Repositories\Interfaces\UserCharacterBestRunRepositoryInterface;
use Illuminate\Support\Collection;

class UserCharacterBestRunRepository extends DatabaseRepository implements UserCharacterBestRunRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(UserCharacterBestRun::class);
    }

    public function getPublicCharacterTimedRuns(Collection $userIds, Collection $seasonIds, Collection $dungeonIds): array
    {
        $timedRuns = [];

        UserCharacter::query()
            ->shownPubliclyBy($userIds)
            ->join('user_character_best_runs', 'user_character_best_runs.user_character_id', '=', 'user_characters.id')
            ->whereIn('user_character_best_runs.season_id', $seasonIds)
            ->whereIn('user_character_best_runs.dungeon_id', $dungeonIds)
            ->get([
                'user_characters.public_user_id',
                'user_characters.game_server_region_id',
                'user_characters.realm_slug',
                'user_characters.name',
                'user_character_best_runs.season_id',
                'user_character_best_runs.dungeon_id',
                'user_character_best_runs.key_level',
            ])
            ->each(static function (UserCharacter $userCharacter) use (&$timedRuns): void {
                $seasonId  = (int)$userCharacter->getAttribute('season_id');
                $dungeonId = (int)$userCharacter->getAttribute('dungeon_id');

                $timedRuns[(int)$userCharacter->public_user_id][$seasonId][$dungeonId] = new PublicCharacterTimedRun(
                    (int)$userCharacter->getAttribute('key_level'),
                    $userCharacter->getRaiderIOProfileUrl(),
                );
            });

        return $timedRuns;
    }
}
