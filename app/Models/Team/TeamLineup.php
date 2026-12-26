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
 * @property Carbon $created_at
 * @property Carbon $updated_at
 *
 * @property Team                                     $team
 * @property EloquentCollection<int, TeamLineupSlot>  $slots
 * @property EloquentCollection<int, TeamAgreedRoute> $agreedRoutes
 *
 * @mixin Eloquent
 */
class TeamLineup extends Model
{
    /** @use HasFactory<TeamLineupFactory> */
    use HasFactory;

    public const int NAME_MAX_LENGTH = 80;

    protected $fillable = [
        'team_id',
        'name',
    ];

    protected function casts(): array
    {
        return [
            'team_id' => 'integer',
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
     * The lineup's own agreed routes, without the team's default ones.
     *
     * @return HasMany<TeamAgreedRoute, $this>
     */
    public function agreedRoutes(): HasMany
    {
        return $this->hasMany(TeamAgreedRoute::class);
    }

    #[Override]
    protected static function boot(): void
    {
        parent::boot();

        static::deleting(static function (TeamLineup $teamLineup): void {
            $teamLineup->agreedRoutes()->delete();
            $teamLineup->slots()->delete();
        });
    }
}
