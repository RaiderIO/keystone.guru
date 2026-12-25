<?php

namespace App\Service\Team;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameServerRegion;
use App\Models\PublishedState;
use App\Models\Season;
use App\Models\Team;
use App\Models\Team\TeamAgreedRoute;
use App\Models\User;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\TeamRepositoryInterface;
use App\Service\DungeonRoute\DungeonRouteSeasonContinuationServiceInterface;
use App\Service\DungeonRoute\Exceptions\SeasonContinuationException;
use App\Service\Team\Dtos\TeamAgreedRouteContinuation;
use App\Service\Team\Dtos\TeamAgreedRouteContinuationResult;
use App\Service\Team\Dtos\TeamAgreedRouteLoss;
use App\Service\Team\Enums\TeamAgreedRouteRefusal;
use App\Service\Team\Exceptions\TeamAgreedRouteContinuationIncompleteException;
use App\Service\Team\Exceptions\TeamAgreedRouteGoneException;
use App\Service\Team\Exceptions\TeamAgreedRouteRefusedException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Override;

class TeamAgreedRouteContinuationService implements TeamAgreedRouteContinuationServiceInterface
{
    public function __construct(
        private readonly TeamAgreedRouteServiceInterface                $teamAgreedRouteService,
        private readonly DungeonRouteSeasonContinuationServiceInterface $dungeonRouteSeasonContinuationService,
        private readonly DungeonRouteRepositoryInterface                $dungeonRouteRepository,
        private readonly TeamRepositoryInterface                        $teamRepository,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function getContinuations(Team $team, User $user, Season $season, Collection $agreedRoutes): Collection
    {
        $outdated = $agreedRoutes->filter(static fn(TeamAgreedRoute $agreedRoute): bool => $agreedRoute->dungeonRoute->isFromBefore($season) &&
            in_array($agreedRoute->dungeonRoute->published_state_id, DungeonRoute::OPEN_TO_TEAM_PUBLISHED_STATE_IDS, true));
        if ($outdated->isEmpty()) {
            return collect();
        }

        $dungeonRoutes = $outdated->map(static fn(TeamAgreedRoute $agreedRoute): DungeonRoute => $agreedRoute->dungeonRoute)->unique('id')->values();
        $copies        = $this->dungeonRouteRepository->getTeamClonesInSeason($team->id, $season->id, $dungeonRoutes->pluck('public_key'));
        $seasons       = $team->canAddRoute($user) ? $this->dungeonRouteSeasonContinuationService->getContinuationSeasons($dungeonRoutes, $team) : collect();

        /** @var Collection<int, TeamAgreedRouteContinuation> $result */
        $result = collect();
        foreach ($outdated as $agreedRoute) {
            $teamCopies = $copies->filter(static fn(DungeonRoute $copy): bool => $copy->clone_of === $agreedRoute->dungeonRoute->public_key &&
                $copy->dungeon_id === $agreedRoute->dungeonRoute->dungeon_id);
            $copy = $this->findUsableCopy($user, $teamCopies);

            // The newest season of the dungeon can be one that has yet to start
            if ($copy !== null || $teamCopies->isNotEmpty() || $seasons->get($agreedRoute->dungeon_route_id)?->id === $season->id) {
                $result->put($agreedRoute->id, new TeamAgreedRouteContinuation($copy, $copy === null && $teamCopies->isNotEmpty()));
            }
        }

        return $result;
    }

    #[Override]
    public function continueInSeason(Team $team, User $user, Season $season, TeamAgreedRoute $agreedRoute, GameServerRegion $region): TeamAgreedRouteContinuationResult
    {
        /** @var array{0: DungeonRoute, 1: TeamAgreedRouteContinuationResult|null} $outcome */
        $outcome = DB::transaction(function () use ($team, $user, $season, $agreedRoute, $region): array {
            // Moderators of other teams can still deadlock with this one on the gaps their copies go into, hence the attempts.
            // The first statement, so that everything below sees what the request holding it before this one wrote
            $this->teamRepository->lockForUpdate($team);

            $current = $team->agreedRoutes()->with(['dungeonRoute.season', 'teamLineup'])->whereKey($agreedRoute->id)->first();
            if ($current === null || !$current->getKeyLevelRange()->equals($agreedRoute->getKeyLevelRange())) {
                throw new TeamAgreedRouteGoneException();
            }

            return $this->continueLocked($team, $user, $season, $current, $region);
        }, 3);

        [$copy, $result] = $outcome;
        DungeonRoute::dropCaches($copy->id);

        // Only now: the copy stays for its author to complete
        return $result ?? throw new TeamAgreedRouteContinuationIncompleteException();
    }

    /**
     * Must be called in a transaction that holds the team's row lock.
     *
     * @return array{0: DungeonRoute, 1: TeamAgreedRouteContinuationResult|null} The copy, and null when it cannot be published yet
     */
    private function continueLocked(Team $team, User $user, Season $season, TeamAgreedRoute $agreedRoute, GameServerRegion $region): array
    {
        $continuation = $this->getContinuations($team, $user, $season, collect([$agreedRoute]))->get($agreedRoute->id);
        if ($continuation === null || $continuation->isWaitingForAuthor) {
            throw new SeasonContinuationException('This agreed route cannot be continued in the current season.');
        }
        $levels = $agreedRoute->getKeyLevelRange()->intersect($season->getKeyLevelRange()) ??
            throw new TeamAgreedRouteRefusedException(TeamAgreedRouteRefusal::LevelsNotInSeason);

        $copy = $continuation->copy ??
            $this->dungeonRouteSeasonContinuationService->continueInNewerSeason($agreedRoute->dungeonRoute, $user, $region, $team);

        $loss = null;
        if (!$continuation->isCopyOpenToTeam()) {
            // The rule for publishing by hand: the latest version of the dungeon can have enemies the route has to kill
            if (Gate::forUser($user)->denies('publish', [$copy, PublishedState::TEAM])) {
                return [$copy, null];
            }

            DungeonRoute::query()->whereKey($copy->id)->update(['published_state_id' => PublishedState::ALL[PublishedState::TEAM]]);
            $loss = TeamAgreedRouteLoss::between($agreedRoute->dungeonRoute, $copy);
        }

        $newAgreedRoute = $this->teamAgreedRouteService->agree($team, $copy, $season, $agreedRoute->teamLineup, $levels, $agreedRoute);

        return [$copy, new TeamAgreedRouteContinuationResult($newAgreedRoute, $loss)];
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
