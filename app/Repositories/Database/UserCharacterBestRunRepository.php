<?php

namespace App\Repositories\Database;

use App\Models\UserCharacterBestRun;
use App\Repositories\Interfaces\UserCharacterBestRunRepositoryInterface;
use Illuminate\Support\Collection;

class UserCharacterBestRunRepository extends DatabaseRepository implements UserCharacterBestRunRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(UserCharacterBestRun::class);
    }

    public function getHighestKeyLevels(Collection $userIds, Collection $seasonIds, Collection $dungeonIds): array
    {
        $keyLevels = [];

        UserCharacterBestRun::query()
            ->join('user_characters', 'user_characters.id', '=', 'user_character_best_runs.user_character_id')
            ->whereIn('user_characters.user_id', $userIds)
            ->whereIn('user_character_best_runs.season_id', $seasonIds)
            ->whereIn('user_character_best_runs.dungeon_id', $dungeonIds)
            ->groupBy('user_characters.user_id', 'user_character_best_runs.season_id', 'user_character_best_runs.dungeon_id')
            ->toBase()
            ->selectRaw('user_characters.user_id, user_character_best_runs.season_id, user_character_best_runs.dungeon_id, MAX(user_character_best_runs.key_level) AS key_level')
            ->get()
            ->each(static function (object $row) use (&$keyLevels): void {
                $keyLevels[(int)$row->user_id][(int)$row->season_id][(int)$row->dungeon_id] = (int)$row->key_level;
            });

        return $keyLevels;
    }
}
