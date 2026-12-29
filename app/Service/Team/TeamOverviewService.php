<?php

namespace App\Service\Team;

use App\Logic\Structs\KeyLevelRange;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Season;
use App\Models\Team;
use App\Models\Team\TeamAgreedRoute;
use App\Models\Team\TeamLineup;
use App\Models\Team\TeamLineupSlot;
use App\Models\User;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\Mapping\MappingVersionRepositoryInterface;
use App\Repositories\Interfaces\Team\TeamAgreedRouteRepositoryInterface;
use App\Service\Team\Dtos\TeamAgreedRouteContinuation;
use App\Service\Team\Dtos\TeamAgreedRouteCoverage;
use App\Service\Team\Dtos\TeamOverview;
use App\Service\Team\Dtos\TeamOverviewChoice;
use App\Service\Team\Enums\TeamOverviewNotice;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Override;

class TeamOverviewService implements TeamOverviewServiceInterface
{
    public function __construct(
        private readonly TeamAgreedRouteServiceInterface             $teamAgreedRouteService,
        private readonly TeamAgreedRouteContinuationServiceInterface $teamAgreedRouteContinuationService,
        private readonly TeamLineupServiceInterface                  $teamLineupService,
        private readonly TeamAgreedRouteRepositoryInterface          $teamAgreedRouteRepository,
        private readonly DungeonRouteRepositoryInterface             $dungeonRouteRepository,
        private readonly MappingVersionRepositoryInterface           $mappingVersionRepository,
    ) {
    }

    #[Override]
    public function getOverview(
        Team               $team,
        ?Season            $season,
        ?User              $user,
        TeamOverviewChoice $choice,
        TeamOverviewChoice $remembered,
    ): ?TeamOverview {
        $dungeons = $season?->dungeons()->with('expansion')->where('active', true)->get();
        if ($season === null || $dungeons === null || $dungeons->isEmpty()) {
            return null;
        }

        $lineups = $this->teamLineupService->getLineups($team);
        $lineup  = $this->findLineup($lineups, $choice) ??
            $this->findLineup($lineups, $remembered) ??
            $this->getDefaultLineup($lineups, $user);
        $coverage = $this->teamAgreedRouteService->getCoverage($team, $lineup, $dungeons->modelKeys());

        $dungeonRouteCounts = $this->dungeonRouteRepository->getOpenToTeamCountsByDungeonId($team->id);
        $dungeon            = $dungeons->firstWhere('slug', $choice->dungeon) ??
            $dungeons->firstWhere('slug', $remembered->dungeon) ??
            $dungeons->first(static fn(Dungeon $dungeon): bool => $coverage->get($dungeon->id, collect())->isNotEmpty()) ??
            $dungeons->first(static fn(Dungeon $dungeon): bool => $dungeonRouteCounts->has($dungeon->id)) ??
            $dungeons->firstOrFail();

        $dungeonCoverage = $coverage->get($dungeon->id, collect());

        $dungeonRoutes = $this->getDungeonRoutes($team, $dungeon, $dungeonCoverage);
        $agreedRoutes  = $this->teamAgreedRouteRepository->getByDungeonIds($team->id, $lineup?->id, $dungeons->modelKeys());

        return new TeamOverview(
            $season,
            $dungeonRouteCounts,
            $lineups,
            $lineup,
            $dungeons,
            $dungeon,
            $this->clampLevel($season, $choice->level ?? $remembered->level ?? $dungeonCoverage->first()?->levels->min ?? $season->key_level_min),
            $coverage,
            $dungeonRoutes,
            $this->getProposedLevels($season, $dungeonRoutes, $dungeonCoverage),
            $agreedRoutes,
            $this->getContinuations($team, $season, $user, $dungeonCoverage),
            array_values(array_filter([
                $choice->lineup !== null && $this->findLineup($lineups, $choice) === null ? TeamOverviewNotice::LineupGone : null,
                $choice->dungeon !== null && $dungeon->slug !== $choice->dungeon ? TeamOverviewNotice::DungeonNotInSeason : null,
                $choice->level !== null && $this->clampLevel($season, $choice->level) !== $choice->level ? TeamOverviewNotice::LevelNotInSeason : null,
            ])),
            $dungeonRouteCounts->isNotEmpty() && $agreedRoutes->isEmpty() && !$this->teamAgreedRouteRepository->exists(['team_id' => $team->id]),
        );
    }

