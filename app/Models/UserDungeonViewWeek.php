<?php

namespace App\Models;

use Database\Factories\UserDungeonViewWeekFactory;
use Eloquent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * How often a user viewed a dungeon and its routes in one week, for that user's yearly recap. Written from the raw
 * {@see PageView}s before those are pruned, and kept for `keystoneguru.page_views.dungeon_view_weeks.retention_months`.
 * Never written for a user with {@see User::$dungeon_view_weeks_opt_out}.
 *
 * @property int    $id
 * @property int    $user_id
 * @property Carbon $week_start    The Monday the week starts on
 * @property int    $dungeon_id
 * @property int    $views         Views of the dungeon's own pages and of its routes, embeds left out
 * @property int    $routes_viewed The number of different routes among those views
 *
 * @property User    $user
 * @property Dungeon $dungeon
 *
 * @mixin Eloquent
 */
class UserDungeonViewWeek extends Model
{
    /** @use HasFactory<UserDungeonViewWeekFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'week_start',
        'dungeon_id',
        'views',
        'routes_viewed',
    ];

    protected function casts(): array
    {
        return [
            'user_id'       => 'integer',
            'week_start'    => 'date',
            'dungeon_id'    => 'integer',
            'views'         => 'integer',
            'routes_viewed' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Dungeon, $this> */
    public function dungeon(): BelongsTo
    {
        return $this->belongsTo(Dungeon::class);
    }
}
