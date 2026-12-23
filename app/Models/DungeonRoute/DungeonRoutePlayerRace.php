<?php

namespace App\Models\DungeonRoute;

use App\Models\CharacterRace;
use Eloquent;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int                                             $id
 * @property int                                             $dungeon_route_id
 * @property int                                             $character_race_id
 * @property int|null                                        $slot              The party member this belongs to, from 0; null when it was saved without one
 * @property DungeonRoute                                    $dungeonRoute
 * @property CharacterRace                                   $characterRace
 * @property EloquentCollection<int, DungeonRoutePlayerRace> $races
 *
 * @mixin Eloquent
 */
class DungeonRoutePlayerRace extends Model
{
    public $hidden = ['id'];

    protected $fillable = [
        'dungeon_route_id',
        'character_race_id',
        'slot',
    ];

    public $timestamps = false;

    /** @return BelongsTo<DungeonRoute, $this> */
    public function dungeonRoute(): BelongsTo
    {
        return $this->belongsTo(DungeonRoute::class);
    }

    /** @return BelongsTo<CharacterRace, $this> */
    public function characterRace(): BelongsTo
    {
        return $this->belongsTo(CharacterRace::class);
    }

    /** @return BelongsToMany<DungeonRoutePlayerRace, $this> */
    public function races(): BelongsToMany
    {
        return $this->belongsToMany(DungeonRoutePlayerRace::class, 'dungeon_route_player_races');
    }
}
