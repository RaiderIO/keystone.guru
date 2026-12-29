<?php

namespace App\Models\Team;

use App\Models\Team;
use Database\Factories\Team\TeamLineupFactory;
use Eloquent;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Override;

/**
 * A party a team plays with, told apart by who tanks. Only the tank's slot is always there; a position without a slot
 * may be filled by anyone.
 *
 * @property int    $id
 * @property int    $team_id
 * @property string $name
 * @property int    $position   Lowest first; lineups that share one are listed oldest first
 * @property Carbon $created_at
 * @property Carbon $updated_at
 *
 * @property Team                                       $team
 * @property EloquentCollection<int, TeamLineupSlot>    $slots
 * @property EloquentCollection<int, TeamAssignedRoute> $assignedRoutes
 * @property int|null                                   $assigned_routes_count Only when counted by the query
 *
 * @mixin Eloquent
 */
class TeamLineup extends Model
{
    /** @use HasFactory<TeamLineupFactory> */
    use HasFactory;

    public const int NAME_MAX_LENGTH = 80;

    public const int MAX_PER_TEAM = 25;

    protected $fillable = [
        'team_id',
        'name',
        'position',
    ];

    protected function casts(): array
    {
        return [
            'team_id'  => 'integer',
            'position' => 'integer',
        ];
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return HasMany<TeamLineupSlot, $this> */
    public function slots(): HasMany
    {
        return $this->hasMany(TeamLineupSlot::class)->orderBy('position');
    }

    /**
     * The lineup's own assigned routes, without the team's default ones.
     *
     * @return HasMany<TeamAssignedRoute, $this>
     */
    public function assignedRoutes(): HasMany
    {
        return $this->hasMany(TeamAssignedRoute::class);
    }

    /**
     * Another one for every change to the name or the slots.
     */
    public function getVersion(): string
    {
        return md5((string)json_encode([
            $this->name,
            $this->slots->map(static fn(TeamLineupSlot $slot): array => [
                $slot->position,
                $slot->character_class_id,
                $slot->character_class_specialization_id,
                $slot->user_id,
            ]),
        ]));
    }

    #[Override]
    protected static function boot(): void
    {
        parent::boot();

        static::deleting(static function (TeamLineup $teamLineup): void {
            $teamLineup->assignedRoutes()->delete();
            $teamLineup->slots()->delete();
        });
    }
}
