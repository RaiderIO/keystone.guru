<?php

namespace App\Models\Team;

use App\Logic\Structs\KeyLevelRange;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Team;
use Database\Factories\Team\TeamAssignedRouteFactory;
use Eloquent;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The route a team runs in a dungeon for a range of key levels. The ranges of one team, lineup and dungeon never
 * overlap; no index can guard that, so write them only through TeamAssignedRouteServiceInterface.
 *
 * A row says nothing about whether the team's members can open the route right now: its author may have unpublished it
 * since. Read them through the same service, which leaves those out.
 *
 * @property int      $id
 * @property int      $team_id
 * @property int|null $team_lineup_id   Null for the team's default, used by every lineup without a route of its own
 * @property int      $dungeon_id       Always the dungeon of the route
 * @property int      $dungeon_route_id
 * @property int      $level_min
 * @property int      $level_max
 * @property Carbon   $created_at
 * @property Carbon   $updated_at
 *
 * @property Team            $team
 * @property TeamLineup|null $teamLineup
 * @property Dungeon         $dungeon
 * @property DungeonRoute    $dungeonRoute
 *
 * @mixin Eloquent
 */
class TeamAssignedRoute extends Model
{
    /** @use HasFactory<TeamAssignedRouteFactory> */
    use HasFactory;

    protected $fillable = [
        'team_id',
        'team_lineup_id',
        'dungeon_id',
        'dungeon_route_id',
        'level_min',
        'level_max',
    ];

    protected function casts(): array
    {
        return [
            'team_id'          => 'integer',
            'team_lineup_id'   => 'integer',
            'dungeon_id'       => 'integer',
            'dungeon_route_id' => 'integer',
            'level_min'        => 'integer',
            'level_max'        => 'integer',
        ];
    }

    /** @return BelongsTo<Team, $this> */
    public function team(): BelongsTo
    {
        return $this->belongsTo(Team::class);
    }

    /** @return BelongsTo<TeamLineup, $this> */
    public function teamLineup(): BelongsTo
    {
        return $this->belongsTo(TeamLineup::class);
    }

    /** @return BelongsTo<Dungeon, $this> */
    public function dungeon(): BelongsTo
    {
        return $this->belongsTo(Dungeon::class);
    }

    /** @return BelongsTo<DungeonRoute, $this> */
    public function dungeonRoute(): BelongsTo
    {
        return $this->belongsTo(DungeonRoute::class);
    }

    public function isTeamDefault(): bool
    {
        return $this->team_lineup_id === null;
    }

    public function getKeyLevelRange(): KeyLevelRange
    {
        return new KeyLevelRange($this->level_min, $this->level_max);
    }
}
