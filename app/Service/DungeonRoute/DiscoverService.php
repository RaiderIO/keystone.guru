<?php

namespace App\Service\DungeonRoute;

use App\Models\AffixGroup\AffixGroupBase;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\PublishedState;
use App\Models\Season;
use App\Models\SeasonDungeon;
use App\Service\Cache\Traits\RemembersToFile;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Override;

class DiscoverService extends BaseDiscoverService
{
    use RemembersToFile;

    /** The group of a list that is not grouped by anything. */
    private const string SINGLE_GROUP = 'all';

    private function getCacheKey(string $key): string
    {
        $this->ensureGameVersion();

        if ($this->season !== null) {
            return sprintf('discover:route_ids:%s:season-%d-%d:t-%d:%s:%d', $this->getGameVersion()->key, $this->season->index, $this->season->id, $this->excludeTeam?->id ?? 0, $key, $this->limit); // @phpstan-ignore nullsafe.neverNull
        } elseif ($this->expansion !== null) {
            return sprintf('discover:route_ids:expansion-%s:t-%d:%s:%d', $this->expansion->key, $this->excludeTeam?->id ?? 0, $key, $this->limit); // @phpstan-ignore nullsafe.neverNull
        } else {
            return sprintf('discover:route_ids:%s:t-%d:%s:%d', $this->getGameVersion()->key, $this->excludeTeam?->id ?? 0, $key, $this->limit); // @phpstan-ignore nullsafe.neverNull
        }
    }

    private function getLocalCacheDuration(): int
    {
        return 3600 + random_int(0, 1800); // 1 hour + random offset up to 30 minutes, so not all caches expire at the same time
    }

    /**
     * The cache key does not encode the builder closure, so a closure-scoped query (e.g. an offset) is never cached.
     */
    private function isLocalCacheEnabled(): bool
    {
        return $this->closure === null && $this->cacheService->isCacheEnabled();
    }

    /**
     * Gets a builder that provides a template for popular routes. It selects ids only, see readRoutes().
     * @return Builder<DungeonRoute>
     */
    private function popularBuilder(?int $limit = null): Builder
    {
        $this->ensureGameVersion();

        $expansion = $this->expansion ?? $this->getGameVersion()->expansion;
//        $currentSeasonAffixGroups = collect();
//        // Grab affixes from either the set season, the current season of the expansion, or otherwise empty
//        if ($expansion !== null) {
//            $currentSeasonAffixGroups = $this->season?->affixGroups ??
//                // This can cause issues when we're in between seasons between different regions, but a minor issue
//                $this->expansionService->getCurrentSeason($expansion)?->affixGroups ??
//                collect();
//        }

        return DungeonRoute::query()
            ->select('dungeon_routes.id')
            ->limit($limit ?? $this->limit)
            ->when($this->closure !== null, $this->closure)
            // This query makes sure that routes which are 'catch all' for affixes drop down since they aren't as specific
            // as routes who only have say 1 or 2 affixes assigned to them.
            // It also applies a big penalty for routes that do not belong to the current season
//            ->when($currentSeasonAffixGroups->isNotEmpty(), static function (Builder $builder) use (
//                $currentSeasonAffixGroups
//            ) {
//            })
            ->join('dungeons', 'dungeons.id', 'dungeon_routes.dungeon_id')
            ->join('mapping_versions', 'mapping_versions.id', 'dungeon_routes.mapping_version_id')
            // Order by affix group ID in case of old seasons where all weightedPopularity will end up being 0.
            // We want the most recent season's routes showing up for this if possible
            //            ->joinSub(
            //                DungeonRouteAffixGroup::query()
            //                    ->selectRaw('dungeon_route_id, MAX(affix_group_id)')
            //                    ->groupBy('dungeon_route_id'),
            //                'ag', static function (JoinClause $joinClause) {
            //                $joinClause->on('ag.dungeon_route_id', '=', 'dungeon_routes.id');
            //            })
            ->when($this->season === null, function (Builder $builder) {
                if ($this->expansion !== null) {
                    $builder->where('dungeons.expansion_id', $this->expansion->id);
                } else {
                    $this->gameVersionRepository->whereMappingVersionIsUsable($this->getGameVersion(), $builder);
                }
                $builder->orderBy('dungeon_routes.popularity', 'desc');
            })
            ->when($this->season !== null, function (Builder $builder) {
                $builder
                    ->selectRaw(
                        '
                            `dungeon_routes`.`popularity` * IF(`dungeon_routes`.`season_id` = ?, 1, CAST(? AS DECIMAL(10, 4))) as weightedPopularity',
                        [
                            $this->season?->id,
                            (float)config('keystoneguru.discover.service.popular_wrong_season_penalty'),
                        ],
                    )
                    ->orderBy('weightedPopularity', 'desc');
                $this->whereDungeonInSeason($builder);
            })
            ->when($this->excludeTeam !== null, function (Builder $builder) {
                $builder->where(function (Builder $builder) {
                    $builder->where('dungeon_routes.team_id', '!=', $this->excludeTeam?->id)
                        ->orWhereNull('dungeon_routes.team_id');
                });
            })
            ->where('dungeons.active', true)
            ->where('dungeon_routes.published_state_id', PublishedState::ALL[PublishedState::WORLD])
            ->whereNull('dungeon_routes.expires_at')
            ->whereRaw('IF(dungeon_routes.teeming, dungeon_routes.enemy_forces >= mapping_versions.enemy_forces_required_teeming,
                                    dungeon_routes.enemy_forces >= mapping_versions.enemy_forces_required)')
//            ->where('dungeon_routes.demo', false)
            ->orderBy('dungeon_routes.id', 'desc');
    }

