<?php

namespace App\Repositories\Database;

use App\Models\SeasonNpcWorthSetting;
use App\Repositories\Interfaces\SeasonNpcWorthSettingRepositoryInterface;

class SeasonNpcWorthSettingRepository extends DatabaseRepository implements SeasonNpcWorthSettingRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(SeasonNpcWorthSetting::class);
    }

    public function getKeyLevelBrackets(int $seasonId): ?array
    {
        return SeasonNpcWorthSetting::query()->where('season_id', $seasonId)->first()?->key_level_brackets;
    }

    public function getKeyLevelBracketsBySeasonId(array $seasonIds): array
    {
        $result = [];
        foreach (SeasonNpcWorthSetting::query()->whereIn('season_id', $seasonIds)->get() as $setting) {
            if ($setting->key_level_brackets !== null) {
                $result[$setting->season_id] = $setting->key_level_brackets;
            }
        }

        return $result;
    }

    public function setKeyLevelBrackets(int $seasonId, ?array $keyLevelBrackets): void
    {
        if ($keyLevelBrackets === null) {
            SeasonNpcWorthSetting::query()->where('season_id', $seasonId)->delete();

            return;
        }

        SeasonNpcWorthSetting::query()->updateOrCreate(['season_id' => $seasonId], ['key_level_brackets' => $keyLevelBrackets]);
    }
}
