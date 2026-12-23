<?php

namespace App\Models\DungeonRoute;

use App\Models\CharacterClassSpecialization;
use Eloquent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int          $id
 * @property int          $dungeon_route_id
 * @property int          $character_class_specialization_id
 * @property int|null     $slot                              The party member this belongs to, from 0; null when it was saved without one
 * @property DungeonRoute $dungeonRoute
 *
 * @mixin Eloquent
 */
class DungeonRoutePlayerSpecialization extends Model
{
    public $hidden = ['id'];

    protected $fillable = [
        'character_class_specialization_id',
        'dungeon_route_id',
        'slot',
    ];

    public $timestamps = false;

    /** @return BelongsTo<DungeonRoute, $this> */
    public function dungeonRoute(): BelongsTo
    {
        return $this->belongsTo(DungeonRoute::class);
    }

    /** @return BelongsTo<CharacterClassSpecialization, $this> */
    public function characterClassSpecialization(): BelongsTo
    {
        return $this->belongsTo(CharacterClassSpecialization::class);
    }

    /** @return BelongsToMany<DungeonRoutePlayerSpecialization, $this> */
    public function specializations(): BelongsToMany
    {
        return $this->belongsToMany(DungeonRoutePlayerSpecialization::class, 'dungeon_route_player_specializations');
    }
}
