<?php

namespace App\Service\Team;

use App\Models\GameServerRegion;
use App\Models\Season;
use App\Models\Team;
use App\Models\Team\TeamAssignedRoute;
use App\Models\User;
use App\Service\DungeonRoute\Exceptions\SeasonContinuationException;
use App\Service\Team\Dtos\TeamAssignedRouteContinuation;
use App\Service\Team\Dtos\TeamAssignedRouteContinuationResult;
use App\Service\Team\Exceptions\TeamAssignedRouteContinuationIncompleteException;
use App\Service\Team\Exceptions\TeamAssignedRouteGoneException;
use App\Service\Team\Exceptions\TeamAssignedRouteRefusedException;
use Illuminate\Support\Collection;

/**
 * Assigned routes stay when a season ends. This brings them into the current one: the original is left alone, its copy for
 * the current season takes its place. Callers authorize the user: `manage-assigned-routes`.
 */
interface TeamAssignedRouteContinuationServiceInterface
{
    /**
     * What $user can do about each of these assigned routes.
     *
     * @param  Collection<int, TeamAssignedRoute>             $assignedRoutes
     * @return Collection<int, TeamAssignedRouteContinuation> By assigned route id. Left out are those that are not from an earlier season, and those that cannot be brought into $season by $user or anybody they can ask
     */
    public function getContinuations(Team $team, User $user, Season $season, Collection $assignedRoutes): Collection;

    /**
     * Assigns the copy for $season instead, for the same lineup and key levels. Makes that copy when the team has none:
     * it is $user's own, and published to the team only.
     *
     * @throws SeasonContinuationException                      When $user cannot bring it into $season
     * @throws TeamAssignedRouteContinuationIncompleteException When the copy cannot be published yet. It stays, and nothing else changes
     * @throws TeamAssignedRouteGoneException                   When somebody else changed or removed the assigned route first
     * @throws TeamAssignedRouteRefusedException
     */
    public function continueInSeason(Team $team, User $user, Season $season, TeamAssignedRoute $assignedRoute, GameServerRegion $region): TeamAssignedRouteContinuationResult;
}