    /**
     * Gets a builder that provides a template for new routes. It selects ids only, see readRoutes().
     * @return Builder<DungeonRoute>
     */
    private function newBuilder(): Builder
    {
        $this->ensureGameVersion();

        return DungeonRoute::query()->limit($this->limit)
            ->when($this->closure !== null, $this->closure)
            ->select('dungeon_routes.id')
            ->join('dungeons', 'dungeons.id', 'dungeon_routes.dungeon_id')
            ->join('mapping_versions', 'mapping_versions.id', 'dungeon_routes.mapping_version_id')
            ->when($this->season === null, function (Builder $builder) {
                if ($this->expansion !== null) {
                    $builder->where('dungeons.expansion_id', $this->expansion->id);
                } else {
                    $this->gameVersionRepository->whereMappingVersionIsUsable($this->getGameVersion(), $builder);
                }
            })
            ->when($this->season !== null, $this->whereDungeonInSeason(...))
            ->where('dungeons.active', true)
            ->where('dungeon_routes.published_state_id', PublishedState::ALL[PublishedState::WORLD])
            ->whereNull('dungeon_routes.expires_at')
            ->whereRaw('IF(dungeon_routes.teeming, dungeon_routes.enemy_forces >= mapping_versions.enemy_forces_required_teeming,
                                    dungeon_routes.enemy_forces >= mapping_versions.enemy_forces_required)')
//            ->where('dungeon_routes.demo', false)
            ->orderBy('published_at', 'desc')
            ->orderBy('dungeon_routes.id', 'desc');
    }

