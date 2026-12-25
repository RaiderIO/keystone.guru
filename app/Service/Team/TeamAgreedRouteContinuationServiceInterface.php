<?php

namespace App\Service\Team;

use App\Models\GameServerRegion;
use App\Models\Season;
use App\Models\Team;
use App\Models\Team\TeamAgreedRoute;
use App\Models\User;
use App\Service\DungeonRoute\Exceptions\SeasonContinuationException;
use App\Service\Team\Dtos\TeamAgreedRouteContinuation;
use App\Service\Team\Dtos\TeamAgreedRouteContinuationResult;
use App\Service\Team\Exceptions\TeamAgreedRouteContinuationIncompleteException;
use App\Service\Team\Exceptions\TeamAgreedRouteGoneException;
use App\Service\Team\Exceptions\TeamAgreedRouteRefusedException;
use Illuminate\Support\Collection;

/**
 * Agreed routes stay when a season ends. This brings them into the current one: the original is left alone, its copy for
 * the current season takes its place. Callers authorize the user: `manage-agreed-routes`.
 */
interface TeamAgreedRouteContinuationServiceInterface
{
    /**
     * What $user can do about each of these agreed routes.
     *
     * @param  Collection<int, TeamAgreedRoute>             $agreedRoutes
     * @return Collection<int, TeamAgreedRouteContinuation> By agreed route id. Left out are those that are not from an earlier season, and those that cannot be brought into $season by $user or anybody they can ask
     */
    public function getContinuations(Team $team, User $user, Season $season, Collection $agreedRoutes): Collection;

    /**
     * Agrees on the copy for $season instead, for the same lineup and key levels. Makes that copy when the team has none:
     * it is $user's own, and published to the team only.
     *
     * @throws SeasonContinuationException                    When $user cannot bring it into $season
     * @throws TeamAgreedRouteContinuationIncompleteException When the copy cannot be published yet. It stays, and nothing else changes
     * @throws TeamAgreedRouteGoneException                   When somebody else changed or removed the agreed route first
     * @throws TeamAgreedRouteRefusedException
     */
    public function continueInSeason(Team $team, User $user, Season $season, TeamAgreedRoute $agreedRoute, GameServerRegion $region): TeamAgreedRouteContinuationResult;
}
