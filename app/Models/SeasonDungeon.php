<?php

namespace App\Models;

use App\Models\Traits\SeederModel;
use Eloquent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int      $id
 * @property int      $season_id
 * @property int      $dungeon_id
 * @property int|null $mapping_version_id The mapping version the dungeon had during this season, for when its creation date does not tell
 * @property Season   $season
 * @property Dungeon  $dungeon
 *
 * @mixin Eloquent
 */
class SeasonDungeon extends Model
{
    use SeederModel;

    protected $fillable = [
        'season_id',
        'dungeon_id',
        'mapping_version_id',
    ];

    public $with = [
        'season',
        'dungeon',
    ];

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'mapping_version_id' => 'integer',
        ];
    }

    /** @return BelongsTo<Season, $this> */
    public function season(): BelongsTo
    {
        return $this->belongsTo(Season::class);
    }

    /** @return BelongsTo<Dungeon, $this> */
    public function dungeon(): BelongsTo
    {
        return $this->belongsTo(Dungeon::class);
    }
}
