<?php

namespace App\Models\DungeonRoute;

use App\Models\CharacterClassSpecialization;
use App\Models\Traits\SerializesLegacyRelationKeys;
use Eloquent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int          $id
 * @property int          $dungeon_route_id
 * @property int          $character_class_specialization_id
 * @property int          $index
 * @property DungeonRoute $dungeonRoute
 *
 * @mixin Eloquent
 */
class DungeonRoutePlayerSpecialization extends Model
{
    use SerializesLegacyRelationKeys;

    protected const array LEGACY_RELATION_KEYS = [
        'characterClassSpecialization' => 'characterclassspecialization',
    ];

    public $hidden = ['id'];

    protected $fillable = [
        'character_class_specialization_id',
        'dungeon_route_id',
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
