<?php

namespace App\Models;

use App\Models\AffixGroup\AffixGroup;
use App\Models\Traits\HasStart;
use App\Models\Traits\SeederModel;
use Eloquent;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int            $id
 * @property int            $expansion_id
 * @property int|null       $seasonal_affix_id
 * @property int            $index
 * @property Carbon         $start
 * @property bool           $active                       Whether this season is ready to be advertised publicly (header nav, Create Route dungeon list) - independent of `start`, which is a calendar fact used for game-rotation timing.
 * @property int            $presets
 * @property int            $affix_group_count
 * @property int            $start_affix_group_index      The index of the affix that was the first affix to be available upon season start
 * @property int            $key_level_min
 * @property int            $key_level_max
 * @property int            $item_level_min               The minimum item level of items that can be obtained in this season
 * @property int            $item_level_max               The maximum item level of items that can be obtained in this season
 * @property list<int>|null $npc_worth_key_level_brackets The lowest key level of every NPC worth key level bracket, ascending; null for the config default
 * @property string         $name                         Dynamic attribute
 * @property string         $name_med                     Dynamic attribute
 * @property string         $name_long                    Dynamic attribute
 *
 * @property Expansion $expansion
 *
 * @property EloquentCollection<int, AffixGroup>    $affixGroups
 * @property EloquentCollection<int, Dungeon>       $dungeons
 * @property EloquentCollection<int, SeasonDungeon> $seasonDungeons
 *
 * @mixin Eloquent
 */
class Season extends Model
{
    use HasStart;
    use SeederModel;

    const int SEASON_BFA_S1       = 1;
    const int SEASON_BFA_S2       = 2;
    const int SEASON_BFA_S3       = 3;
    const int SEASON_BFA_S4       = 4;
    const int SEASON_SL_S1        = 5;
    const int SEASON_SL_S2        = 6;
    const int SEASON_LEGION_TW_S1 = 7;
    const int SEASON_SL_S3        = 8;
    const int SEASON_SL_S4        = 9;
    const int SEASON_DF_S1        = 10;
    const int SEASON_DF_S2        = 11;
    const int SEASON_DF_S3        = 12;
    const int SEASON_DF_S4        = 13;
    const int SEASON_TWW_S1       = 14;
    const int SEASON_TWW_S2       = 15;
    const int SEASON_TWW_S3       = 16;
    const int SEASON_MIDNIGHT_S1  = 17;
    const int SEASON_MIDNIGHT_S2  = 18;

    const array ALL_SEASONS = [
        self::SEASON_BFA_S1,
        self::SEASON_BFA_S2,
        self::SEASON_BFA_S3,
        self::SEASON_BFA_S4,
        self::SEASON_SL_S1,
        self::SEASON_SL_S2,
        self::SEASON_LEGION_TW_S1,
        self::SEASON_SL_S3,
        self::SEASON_SL_S4,
        self::SEASON_DF_S1,
        self::SEASON_DF_S2,
        self::SEASON_DF_S3,
        self::SEASON_DF_S4,
        self::SEASON_TWW_S1,
        self::SEASON_TWW_S2,
        self::SEASON_TWW_S3,
        self::SEASON_MIDNIGHT_S1,
        self::SEASON_MIDNIGHT_S2,
    ];

    protected $fillable = [
        'expansion_id',
        'seasonal_affix_id',
        'index',
        'start',
        'active',
        'presets',
        'affix_group_count',
        'start_affix_group_index',
        'key_level_min',
        'key_level_max',
        'item_level_min',
        'item_level_max',
        'npc_worth_key_level_brackets',
    ];

    public $with = [];

    public $timestamps = false;

    protected $appends = [
        'name',
        'name_long',
    ];

    protected function casts(): array
    {
        return [
            'start'          => 'datetime',
            'active'         => 'boolean',
            'key_level_min'  => 'integer',
            'key_level_max'  => 'integer',
            'item_level_min' => 'integer',
            'item_level_max' => 'integer',

            'npc_worth_key_level_brackets' => 'array',
        ];
    }

    public function getNameAttribute(): string
    {
        return __('seasons.name', ['season' => $this->index]);
    }

    public function getNameLongAttribute(): string
    {
        return __('seasons.name_long', [
            'expansion' => __($this->expansion->name),
            'season'    => $this->index,
        ]);
    }

    /** @return BelongsTo<Expansion, $this> */
    public function expansion(): BelongsTo
    {
        return $this->belongsTo(Expansion::class);
    }

    /** @return HasMany<AffixGroup, $this> */
    public function affixGroups(): HasMany
    {
        return $this->hasMany(AffixGroup::class);
    }

    /** @return BelongsToMany<Dungeon, $this> */
    public function dungeons(): BelongsToMany
    {
        return $this->belongsToMany(Dungeon::class, 'season_dungeons')->orderBy('season_dungeons.id');
    }

    /** @return HasMany<SeasonDungeon, $this> */
    public function seasonDungeons(): HasMany
    {
        return $this->hasMany(SeasonDungeon::class);
    }

    public function hasDungeon(Dungeon $dungeon): bool
    {
        return $this->seasonDungeons()->where('dungeon_id', $dungeon->id)->exists();
    }

    /**
     * The lowest key level of every NPC worth key level bracket of this season, ascending and unique: the season's own,
     * else keystoneguru.combat_log_worth_observations.metrics.key_level_brackets.
     *
     * @return list<int>
     */
    public function getNpcWorthKeyLevelBrackets(): array
    {
        return self::normalizeKeyLevelBrackets(
            $this->npc_worth_key_level_brackets ?? config('keystoneguru.combat_log_worth_observations.metrics.key_level_brackets'),
        );
    }

    /**
     * @param array<int, int> $dungeonIds
     */
    public function syncDungeons(array $dungeonIds): void
    {
        // Individually deleted so each SeasonDungeon's cache is properly invalidated (a mass query
        // delete would bypass model events and leave stale cached results behind).
        foreach ($this->seasonDungeons()->get() as $seasonDungeon) {
            $seasonDungeon->delete();
        }

        foreach (array_unique($dungeonIds) as $dungeonId) {
            $this->seasonDungeons()->create(['dungeon_id' => $dungeonId]);
        }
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

    /**
     * The Season::SEASON_* ids that don't have a row yet - the only ids a new season is allowed
     * to take, since a season's id is a deliberate code change rather than an auto-increment value.
     *
     * @return array<int, int>
     */
    public static function getAvailableIds(): array
    {
        $usedIds = self::pluck('id')->all();

        return collect(self::ALL_SEASONS)
            ->reject(fn(int $id) => in_array($id, $usedIds, true))
            ->values()
            ->all();
    }
}
