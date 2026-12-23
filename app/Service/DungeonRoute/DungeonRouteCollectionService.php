<?php

namespace App\Service\DungeonRoute;

use App\Http\Controllers\Traits\ChangesDungeonRoute;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteCollection;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\Laratrust\Role;
use App\Models\PublishedState;
use App\Models\Season;
use App\Models\Team;
use App\Models\User;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteCollectionRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteCollectionRouteRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\SeasonRepositoryInterface;
use App\Repositories\Interfaces\TeamUserRepositoryInterface;
use App\Service\DungeonRoute\Dtos\DungeonRouteCollectionGroup;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class DungeonRouteCollectionService implements DungeonRouteCollectionServiceInterface
{
    use ChangesDungeonRoute;

    private const int OVERVIEW_RANK_CURRENT_SEASON = 0;
    private const int OVERVIEW_RANK_FREE_FORM      = 1;
    private const int OVERVIEW_RANK_OTHER_SEASON   = 2;

    public function __construct(
        private readonly SeasonServiceInterface                         $seasonService,
        private readonly SeasonRepositoryInterface                      $seasonRepository,
        private readonly DungeonRouteCollectionRepositoryInterface      $dungeonRouteCollectionRepository,
        private readonly DungeonRouteCollectionRouteRepositoryInterface $dungeonRouteCollectionRouteRepository,
        private readonly DungeonRouteRepositoryInterface                $dungeonRouteRepository,
        private readonly TeamUserRepositoryInterface                    $teamUserRepository,
    ) {
    }

    public function getAddBlockedReason(
        DungeonRouteCollection $dungeonRouteCollection,
        DungeonRoute           $dungeonRoute,
        int                    $routeCount,
        int                    $dungeonRouteCountForDungeon,
    ): ?string {
        $mappingVersion = $dungeonRoute->mappingVersion;

        if ($mappingVersion === null || !$dungeonRouteCollection->gameVersion->canUseMappingVersion($mappingVersion)) {
            return self::ADD_BLOCKED_GAME_VERSION;
        }

        if (!$dungeonRouteCollection->mayContainDungeonRoute($dungeonRoute)) {
            return self::ADD_BLOCKED_SEASON;
        }

        if ($routeCount >= DungeonRouteCollection::MAX_ROUTES) {
            return self::ADD_BLOCKED_FULL;
        }

        if ($dungeonRouteCountForDungeon >= DungeonRouteCollection::MAX_ROUTES_PER_DUNGEON) {
            return self::ADD_BLOCKED_DUNGEON_FULL;
        }

        return null;
    }

    public function getDungeonRoutesOverDungeonLimit(Collection $dungeonRoutes, Collection $keptDungeonRoutes): Collection
    {
        /** @var array<int, int> $dungeonRouteCounts Keyed by dungeon id. */
        $dungeonRouteCounts = $keptDungeonRoutes->countBy('dungeon_id')->all();

        return $dungeonRoutes->filter(static function (DungeonRoute $dungeonRoute) use (&$dungeonRouteCounts): bool {
            $dungeonRouteCounts[$dungeonRoute->dungeon_id] = ($dungeonRouteCounts[$dungeonRoute->dungeon_id] ?? 0) + 1;

            return $dungeonRouteCounts[$dungeonRoute->dungeon_id] > DungeonRouteCollection::MAX_ROUTES_PER_DUNGEON;
        });
    }

    public function addDungeonRoutes(DungeonRouteCollection $dungeonRouteCollection, Collection $dungeonRoutes): Collection
    {
        try {
            return $this->addDungeonRoutesUnderLock($dungeonRouteCollection, $dungeonRoutes);
        } catch (UniqueConstraintViolationException) {
            // The membership recheck inside the lock already covers the ordinary race; retrying once more covers
            // a duplicate insert that still slips past it, since the retry's own recheck then excludes it while
            // still storing the rest of the batch
            return $this->addDungeonRoutesUnderLock($dungeonRouteCollection, $dungeonRoutes);
        }
    }

    public function filterMatchingDungeonRoutes(GameVersion $gameVersion, ?Season $season, Collection $dungeonRoutes): Collection
    {
        $kind = new DungeonRouteCollection([
            'game_version_id' => $gameVersion->id,
            'season_id'       => $season?->id,
        ]);

        return $dungeonRoutes
            ->filter(static fn(DungeonRoute $dungeonRoute): bool => $kind->mayContainDungeonRoute($dungeonRoute))
            ->values();
    }

    public function filterDuplicatableDungeonRoutes(GameVersion $gameVersion, ?Season $season, Collection $dungeonRoutes): Collection
    {
        $matchingDungeonRoutes = $this->filterMatchingDungeonRoutes($gameVersion, $season, $dungeonRoutes);

        return $matchingDungeonRoutes
            ->diffKeys($this->getDungeonRoutesOverDungeonLimit($matchingDungeonRoutes, collect()))
            ->take(DungeonRouteCollection::MAX_ROUTES)
            ->values();
    }

    public function getDungeonRouteGroups(DungeonRouteCollection $dungeonRouteCollection, Collection $dungeonRoutes): Collection
    {
        $season = $dungeonRouteCollection->season;

        return $this->groupPerDungeon(
            $dungeonRouteCollection->isSeasonSet() && $season !== null ? $season->dungeons : collect(),
            $dungeonRoutes->values(),
        );
    }

    public function getEditSections(
        GameVersion $gameVersion,
        ?Season     $season,
        Collection  $ownDungeonRoutes,
        Collection  $memberDungeonRoutes,
    ): Collection {
        $kind = new DungeonRouteCollection([
            'game_version_id' => $gameVersion->id,
            'season_id'       => $season?->id,
        ]);

        $selectableDungeonRoutes = $memberDungeonRoutes
            ->concat($ownDungeonRoutes->filter(static fn(DungeonRoute $dungeonRoute): bool => $kind->mayContainDungeonRoute($dungeonRoute)))
            ->unique('id')
            ->values();

        if ($season === null) {
            return collect([new DungeonRouteCollectionGroup(null, $selectableDungeonRoutes)]);
        }

        return $this->groupPerDungeon($season->dungeons, $selectableDungeonRoutes);
    }

    public function getCoveredDungeonCount(DungeonRouteCollection $dungeonRouteCollection, Collection $dungeonRoutes): int
    {
        $coveredDungeonIds = $dungeonRoutes->pluck('dungeon_id')->unique();

        $season = $dungeonRouteCollection->season;
        if ($dungeonRouteCollection->isSeasonSet() && $season !== null) {
            $coveredDungeonIds = $coveredDungeonIds->intersect($season->dungeons->pluck('id'));
        }

        return $coveredDungeonIds->count();
    }

    public function getTileContents(Collection $dungeonRouteCollections, ?User $viewer): array
    {
        $dungeonRoutes        = collect();
        $coveredDungeonCounts = collect();
        $viewerTeamIds        = $viewer === null || $dungeonRouteCollections->isEmpty() ? [] : $this->teamUserRepository->getTeamIdsByUserId($viewer->id);

        foreach ($dungeonRouteCollections as $dungeonRouteCollection) {
            $viewableDungeonRoutes = $dungeonRouteCollection->getViewableDungeonRoutes($viewer, $viewerTeamIds);

            $dungeonRoutes->put($dungeonRouteCollection->id, $viewableDungeonRoutes);
            $coveredDungeonCounts->put(
                $dungeonRouteCollection->id,
                $this->getCoveredDungeonCount($dungeonRouteCollection, $viewableDungeonRoutes),
            );
        }

        return [
            'dungeonRoutes'        => $dungeonRoutes,
            'coveredDungeonCounts' => $coveredDungeonCounts,
        ];
    }

    public function getTeamCollections(Team $team, User $viewer, GameServerRegion $region): Collection
    {
        // DungeonRouteCollection::mayUserView() for the team state, asked once instead of for every collection
        if (!$team->isUserMember($viewer) && !$viewer->hasRole(Role::ROLE_ADMIN)) {
            return collect();
        }

        return $this->sortForOverview($this->dungeonRouteCollectionRepository->getPublishedToTeam($team), $region);
    }

    public function sortForOverview(Collection $dungeonRouteCollections, GameServerRegion $region): Collection
    {
        return $dungeonRouteCollections
            ->sortBy([
                fn(DungeonRouteCollection $a, DungeonRouteCollection $b): int => $this->getOverviewRank($a, $region) <=> $this->getOverviewRank($b, $region),
                static fn(DungeonRouteCollection $a, DungeonRouteCollection $b): int => $b->updated_at <=> $a->updated_at,
            ])
            ->values();
    }

    public function getSelectableSeasons(GameVersion $gameVersion): Collection
    {
        if (!$gameVersion->has_seasons) {
            return collect();
        }

        return $this->seasonRepository->getActiveSeasonsForExpansion($gameVersion->expansion);
    }

    public function getCurrentSeason(GameVersion $gameVersion, GameServerRegion $region): ?Season
    {
        if (!$gameVersion->has_seasons) {
            return null;
        }

        return $this->seasonService->getCurrentSeason($region, $gameVersion->expansion);
    }

    private function getOverviewRank(DungeonRouteCollection $dungeonRouteCollection, GameServerRegion $region): int
    {
        if (!$dungeonRouteCollection->isSeasonSet()) {
            return self::OVERVIEW_RANK_FREE_FORM;
        }

        $currentSeason = $this->getCurrentSeason($dungeonRouteCollection->gameVersion, $region);

        return $currentSeason !== null && $currentSeason->id === $dungeonRouteCollection->season_id
            ? self::OVERVIEW_RANK_CURRENT_SEASON
            : self::OVERVIEW_RANK_OTHER_SEASON;
    }

    /**
     * One group per pool dungeon, in pool order and empty ones included, followed by one group per other dungeon the
     * routes are for, in order of first appearance.
     *
     * @param  Collection<int, Dungeon>                     $poolDungeons
     * @param  Collection<int, DungeonRoute>                $dungeonRoutes
     * @return Collection<int, DungeonRouteCollectionGroup>
     */
    private function groupPerDungeon(Collection $poolDungeons, Collection $dungeonRoutes): Collection
    {
        $dungeonRoutesPerDungeon = $dungeonRoutes->groupBy('dungeon_id');
        $poolDungeonIds          = $poolDungeons->pluck('id')->all();

        $poolGroups = $poolDungeons->map(static fn(Dungeon $dungeon): DungeonRouteCollectionGroup => new DungeonRouteCollectionGroup(
            $dungeon,
            $dungeonRoutesPerDungeon->get($dungeon->id, collect())->values(),
        ));

        $otherGroups = $dungeonRoutesPerDungeon
            ->reject(static fn(Collection $group, int $dungeonId): bool => in_array($dungeonId, $poolDungeonIds, true))
            ->map(static fn(Collection $group): DungeonRouteCollectionGroup => new DungeonRouteCollectionGroup(
                $group->firstOrFail()->dungeon,
                $group->values(),
            ));

        return $poolGroups->concat($otherGroups->values())->values();
    }

    public function getRoutesLessVisibleThanCollection(DungeonRouteCollection $dungeonRouteCollection): Collection
    {
        return DungeonRoute::query()
            ->join('dungeon_route_collection_routes', 'dungeon_route_collection_routes.dungeon_route_id', '=', 'dungeon_routes.id')
            ->where('dungeon_route_collection_routes.dungeon_route_collection_id', $dungeonRouteCollection->id)
            ->whereIn(
                'dungeon_routes.published_state_id',
                PublishedState::getLessVisibleThan($dungeonRouteCollection->getPublishedStateName())
                    ->map(static fn(string $publishedState): int => PublishedState::ALL[$publishedState]),
            )
            ->select('dungeon_routes.*')
            ->with(['team', 'dungeon'])
            ->get();
    }

    public function filterRoutesRaisableToCollection(
        DungeonRouteCollection $dungeonRouteCollection,
        Collection             $dungeonRoutes,
        User                   $user,
    ): Collection {
        $publishedState = $dungeonRouteCollection->getPublishedStateName();
        $isAdmin        = $user->hasRole(Role::ROLE_ADMIN);

        // Cheapest checks first: the publish policy loads every enemy and pull of the route
        return $dungeonRoutes->filter(static fn(DungeonRoute $dungeonRoute): bool => ($isAdmin || $dungeonRoute->isOwnedByUser($user)) &&
            // A team-published route is only visible to the route's own team, so only the collection's team counts
            ($publishedState !== PublishedState::TEAM || ($dungeonRouteCollection->team_id !== null && $dungeonRoute->team_id === $dungeonRouteCollection->team_id)) &&
            PublishedState::getAvailablePublishedStates($dungeonRoute, $user)->contains($publishedState) &&
            Gate::forUser($user)->allows('publish', [$dungeonRoute, $publishedState]))->values();
    }

    public function raiseRoutesToCollection(DungeonRouteCollection $dungeonRouteCollection, Collection $dungeonRoutes): void
    {
        $publishedState = $dungeonRouteCollection->getPublishedStateName();

        DB::transaction(function () use ($dungeonRoutes, $publishedState): void {
            foreach ($dungeonRoutes as $dungeonRoute) {
                $beforeDungeonRoute = clone $dungeonRoute;

                $dungeonRoute->published_state_id = PublishedState::ALL[$publishedState];
                if ($publishedState === PublishedState::WORLD) {
                    $dungeonRoute->published_at = now();
                }
                $dungeonRoute->save();

                $this->dungeonRouteChanged($dungeonRoute, $beforeDungeonRoute, $dungeonRoute);
            }
        });
    }

    /**
     * @param  Collection<int, DungeonRoute>      $dungeonRoutes
     * @return Collection<int, DungeonRoute>
     * @throws ValidationException
     * @throws UniqueConstraintViolationException
     */
    private function addDungeonRoutesUnderLock(DungeonRouteCollection $dungeonRouteCollection, Collection $dungeonRoutes): Collection
    {
        return DB::transaction(function () use ($dungeonRouteCollection, $dungeonRoutes): Collection {
            // Serialises concurrent adds to one collection, so two requests that each fit cannot overshoot the cap together
            $this->dungeonRouteCollectionRepository->lockForUpdate($dungeonRouteCollection);

            // Validation ran before the lock, so a concurrent request may have added some of these routes since
            $existingDungeonRouteIds = $this->dungeonRouteCollectionRouteRepository->getDungeonRouteIds($dungeonRouteCollection);
            $dungeonRoutes           = $dungeonRoutes->whereNotIn('id', $existingDungeonRouteIds)->values();

            if ($existingDungeonRouteIds->count() + $dungeonRoutes->count() > DungeonRouteCollection::MAX_ROUTES) {
                throw ValidationException::withMessages([
                    'dungeon_routes' => __('validation.custom.collection_dungeon_routes.max', ['max' => DungeonRouteCollection::MAX_ROUTES]),
                ]);
            }

            $keptDungeonRoutes     = $this->dungeonRouteRepository->getIdAndDungeonIdByIds($existingDungeonRouteIds);
            $overLimitDungeonRoute = $this->getDungeonRoutesOverDungeonLimit($dungeonRoutes, $keptDungeonRoutes)->first();
            if ($overLimitDungeonRoute !== null) {
                throw ValidationException::withMessages([
                    'dungeon_routes' => __('validation.custom.collection_dungeon_routes.max_dungeon', [
                        'max'     => DungeonRouteCollection::MAX_ROUTES_PER_DUNGEON,
                        'dungeon' => __($overLimitDungeonRoute->dungeon->name),
                    ]),
                ]);
            }

            $nextOrder = $this->dungeonRouteCollectionRouteRepository->getMaxOrder($dungeonRouteCollection) + 1;

            foreach ($dungeonRoutes as $index => $dungeonRoute) {
                $this->dungeonRouteCollectionRouteRepository->create([
                    'dungeon_route_collection_id' => $dungeonRouteCollection->id,
                    'dungeon_route_id'            => $dungeonRoute->id,
                    'order'                       => $nextOrder + $index,
                ]);
            }

            $this->dungeonRouteCollectionRepository->touchUpdatedAt($dungeonRouteCollection);

            return $dungeonRoutes;
        });
    }
}
