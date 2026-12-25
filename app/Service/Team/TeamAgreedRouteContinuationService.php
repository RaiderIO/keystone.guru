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
use App\Service\DungeonRoute\DungeonRouteSeasonContinuationServiceInterface;
use App\Service\DungeonRoute\Exceptions\SeasonContinuationException;
use App\Service\Team\Dtos\TeamAgreedRouteContinuation;
use App\Service\Team\Enums\TeamAgreedRouteRefusal;
use App\Service\Team\Exceptions\TeamAgreedRouteContinuationIncompleteException;
use App\Service\Team\Exceptions\TeamAgreedRouteRefusedException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Override;
use Throwable;

class TeamAgreedRouteContinuationService implements TeamAgreedRouteContinuationServiceInterface
{
    public function __construct(
        private readonly TeamAgreedRouteServiceInterface                $teamAgreedRouteService,
        private readonly DungeonRouteSeasonContinuationServiceInterface $dungeonRouteSeasonContinuationService,
        private readonly DungeonRouteRepositoryInterface                $dungeonRouteRepository,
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
        $seasons       = $team->canAddRoute($user) ? $this->dungeonRouteSeasonContinuationService->getContinuationSeasons($dungeonRoutes) : collect();

        /** @var Collection<int, TeamAgreedRouteContinuation> $result */
        $result = collect();
        foreach ($outdated as $agreedRoute) {
            $copy = $this->findCopy($user, $agreedRoute->dungeonRoute, $copies);
            // The newest season of the dungeon can be one that has yet to start
            if ($copy !== null || $seasons->get($agreedRoute->dungeon_route_id)?->id === $season->id) {
                $result->put($agreedRoute->id, new TeamAgreedRouteContinuation($copy));
            }
        }

        return $result;
    }

    #[Override]
    public function continueInSeason(Team $team, User $user, Season $season, TeamAgreedRoute $agreedRoute, GameServerRegion $region): TeamAgreedRoute
    {
        $continuation = $this->getContinuations($team, $user, $season, collect([$agreedRoute]))->get($agreedRoute->id) ??
            throw new SeasonContinuationException('This agreed route cannot be continued in the current season.');
        $levels = $agreedRoute->getKeyLevelRange()->intersect($season->getKeyLevelRange()) ??
            throw new TeamAgreedRouteRefusedException(TeamAgreedRouteRefusal::LevelsNotInSeason);

        $copy = $continuation->copy ??
            $this->dungeonRouteSeasonContinuationService->continueInNewerSeason($agreedRoute->dungeonRoute, $user, $region);

        // The rule for publishing by hand: the latest version of the dungeon can have enemies the route has to kill
        if (!$continuation->isCopyOpenToTeam() && Gate::forUser($user)->denies('publish', [$copy, PublishedState::TEAM])) {
            throw new TeamAgreedRouteContinuationIncompleteException();
        }

        try {
            $result = DB::transaction(function () use ($team, $season, $agreedRoute, $continuation, $levels, $copy): TeamAgreedRoute {
                if (!$continuation->isCopyOpenToTeam()) {
                    DungeonRoute::query()->whereKey($copy->id)->update(['published_state_id' => PublishedState::ALL[PublishedState::TEAM]]);
                }

                return $this->teamAgreedRouteService->agree(
                    $team,
                    $copy,
                    $season,
                    $agreedRoute->teamLineup,
                    $levels,
                    $agreedRoute,
                    [$agreedRoute->id => $agreedRoute->getKeyLevelRange()],
                );
            }, 3);
        } catch (Throwable $throwable) {
            // Nobody asked for the copy by itself
            if ($continuation->copy === null) {
                $copy->delete();
            }

            throw $throwable;
        }

        DungeonRoute::dropCaches($copy->id);

        return $result;
    }

    /**
     * A copy the team can open, else one that only $user can publish.
     *
     * @param Collection<int, DungeonRoute> $copies
     */
    private function findCopy(User $user, DungeonRoute $dungeonRoute, Collection $copies): ?DungeonRoute
    {
        $own = $copies->filter(static fn(DungeonRoute $copy): bool => $copy->clone_of === $dungeonRoute->public_key && $copy->dungeon_id === $dungeonRoute->dungeon_id);

        return $own->first(static fn(DungeonRoute $copy): bool => in_array($copy->published_state_id, DungeonRoute::OPEN_TO_TEAM_PUBLISHED_STATE_IDS, true)) ??
            $own->first(static fn(DungeonRoute $copy): bool => $copy->isOwnedByUser($user));
    }
}
