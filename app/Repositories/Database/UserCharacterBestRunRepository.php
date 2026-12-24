<?php

namespace App\Repositories\Database;

use App\Models\UserCharacter;
use App\Models\UserCharacterBestRun;
use App\Repositories\Interfaces\UserCharacterBestRunRepositoryInterface;
use Illuminate\Support\Collection;

class UserCharacterBestRunRepository extends DatabaseRepository implements UserCharacterBestRunRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(UserCharacterBestRun::class);
    }

    public function getPublicCharacterKeyLevels(Collection $userIds, Collection $seasonIds, Collection $dungeonIds): array
    {
        $keyLevels = [];

        UserCharacter::query()
            ->shownPubliclyBy($userIds)
            ->join('user_character_best_runs', 'user_character_best_runs.user_character_id', '=', 'user_characters.id')
            ->whereIn('user_character_best_runs.season_id', $seasonIds)
            ->whereIn('user_character_best_runs.dungeon_id', $dungeonIds)
            ->toBase()
            ->get([
                'user_characters.public_user_id',
                'user_character_best_runs.season_id',
                'user_character_best_runs.dungeon_id',
                'user_character_best_runs.key_level',
            ])
            ->each(static function (object $row) use (&$keyLevels): void {
                $keyLevels[(int)$row->public_user_id][(int)$row->season_id][(int)$row->dungeon_id] = (int)$row->key_level;
            });

        return $keyLevels;
    }
}
