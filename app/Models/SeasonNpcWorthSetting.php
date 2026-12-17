<?php

namespace App\Models;

use Database\Factories\SeasonNpcWorthSettingFactory;
use Eloquent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Admin-set NPC worth settings of one season. Kept out of the seeded seasons table so a deploy's seed run never resets
 * them.
 *
 * @property int            $id
 * @property int            $season_id
 * @property list<int>|null $key_level_brackets The lowest key level of every NPC worth key level bracket, ascending; null for the config default
 *
 * @property Carbon $created_at
 * @property Carbon $updated_at
 *
 * @property Season $season
 *
 * @mixin Eloquent
 */
class SeasonNpcWorthSetting extends Model
{
    /** @use HasFactory<SeasonNpcWorthSettingFactory> */
    use HasFactory;

    protected $fillable = [
        'season_id',
        'key_level_brackets',
    ];

    protected function casts(): array
    {
        return [
            'season_id'          => 'integer',
            'key_level_brackets' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Season, $this>
     */
    public function season(): BelongsTo
    {
        return $this->belongsTo(Season::class);
    }

    /**
     * The lowest key level of every bracket of the given season: its own, else
     * keystoneguru.combat_log_worth_observations.metrics.key_level_brackets.
     *
     * @param  list<int>|null $keyLevelBrackets the season's own
     * @return list<int>      ascending and unique
     */
    public static function resolveKeyLevelBrackets(?array $keyLevelBrackets): array
    {
        return self::normalizeKeyLevelBrackets(
            $keyLevelBrackets ?? config('keystoneguru.combat_log_worth_observations.metrics.key_level_brackets'),
        );
    }

    /**
     * @param  array<int, int|string> $keyLevels
     * @return list<int>              ascending and unique
     */
    public static function normalizeKeyLevelBrackets(array $keyLevels): array
    {
        $result = array_values(array_unique(array_map(intval(...), $keyLevels)));
        sort($result);

        return $result;
    }
}