    /**
     * Adds a penalty to the affix group count - more affixes assigned to your route will cause it to drop in popularity
     * to prevent having routes assigned to every affix from always dominating the rankings
     * @param  Builder<DungeonRoute> $builder
     * @return Builder<DungeonRoute>
     */
    private function applyAffixGroupCountPenalty(Builder $builder): Builder
    {
        return $builder
            ->selectRaw(
                'dungeon_routes.popularity * (13 - (
                    SELECT COUNT(*)
                    FROM dungeon_route_affix_groups
                    WHERE dungeon_route_id = `dungeon_routes`.`id`
                )) as weightedPopularity',
            )
            ->reorder()
            ->orderByRaw('weightedPopularity DESC')
            ->groupBy('dungeon_routes.id');
    }

    /**
     * A subquery instead of a join, so that a route is never matched twice and paginate() can count without grouping.
     *
     * @param Builder<DungeonRoute> $builder
     */
    private function whereDungeonInSeason(Builder $builder): void
    {
        $builder->whereIn(
            'dungeon_routes.dungeon_id',
            SeasonDungeon::query()->select('dungeon_id')->where('season_id', $this->season?->id),
        );
    }

    /**
     * The builders sort every route they match. With whole rows in that sort MySQL takes about three times as long as
     * with only the ids, so the rows are read afterwards, for the routes that made the list.
     *
     * A cached list can name a route that is no longer listed for everyone; it is left out here. A card that comes from
     * the card cache reads no relation of its route, so the routes come without any. The first card that does render
     * loads each relation it reads for all of these routes at once.
     *
     * @param  array<int, int>                       $routeIds
     * @return EloquentCollection<int, DungeonRoute> By id.
     */
    private function readRoutes(array $routeIds): EloquentCollection
    {
        $dungeonRoutes = DungeonRoute::query()
            ->withCount('favorites')
            ->where('published_state_id', PublishedState::ALL[PublishedState::WORLD])
            ->whereNull('expires_at')
            ->findMany(array_unique($routeIds));

        return $dungeonRoutes->withRelationshipAutoloading()->keyBy('id');
    }

    /**
     * @param  EloquentCollection<int, DungeonRoute> $routesById
     * @param  list<int>                             $routeIds
     * @return EloquentCollection<int, DungeonRoute> In the order of the ids.
     */
    private function pickRoutes(EloquentCollection $routesById, array $routeIds): EloquentCollection
    {
        return new EloquentCollection(array_values(array_filter(
            array_map(static fn(int $routeId) => $routesById->get($routeId), $routeIds),
        )));
    }

    /**
     * Only the ids are cached, so that a route is always shown as it is now.
     *
     * @param  Closure(): array<string, list<int>> $queryRouteIds
     * @return array<string, list<int>>            Groups of route ids.
     */
    private function rememberRouteIds(string $cacheKey, Closure $queryRouteIds): array
    {
        return $this->rememberLocal($cacheKey, $this->getLocalCacheDuration(), fn() => $this->cacheService->rememberWhen(
            $this->closure === null,
            $cacheKey,
            $queryRouteIds,
            config('keystoneguru.discover.service.popular.ttl'),
        ), $this->isLocalCacheEnabled());
    }

    /**
     * Reads the routes of all the lists in one query. A cached list that names a route which may not be shown any more is
     * queried again, or it would stay short until it expires.
     *
     * @param  array<string, Closure(): array<string, list<int>>>                       $lists By cache key.
     * @return array<string, Collection<string, EloquentCollection<int, DungeonRoute>>> By cache key, grouped as the list is.
     */
    private function getLists(array $lists): array
    {
        $routeIdsByList = [];
        foreach ($lists as $cacheKey => $queryRouteIds) {
            $routeIdsByList[$cacheKey] = $this->rememberRouteIds($cacheKey, $queryRouteIds);
        }

        $routesById = $this->readRoutes(Arr::flatten($routeIdsByList));

        if ($this->isLocalCacheEnabled()) {
            $outdatedLists = array_filter(
                $routeIdsByList,
                static fn(array $groups) => array_diff(Arr::flatten($groups), $routesById->modelKeys()) !== [],
            );
            foreach (array_keys($outdatedLists) as $cacheKey) {
                $this->forgetLocal($cacheKey);
                $this->cacheService->unset($cacheKey);
                $routeIdsByList[$cacheKey] = $this->rememberRouteIds($cacheKey, $lists[$cacheKey]);
            }

            if ($outdatedLists !== []) {
                $routesById = $this->readRoutes(Arr::flatten($routeIdsByList));
            }
        }

        return array_map(
            fn(array $groups) => collect($groups)->map(fn(array $routeIds) => $this->pickRoutes($routesById, $routeIds)),
            $routeIdsByList,
        );
    }

    /**
     * @param  Closure(): Builder<DungeonRoute>      $getBuilder
     * @return EloquentCollection<int, DungeonRoute>
     */
    private function getList(string $cacheKey, Closure $getBuilder): EloquentCollection
    {
        return $this->getLists([$cacheKey => $this->asSingleGroup($getBuilder)])[$cacheKey][self::SINGLE_GROUP];
    }

    /**
     * @param  Closure(): Builder<DungeonRoute>    $getBuilder
     * @return Closure(): array<string, list<int>>
     */
    private function asSingleGroup(Closure $getBuilder): Closure
    {
        return fn() => [self::SINGLE_GROUP => $this->queryRouteIds($getBuilder())];
    }

    /**
     * @param  Builder<DungeonRoute> $builder
     * @return list<int>
     */
    private function queryRouteIds(Builder $builder): array
    {
        return array_values($builder->pluck('id')->all());
    }

    /**
     * @param  Closure(Dungeon): Builder<DungeonRoute> $getBuilder
     * @return array<string, list<int>>                By the translation key of the dungeon's name: the list is cached for every locale.
     */
    private function queryRouteIdsByDungeon(Closure $getBuilder): array
    {
        /** @var Collection<int, Dungeon> $activeDungeons */
        $activeDungeons = ($this->season !== null ? $this->season->dungeons() : ($this->expansion ?? $this->getGameVersion()->expansion)->dungeonsAndRaids())->active()->get();

        return $activeDungeons
            ->mapWithKeys(fn(Dungeon $dungeon) => [$dungeon->name => $this->queryRouteIds($getBuilder($dungeon))])
            ->all();
    }

    /**
     * @param  Collection<string, EloquentCollection<int, DungeonRoute>> $routesByDungeonName By the translation key of the name.
     * @return Collection<string, EloquentCollection<int, DungeonRoute>> By the name.
     */
    private function translateDungeonNames(Collection $routesByDungeonName): Collection
    {
        return $routesByDungeonName->mapWithKeys(static fn(EloquentCollection $dungeonRoutes, string $name) => [__($name) => $dungeonRoutes]);
    }

    private function getPopularGroupedByDungeonCacheKey(int $routesPerDungeon): string
    {
        return $this->getCacheKey(sprintf('grouped_by_dungeon_%d:popular', $routesPerDungeon));
    }

    /**
     * @return array<string, list<int>> See queryRouteIdsByDungeon().
     */
    private function queryPopularRouteIdsByDungeon(int $routesPerDungeon): array
    {
        return $this->queryRouteIdsByDungeon(
            fn(Dungeon $dungeon) => $this->popularBuilder($routesPerDungeon)->where('dungeon_routes.dungeon_id', $dungeon->id),
        );
    }

    private function getRoutesPerDungeon(): int
    {
        return (int)config('keystoneguru.discover.limits.per_dungeon');
    }

    /**
     * {@inheritDoc}
     */
    #[Override]
    public function overview(): array
    {
        $newCacheKey     = $this->getCacheKey('new');
        $popularCacheKey = $this->getPopularGroupedByDungeonCacheKey($this->getRoutesPerDungeon());

        $lists = $this->getLists([
            $newCacheKey     => $this->asSingleGroup($this->newBuilder(...)),
            $popularCacheKey => fn() => $this->queryPopularRouteIdsByDungeon($this->getRoutesPerDungeon()),
        ]);

        return [
            'new'     => $lists[$newCacheKey][self::SINGLE_GROUP],
            'popular' => $this->translateDungeonNames($lists[$popularCacheKey]),
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function popular(): Collection
    {
        return $this->getList($this->getCacheKey('popular'), fn() => $this->popularBuilder());
    }

    /**
     * {@inheritDoc}
     */
    public function popularGroupedByDungeon(?int $routesPerDungeon = null): Collection
    {
        $routesPerDungeon ??= $this->getRoutesPerDungeon();
        $cacheKey = $this->getPopularGroupedByDungeonCacheKey($routesPerDungeon);

        return $this->translateDungeonNames(
            $this->getLists([$cacheKey => fn() => $this->queryPopularRouteIdsByDungeon($routesPerDungeon)])[$cacheKey],
        );
    }

    /**
     * {@inheritDoc}
     */
    public function popularByAffixGroup(AffixGroupBase $affixGroup): Collection
    {
        return $this->getList(
            $this->getCacheKey(sprintf('affix_group_%d:popular', $affixGroup->id)),
            fn() => $this->applyAffixGroupCountPenalty(
                $this->popularBuilder()
                    ->join('dungeon_route_affix_groups', 'dungeon_routes.id', '=', 'dungeon_route_affix_groups.dungeon_route_id')
                    ->where('dungeon_route_affix_groups.affix_group_id', $affixGroup->id),
            ),
        );
    }

    /**
     * {@inheritDoc}
     */
    public function popularGroupedByDungeonByAffixGroup(AffixGroupBase $affixGroup): Collection
    {
        $cacheKey         = $this->getCacheKey(sprintf('grouped_by_dungeon:affix_group_%d:popular', $affixGroup->id));
        $routesPerDungeon = $this->getRoutesPerDungeon();

        return $this->translateDungeonNames($this->getLists([
            $cacheKey => fn() => $this->queryRouteIdsByDungeon(
                fn(Dungeon $dungeon) => $this->popularByDungeonAndAffixGroupBuilder($dungeon, $affixGroup, $routesPerDungeon),
            ),
        ])[$cacheKey]);
    }

    /**
     * {@inheritDoc}
     */
    public function popularByDungeon(Dungeon $dungeon): Collection
    {
        return $this->getList(
            $this->getCacheKey(sprintf('%s:popular', $dungeon->key)),
            fn() => $this->popularBuilder()->where('dungeon_routes.dungeon_id', $dungeon->id),
        );
    }

    /**
     * {@inheritDoc}
     */
    public function popularByDungeonPaginated(Dungeon $dungeon, int $perPage): LengthAwarePaginator
    {
        // Deliberately uncached: pagination is offset-based while the discover cache key only encodes
        // the limit, so paged fetches would collide. paginate()'s forPage() overrides the builder's limit.
        $paginator = $this->popularBuilder()
            ->where('dungeon_routes.dungeon_id', $dungeon->id)
            ->paginate($perPage);
        $routeIds = array_values($paginator->getCollection()->pluck('id')->all());

        return $paginator->setCollection($this->pickRoutes($this->readRoutes($routeIds), $routeIds));
    }

    /**
     * {@inheritDoc}
     */
    public function popularByDungeonAndAffixGroup(Dungeon $dungeon, AffixGroupBase $affixGroup): Collection
    {
        return $this->getList(
            $this->getCacheKey(sprintf('%s:affix_group_%s:popular', $dungeon->key, $affixGroup->id)),
            fn() => $this->popularByDungeonAndAffixGroupBuilder($dungeon, $affixGroup),
        );
    }

    public function popularBySeason(Season $season): Collection
    {
        $this->withSeason($season);

        return $this->popular();
    }

    /**
     * {@inheritDoc}
     */
    public function new(): Collection
    {
        return $this->getList($this->getCacheKey('new'), $this->newBuilder(...));
    }

    /**
     * {@inheritDoc}
     */
    public function newByAffixGroup(AffixGroupBase $affixGroup): Collection
    {
        return $this->getList(
            $this->getCacheKey(sprintf('affix_group_%d:new', $affixGroup->id)),
            fn() => $this->newBuilder()
                ->join('dungeon_route_affix_groups', 'dungeon_routes.id', '=', 'dungeon_route_affix_groups.dungeon_route_id')
                ->where('dungeon_route_affix_groups.affix_group_id', $affixGroup->id),
        );
    }

    /**
     * {@inheritDoc}
     */
    public function newByDungeon(Dungeon $dungeon): Collection
    {
        return $this->getList(
            $this->getCacheKey(sprintf('%s:new', $dungeon->key)),
            fn() => $this->newBuilder()->where('dungeon_routes.dungeon_id', $dungeon->id),
        );
    }

    /**
     * {@inheritDoc}
     */
    public function newByDungeonAndAffixGroup(Dungeon $dungeon, AffixGroupBase $affixGroup): Collection
    {
        return $this->getList(
            $this->getCacheKey(sprintf('%s:affix_group_%s:new', $dungeon->key, $affixGroup->id)),
            fn() => $this->newBuilder()
                ->where('dungeon_routes.dungeon_id', $dungeon->id)
                ->join('dungeon_route_affix_groups', 'dungeon_routes.id', '=', 'dungeon_route_affix_groups.dungeon_route_id')
                ->where('dungeon_route_affix_groups.affix_group_id', $affixGroup->id),
        );
    }

    public function newBySeason(Season $season): Collection
    {
        $this->withSeason($season);

        return $this->new();
    }

    public function newBySeasonAndAffixGroup(Season $season, AffixGroupBase $affixGroup): Collection
    {
        $this->withSeason($season);

        return $this->newByAffixGroup($affixGroup);
    }

    /**
     * @return Builder<DungeonRoute>
     */
    private function popularByDungeonAndAffixGroupBuilder(Dungeon $dungeon, AffixGroupBase $affixGroup, ?int $limit = null): Builder
    {
        return $this->applyAffixGroupCountPenalty(
            $this->popularBuilder($limit)
                ->join('dungeon_route_affix_groups', 'dungeon_routes.id', '=', 'dungeon_route_affix_groups.dungeon_route_id')
                ->where('dungeon_routes.dungeon_id', $dungeon->id)
                ->where('dungeon_route_affix_groups.affix_group_id', $affixGroup->id),
        );
    }
}
