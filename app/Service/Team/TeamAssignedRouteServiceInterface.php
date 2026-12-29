<?php

namespace App\Service\Team;

use App\Logic\Structs\KeyLevelRange;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Season;
use App\Models\Team;
use App\Models\Team\TeamAssignedRoute;
use App\Models\Team\TeamLineup;
use App\Service\Team\Dtos\TeamAssignedRouteCopyResult;
use App\Service\Team\Dtos\TeamAssignedRouteCoverage;
use App\Service\Team\Enums\TeamAssignedRouteRefusal;
use App\Service\Team\Exceptions\TeamAssignedRouteGoneException;
use App\Service\Team\Exceptions\TeamAssignedRouteRefusedException;
use Illuminate\Support\Collection;

/**
 * Which route a team runs in a dungeon at a key level. Callers authorize the user: `manage-assigned-routes` to change
 * them, `edit` to read them.
 *
 * Reading never answers with a route the team's members cannot open. When the author of an assigned route unpublishes it,
 * the lookup acts as if it was never assigned, until it is published again; the row itself stays.
 */
interface TeamAssignedRouteServiceInterface
{
    /**
     * The route to run: the lineup's own, else the team's default, else null.
     */
    public function find(Team $team, ?TeamLineup $lineup, int $dungeonId, int $keyLevel): ?TeamAssignedRouteCoverage;

    /**
     * What find() answers for every key level of several dungeons, in one query for the assigned routes and one for their
     * routes. A key level in none of the returned ranges has no assigned route.
     *
     * @param  array<int, int>                                             $dungeonIds
     * @return Collection<int, Collection<int, TeamAssignedRouteCoverage>> By dungeon id, every given dungeon included; the ranges of a dungeon do not overlap and are sorted by level
     */
    public function getCoverage(Team $team, ?TeamLineup $lineup, array $dungeonIds): Collection;

    /**
     * The key levels to assign when nobody chose them: the route's own, cut to the season's. The lowest level is
     * above the highest when the route is not for any level of the season.
     */
    public function getDefaultLevels(DungeonRoute $dungeonRoute, Season $season): KeyLevelRange;

    /**
     * @param Season|null $season Null when there is no season to assign a route for
     */
    public function getRefusal(
        Team          $team,
        DungeonRoute  $dungeonRoute,
        ?Season       $season,
        ?TeamLineup   $lineup,
        KeyLevelRange $levels,
    ): ?TeamAssignedRouteRefusal;

    /**
     * Assigns a route to a range of key levels. Whatever this lineup (null: the team's default) already assigned in
     * that range is shortened, split or removed.
     *
     * @param TeamAssignedRoute|null         $replaces   An assigned route of this team to change into this one: it is gone afterwards, outside $levels too
     * @param array<int, KeyLevelRange>|null $seenLevels By id: the assigned routes the moderator could see. Null to change those they could not see as well.
     *
     * @throws TeamAssignedRouteRefusedException
     * @throws TeamAssignedRouteGoneException    When the team does not have the assigned route to replace (any more), or one that is in the way is not among $seenLevels
     */
    public function assign(
        Team               $team,
        DungeonRoute       $dungeonRoute,
        ?Season            $season,
        ?TeamLineup        $lineup,
        KeyLevelRange      $levels,
        ?TeamAssignedRoute $replaces = null,
        ?array             $seenLevels = null,
    ): TeamAssignedRoute;

    /**
     * How many of its own assigned routes each lineup would pass on in copyToLineup().
     *
     * @return Collection<int, int> By lineup id; a lineup without any is left out
     */
    public function getCopyableCounts(Team $team, ?Season $season): Collection;

    /**
     * Assigns to $target every route that $source has of its own, as long as the team could still assign it by hand.
     * Its levels are cut to the season's. The copies are $target's from then on.
     *
     * @throws TeamAssignedRouteRefusedException When either lineup is not the team's (any more)
     */
    public function copyToLineup(Team $team, TeamLineup $source, TeamLineup $target, ?Season $season): TeamAssignedRouteCopyResult;

    public function remove(TeamAssignedRoute $assignedRoute): void;
}
