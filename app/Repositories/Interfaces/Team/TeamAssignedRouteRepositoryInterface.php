<?php

namespace App\Repositories\Interfaces\Team;

use App\Logic\Structs\KeyLevelRange;
use App\Models\Team\TeamAssignedRoute;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method TeamAssignedRoute                  create(array<string, mixed> $attributes)
 * @method TeamAssignedRoute|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method TeamAssignedRoute                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method TeamAssignedRoute                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                               save(TeamAssignedRoute $model)
 * @method bool                               update(TeamAssignedRoute $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                               delete(TeamAssignedRoute $model)
 * @method Collection<int, TeamAssignedRoute> all()
 * @method bool                               exists(array<string, mixed> $columns)
 */
interface TeamAssignedRouteRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * The assigned routes of a team that every member can open, for the team's default and, when given, one of its
     * lineups. Left out are unpublished routes, and any row whose team or dungeon differs from its route's.
     *
     * @param  array<int, int>                    $dungeonIds
     * @return Collection<int, TeamAssignedRoute> Lowest levels first, with their route and its season loaded
     */
    public function getOpenToTeam(int $teamId, ?int $teamLineupId, array $dungeonIds): Collection;

    /**
     * What was assigned for these dungeons, for the team's default and, when given, one of its lineups. Unlike
     * getOpenToTeam() this includes unpublished routes: assigning another route shortens or removes those as well.
     *
     * @param  array<int, int>                    $dungeonIds
     * @return Collection<int, TeamAssignedRoute> Lowest levels first, with their route loaded
     */
    public function getByDungeonIds(int $teamId, ?int $teamLineupId, array $dungeonIds): Collection;

    /**
     * What was assigned for lineups of their own, without the team's default. Includes unpublished routes.
     *
     * @param  int|null                           $teamLineupId Null for every lineup of the team
     * @return Collection<int, TeamAssignedRoute> With their route loaded
     */
    public function getOwnOfLineups(int $teamId, ?int $teamLineupId = null): Collection;

    /**
     * The rows whose levels overlap $levels, for exactly this lineup (null: the team's default). Must be called in a
     * transaction, which holds the rows until it ends.
     *
     * @return Collection<int, TeamAssignedRoute>
     */
    public function getOverlappingForUpdate(int $teamId, ?int $teamLineupId, int $dungeonId, KeyLevelRange $levels): Collection;
}
