<?php

namespace App\Models\DungeonRoute;

use App\Models\User;
use Eloquent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int          $id
 * @property int          $dungeon_route_id
 * @property int          $user_id
 * @property Carbon|null  $created_at       NULL for favorites made before the model kept timestamps
 * @property Carbon|null  $updated_at
 * @property DungeonRoute $dungeonRoute
 * @property User         $user
 *
 * @mixin Eloquent
 */
class DungeonRouteFavorite extends Model
{
    public $fillable = [
        'dungeon_route_id',
        'user_id',
    ];

    /** @return BelongsTo<DungeonRoute, $this> */
    public function dungeonRoute(): BelongsTo
    {
        return $this->belongsTo(DungeonRoute::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
