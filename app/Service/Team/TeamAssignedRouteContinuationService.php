<?php

namespace App\Service\Team;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameServerRegion;
use App\Models\PublishedState;
use App\Models\Season;
use App\Models\Team;
use App\Models\Team\TeamAssignedRoute;
use App\Models\User;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\TeamRepositoryInterface;
use App\Service\DungeonRoute\DungeonRouteSeasonContinuationServiceInterface;
use App\Service\DungeonRoute\Exceptions\SeasonContinuationException;
use App\Service\Team\Dtos\TeamAssignedRouteContinuation;
use App\Service\Team\Dtos\TeamAssignedRouteContinuationResult;
use App\Service\Team\Dtos\TeamAssignedRouteLoss;
use App\Service\Team\Enums\TeamAssignedRouteRefusal;
use App\Service\Team\Exceptions\TeamAssignedRouteContinuationIncompleteException;
use App\Service\Team\Exceptions\TeamAssignedRouteGoneException;
use App\Service\Team\Exceptions\TeamAssignedRouteRefusedException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Override;

class TeamAssignedRouteContinuationService implements TeamAssignedRouteContinuationServiceInterface
{
    public function __construct(
        private readonly TeamAssignedRouteServiceInterface              $teamAssignedRouteService,
        private readonly DungeonRouteSeasonContinuationServiceInterface $dungeonRouteSeasonContinuationService,
        private readonly DungeonRouteRepositoryInterface                $dungeonRouteRepository,
        private readonly TeamRepositoryInterface                        $teamRepository,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function getContinuations(Team $team, User $user, Season $season, Collection $assignedRoutes): Collection
    {
        $outdated = $assignedRoutes->filter(static fn(TeamAssignedRoute $assignedRoute): bool => $assignedRoute->dungeonRoute->isFromBefore($season) &&
            in_array($assignedRoute->dungeonRoute->published_state_id, DungeonRoute::OPEN_TO_TEAM_PUBLISHED_STATE_IDS, true));
        if ($outdated->isEmpty()) {
            return collect();
        }

        $dungeonRoutes = $outdated->map(static fn(TeamAssignedRoute $assignedRoute): DungeonRoute => $assignedRoute->dungeonRoute)->unique('id')->values();
        $copies        = $this->dungeonRouteRepository->getTeamClonesInSeason($team->id, $season->id, $dungeonRoutes->pluck('public_key'));
        $seasons       = $team->canAddRoute($user) ? $this->dungeonRouteSeasonContinuationService->getContinuationSeasons($dungeonRoutes, $team) : collect();

        /** @var Collection<int, TeamAssignedRouteContinuation> $result */
        $result = collect();
        foreach ($outdated as $assignedRoute) {
            $teamCopies = $copies->filter(static fn(DungeonRoute $copy): bool => $copy->clone_of === $assignedRoute->dungeonRoute->public_key &&
                $copy->dungeon_id === $assignedRoute->dungeonRoute->dungeon_id);
            $copy = $this->findUsableCopy($user, $teamCopies);

            // The newest season of the dungeon can be one that has yet to start
            if ($copy !== null || $teamCopies->isNotEmpty() || $seasons->get($assignedRoute->dungeon_route_id)?->id === $season->id) {
                $result->put($assignedRoute->id, new TeamAssignedRouteContinuation($copy, $copy === null && $teamCopies->isNotEmpty()));
            }
        }

        return $result;
    }

    #[Override]
    public function continueInSeason(Team $team, User $user, Season $season, TeamAssignedRoute $assignedRoute, GameServerRegion $region): TeamAssignedRouteContinuationResult
    {
        /** @var array{0: DungeonRoute, 1: TeamAssignedRouteContinuationResult|null} $outcome */
        $outcome = DB::transaction(function () use ($team, $user, $season, $assignedRoute, $region): array {
            // Moderators of other teams can still deadlock with this one on the gaps their copies go into, hence the attempts.
            // Has to be the first statement: a read ahead of the wait would fix what all later reads see
            $this->teamRepository->lockForUpdate($team);

            $current = $team->assignedRoutes()->with(['dungeonRoute.season', 'teamLineup'])->whereKey($assignedRoute->id)->first();
            if ($current === null || !$current->getKeyLevelRange()->equals($assignedRoute->getKeyLevelRange())) {
                throw new TeamAssignedRouteGoneException();
            }

            return $this->continueLocked($team, $user, $season, $current, $region);
        }, 3);

        [$copy, $result] = $outcome;
        DungeonRoute::dropCaches($copy->id);

        // Only now: the copy stays for its author to complete
        return $result ?? throw new TeamAssignedRouteContinuationIncompleteException($copy);
    }

    /**
     * Must be called in a transaction that holds the team's row lock.
     *
     * @return array{0: DungeonRoute, 1: TeamAssignedRouteContinuationResult|null} The copy, and null when it cannot be published yet
     */
    private function continueLocked(Team $team, User $user, Season $season, TeamAssignedRoute $assignedRoute, GameServerRegion $region): array
    {
        $continuation = $this->getContinuations($team, $user, $season, collect([$assignedRoute]))->get($assignedRoute->id);
        if ($continuation === null || $continuation->isWaitingForAuthor) {
            throw new SeasonContinuationException('This assigned route cannot be continued in the current season.');
        }
        $levels = $assignedRoute->getKeyLevelRange()->intersect($season->getKeyLevelRange()) ??
            throw new TeamAssignedRouteRefusedException(TeamAssignedRouteRefusal::LevelsNotInSeason);

        $copy = $continuation->copy ??
            $this->dungeonRouteSeasonContinuationService->continueInNewerSeason($assignedRoute->dungeonRoute, $user, $region, $team);

        $loss = null;
        if (!$continuation->isCopyOpenToTeam()) {
            // The rule for publishing by hand: the latest version of the dungeon can have enemies the route has to kill
            if (Gate::forUser($user)->denies('publish', [$copy, PublishedState::TEAM])) {
                return [$copy, null];
            }

            DungeonRoute::query()->whereKey($copy->id)->update(['published_state_id' => PublishedState::ALL[PublishedState::TEAM]]);
            $loss = TeamAssignedRouteLoss::between($assignedRoute->dungeonRoute, $copy);
        }

        $newAssignedRoute = $this->teamAssignedRouteService->assign($team, $copy, $season, $assignedRoute->teamLineup, $levels, $assignedRoute);

        return [$copy, new TeamAssignedRouteContinuationResult($newAssignedRoute, $loss)];
    }

    /**
     * A copy the team can open, else one that only $user can publish.
     *
     * @param Collection<int, DungeonRoute> $copies Of one route
     */
    private function findUsableCopy(User $user, Collection $copies): ?DungeonRoute
    {
        return $copies->first(static fn(DungeonRoute $copy): bool => in_array($copy->published_state_id, DungeonRoute::OPEN_TO_TEAM_PUBLISHED_STATE_IDS, true)) ??
            $copies->first(static fn(DungeonRoute $copy): bool => $copy->isOwnedByUser($user));
    }
}