    /**
     * @param  Collection<int, TeamAgreedRouteCoverage>     $dungeonCoverage
     * @return Collection<int, TeamAgreedRouteContinuation> By agreed route id
     */
    private function getContinuations(Team $team, Season $season, ?User $user, Collection $dungeonCoverage): Collection
    {
        if ($user === null || Gate::forUser($user)->denies('manage-agreed-routes', $team)) {
            return collect();
        }

        return $this->teamAgreedRouteContinuationService->getContinuations(
            $team,
            $user,
            $season,
            $dungeonCoverage->map(static fn(TeamAgreedRouteCoverage $coverage): TeamAgreedRoute => $coverage->agreedRoute)->unique('id'),
        );
    }

    /**
     * @param Collection<int, TeamLineup> $lineups
     */
    private function findLineup(Collection $lineups, TeamOverviewChoice $choice): ?TeamLineup
    {
        return $lineups->first(static fn(TeamLineup $lineup): bool => (string)$lineup->id === $choice->lineup);
    }

    /**
     * The first lineup the user plays in, else the first one.
     *
     * @param Collection<int, TeamLineup> $lineups
     */
    private function getDefaultLineup(Collection $lineups, ?User $user): ?TeamLineup
    {
        return $lineups->first(static fn(TeamLineup $lineup): bool => $user !== null && $lineup->slots
            ->contains(static fn(TeamLineupSlot $slot): bool => $slot->user_id === $user->id)) ?? $lineups->first();
    }

    private function clampLevel(Season $season, int $keyLevel): int
    {
        return min(max($keyLevel, $season->key_level_min), $season->key_level_max);
    }

    /**
     * The levels a route is made for. Left out are the routes that are agreed on already, and those for no level of the
     * season: for them the level somebody is looking at is the better guess.
     *
     * @param  Collection<int, DungeonRoute>            $dungeonRoutes
     * @param  Collection<int, TeamAgreedRouteCoverage> $dungeonCoverage
     * @return Collection<int, KeyLevelRange>           By route id
     */
    private function getProposedLevels(Season $season, Collection $dungeonRoutes, Collection $dungeonCoverage): Collection
    {
        return $dungeonRoutes
            ->reject(static fn(DungeonRoute $dungeonRoute): bool => $dungeonCoverage
                ->contains(static fn(TeamAgreedRouteCoverage $coverage): bool => $coverage->agreedRoute->dungeon_route_id === $dungeonRoute->id))
            ->mapWithKeys(fn(DungeonRoute $dungeonRoute): array => [
                $dungeonRoute->id => $this->teamAgreedRouteService->getDefaultLevels($dungeonRoute, $season),
            ])
            ->filter(static fn(KeyLevelRange $levels): bool => $levels->min <= $levels->max);
    }

    /**
     * @param  Collection<int, TeamAgreedRouteCoverage> $dungeonCoverage
     * @return Collection<int, DungeonRoute>            The agreed ones first; lowest levels first
     */
    private function getDungeonRoutes(Team $team, Dungeon $dungeon, Collection $dungeonCoverage): Collection
    {
        $dungeonRoutes = $this->dungeonRouteRepository->getOpenToTeamForCards($team->id, $dungeon->id);

        // Every card asks its mapping version whether it is the latest, which is a query for each of them
        $latestMappingVersionIds = $this->mappingVersionRepository->getNewestPerGameVersion($dungeon->id)->pluck('id');
        foreach ($dungeonRoutes as $dungeonRoute) {
            $dungeonRoute->mappingVersion?->setIsLatestForDungeon($latestMappingVersionIds->contains($dungeonRoute->mapping_version_id));
        }

        $agreedPositions = $dungeonCoverage
            ->map(static fn(TeamAgreedRouteCoverage $coverage): int => $coverage->agreedRoute->dungeon_route_id)
            ->unique()
            ->values()
            ->flip();

        return $dungeonRoutes
            ->sortBy(static fn(DungeonRoute $dungeonRoute): array => [
                $agreedPositions->get($dungeonRoute->id, PHP_INT_MAX),
                $dungeonRoute->level_min,
                $dungeonRoute->level_max,
                $dungeonRoute->id,
            ])
            ->values();
    }
}
