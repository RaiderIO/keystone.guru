<?php

namespace App\Models\Traits;

use App\Models\GameVersion\GameVersion;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;

/**
 * A combat-log row that records the game version of the log it came from in `game_version_id`.
 * Rows written before that column existed have NULL there and were all Retail.
 */
trait HasCombatLogGameVersion
{
    /**
     * @param  Builder<self> $query
     * @return Builder<self>
     */
    #[Scope]
    protected function forGameVersion(Builder $query, GameVersion $gameVersion): Builder
    {
        $column = $query->qualifyColumn('game_version_id');

        if ($gameVersion->key !== GameVersion::GAME_VERSION_RETAIL) {
            return $query->where($column, $gameVersion->id);
        }

        return $query->where(static function (Builder $query) use ($column, $gameVersion) {
            $query->where($column, $gameVersion->id)->orWhereNull($column);
        });
    }
}
