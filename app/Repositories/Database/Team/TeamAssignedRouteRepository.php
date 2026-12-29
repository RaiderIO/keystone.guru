<?php

namespace App\Repositories\Database\Team;

use App\Logic\Structs\KeyLevelRange;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Team\TeamAssignedRoute;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Team\TeamAssignedRouteRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class TeamAssignedRouteRepository extends DatabaseRepository implements TeamAssignedRouteRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(TeamAssignedRoute::class);
    }

    /**
     * {@inheritDoc}
     */
    public function getOpenToTeam(int $teamId, ?int $teamLineupId, array $dungeonIds): Collection
    {
        return TeamAssignedRoute::query()
            ->with('dungeonRoute.season.expansion')
            ->where('team_id', $teamId)
            ->whereIn('dungeon_id', $dungeonIds)
            ->where(static fn(Builder $query): Builder => $query
                ->whereNull('team_lineup_id')
                ->when($teamLineupId !== null, static fn(Builder $query): Builder => $query->orWhere('team_lineup_id', $teamLineupId)))
            ->whereHas('dungeonRoute', static fn(Builder $query): Builder => $query
                ->whereColumn('dungeon_routes.team_id', 'team_assigned_routes.team_id')
                ->whereColumn('dungeon_routes.dungeon_id', 'team_assigned_routes.dungeon_id')
                ->whereIn('dungeon_routes.published_state_id', DungeonRoute::OPEN_TO_TEAM_PUBLISHED_STATE_IDS))
            ->orderBy('level_min')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function getByDungeonIds(int $teamId, ?int $teamLineupId, array $dungeonIds): Collection
    {
        return TeamAssignedRoute::query()
            ->with('dungeonRoute')
            ->where('team_id', $teamId)
            ->whereIn('dungeon_id', $dungeonIds)
            ->where(static fn(Builder $query): Builder => $query
                ->whereNull('team_lineup_id')
                ->when($teamLineupId !== null, static fn(Builder $query): Builder => $query->orWhere('team_lineup_id', $teamLineupId)))
            ->orderBy('level_min')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function getOwnOfLineups(int $teamId, ?int $teamLineupId = null): Collection
    {
        return TeamAssignedRoute::query()
            ->with('dungeonRoute')
            ->where('team_id', $teamId)
            ->whereNotNull('team_lineup_id')
            ->when($teamLineupId !== null, static fn(Builder $query): Builder => $query->where('team_lineup_id', $teamLineupId))
            ->orderBy('id')
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function getOverlappingForUpdate(int $teamId, ?int $teamLineupId, int $dungeonId, KeyLevelRange $levels): Collection
    {
        return TeamAssignedRoute::query()
            ->where('team_id', $teamId)
            ->where('team_lineup_id', $teamLineupId)
            ->where('dungeon_id', $dungeonId)
            ->where('level_min', '<=', $levels->max)
            ->where('level_max', '>=', $levels->min)
            ->lockForUpdate()
            ->get();
    }
}
