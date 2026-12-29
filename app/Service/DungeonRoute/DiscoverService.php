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
use Illuminate\Support\Collection;

class DiscoverService extends BaseDiscoverService
{
    use RemembersToFile;

    private function getCacheKey(string $key): string
    {
        $this->ensureGameVersion();

        if ($this->season !== null) {
            return sprintf('discover:%s:season-%d-%d:t-%d:%s:%d', $this->getGameVersion()->key, $this->season->index, $this->season->id, $this->excludeTeam?->id ?? 0, $key, $this->limit); // @phpstan-ignore nullsafe.neverNull
        } elseif ($this->expansion !== null) {
            return sprintf('discover:expansion-%s:t-%d:%s:%d', $this->expansion->key, $this->excludeTeam?->id ?? 0, $key, $this->limit); // @phpstan-ignore nullsafe.neverNull
        } else {
            return sprintf('discover:%s:t-%d:%s:%d', $this->getGameVersion()->key, $this->excludeTeam?->id ?? 0, $key, $this->limit); // @phpstan-ignore nullsafe.neverNull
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
     * Gets a builder that provides a template for popular routes. It selects ids only, see readRows().
     * @return Builder<DungeonRoute>
     */
    private function popularBuilder(): Builder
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
            ->limit($this->limit)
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
     * Gets a builder that provides a template for new routes. It selects ids only, see readRows().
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
     * @param  Collection<int, DungeonRoute>         $dungeonRoutes As the builders select them.
     * @return EloquentCollection<int, DungeonRoute>
     */
    private function readRows(Collection $dungeonRoutes): EloquentCollection
    {
        $positionById = $dungeonRoutes->pluck('id')->flip();

        return DungeonRoute::query()
            ->withCount('favorites')
            ->findMany($positionById->keys())
            ->sortBy(static fn(DungeonRoute $dungeonRoute) => $positionById->get($dungeonRoute->id))
            ->values();
    }

    /**
     * @param  Closure(): Collection<array-key, mixed> $compute
     * @return Collection<array-key, mixed>
     */
    private function rememberRoutes(string $cacheKey, Closure $compute): Collection
    {
        $routes = $this->rememberLocal($cacheKey, $this->getLocalCacheDuration(), fn() => $this->cacheService->rememberWhen(
            $this->closure === null,
            $cacheKey,
            $compute,
            config('keystoneguru.discover.service.popular.ttl'),
        ), $this->isLocalCacheEnabled());

        return $this->autoloadRelations($routes);
    }

    /**
     * A card that comes from the card cache reads no relation of its route, so the routes come without any. The first
     * card that does render loads each relation it reads for all of these routes at once.
     *
     * @template TCollection of Collection
     * @param  TCollection $routes The routes, or groups of them.
     * @return TCollection
     */
    private function autoloadRelations(Collection $routes): Collection
    {
        (new EloquentCollection($routes->flatten(1)->all()))->withRelationshipAutoloading();

        return $routes;
    }

    /**
     * {@inheritDoc}
     */
    public function popular(): Collection
    {
        $cacheKey = $this->getCacheKey('popular');

        return $this->rememberRoutes($cacheKey, fn() => $this->readRows($this->popularBuilder()->get()));
    }

    /**
     * {@inheritDoc}
     */
    public function popularGroupedByDungeon(?int $routesPerDungeon = null): Collection
    {
        $routesPerDungeon ??= (int)config('keystoneguru.discover.limits.per_dungeon');
        $cacheKey = $this->getCacheKey(sprintf('grouped_by_dungeon_%d:popular', $routesPerDungeon));

        return $this->rememberRoutes($cacheKey, function () use ($routesPerDungeon) {
            $result = collect();

            /** @var Collection<int, Dungeon> $activeDungeons */
            $activeDungeons = ($this->season !== null ? $this->season->dungeons() : ($this->expansion ?? $this->getGameVersion()->expansion)->dungeonsAndRaids())->active()->get();
            foreach ($activeDungeons as $dungeon) {
                // The pivot holds the whole season, which would be cached with the routes
                $dungeon->unsetRelation('pivot');

                // Limit the amount of results of our queries
                $result = $result->merge(
                    collect([
                        __($dungeon->name) => $this->withLimit($routesPerDungeon)
                            ->popularByDungeon($dungeon)
                            ->each(static fn(DungeonRoute $dungeonRoute) => $dungeonRoute->setRelation('dungeon', $dungeon)),
                    ]),
                );
            }

            return $result;
        });
    }

    /**
     * {@inheritDoc}
     */
    public function popularByAffixGroup(AffixGroupBase $affixGroup): Collection
    {
        $cacheKey = $this->getCacheKey(sprintf('affix_group_%d:popular', $affixGroup->id));

        return $this->rememberRoutes($cacheKey, fn() => $this->readRows(
            $this->applyAffixGroupCountPenalty(
                $this->popularBuilder()
                    ->join('dungeon_route_affix_groups', 'dungeon_routes.id', '=', 'dungeon_route_affix_groups.dungeon_route_id')
                    ->where('dungeon_route_affix_groups.affix_group_id', $affixGroup->id),
            )->get(),
        ));
    }

    /**
     * {@inheritDoc}
     */
    public function popularGroupedByDungeonByAffixGroup(AffixGroupBase $affixGroup): Collection
    {
        $cacheKey = $this->getCacheKey(sprintf('grouped_by_dungeon:affix_group_%d:popular', $affixGroup->id));

        return $this->rememberRoutes($cacheKey, function () use ($affixGroup) {
            $result = collect();

            /** @var Collection<int, Dungeon> $activeDungeons */
            $activeDungeons = ($this->season !== null ? $this->season->dungeons() : ($this->expansion ?? $this->getGameVersion()->expansion)->dungeonsAndRaids())->active()->get();
            foreach ($activeDungeons as $dungeon) {
                // Limit the amount of results of our queries
                $result = $result->merge(
                    collect([
                        __($dungeon->name) => $this->withLimit(config('keystoneguru.discover.limits.per_dungeon'))->popularByDungeonAndAffixGroup($dungeon, $affixGroup),
                    ]),
                );
            }

            return $result;
        });
    }

    /**
     * {@inheritDoc}
     */
    public function popularByDungeon(Dungeon $dungeon): Collection
    {
        $cacheKey = $this->getCacheKey(sprintf('%s:popular', $dungeon->key));

        return $this->rememberRoutes($cacheKey, fn() => $this->readRows(
            $this->popularBuilder()
                ->where('dungeon_routes.dungeon_id', $dungeon->id)
                ->get(),
        ));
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

        return $paginator->setCollection(
            $this->autoloadRelations($this->readRows($paginator->getCollection())),
        );
    }

    /**
     * {@inheritDoc}
     */
    public function popularByDungeonAndAffixGroup(Dungeon $dungeon, AffixGroupBase $affixGroup): Collection
    {
        $cacheKey = $this->getCacheKey(sprintf('%s:affix_group_%s:popular', $dungeon->key, $affixGroup->id));

        return $this->rememberRoutes($cacheKey, fn() => $this->readRows(
            $this->applyAffixGroupCountPenalty(
                $this->popularBuilder()
                    ->join('dungeon_route_affix_groups', 'dungeon_routes.id', '=', 'dungeon_route_affix_groups.dungeon_route_id')
                    ->where('dungeon_routes.dungeon_id', $dungeon->id)
                    ->where('dungeon_route_affix_groups.affix_group_id', $affixGroup->id),
            )->get(),
        ));
    }

    public function popularBySeason(Season $season): Collection
    {
        $this->withSeason($season);

        $cacheKey = $this->getCacheKey('popular');

        return $this->rememberRoutes($cacheKey, fn() => $this->readRows($this->popularBuilder()->get()));
    }

    /**
     * {@inheritDoc}
     */
    public function new(): Collection
    {
        $cacheKey = $this->getCacheKey('new');

        return $this->rememberRoutes($cacheKey, fn() => $this->readRows($this->newBuilder()->get()));
    }

    /**
     * {@inheritDoc}
     */
    public function newByAffixGroup(AffixGroupBase $affixGroup): Collection
    {
        $cacheKey = $this->getCacheKey(sprintf('affix_group_%d:new', $affixGroup->id));

        return $this->rememberRoutes($cacheKey, fn() => $this->readRows(
            $this->newBuilder()
                ->join('dungeon_route_affix_groups', 'dungeon_routes.id', '=', 'dungeon_route_affix_groups.dungeon_route_id')
                ->where('dungeon_route_affix_groups.affix_group_id', $affixGroup->id)
                ->get(),
        ));
    }

    /**
     * {@inheritDoc}
     */
    public function newByDungeon(Dungeon $dungeon): Collection
    {
        $cacheKey = $this->getCacheKey(sprintf('%s:new', $dungeon->key));

        return $this->rememberRoutes($cacheKey, fn() => $this->readRows(
            $this->newBuilder()
                ->where('dungeon_routes.dungeon_id', $dungeon->id)
                ->get(),
        ));
    }

    /**
     * {@inheritDoc}
     */
    public function newByDungeonAndAffixGroup(Dungeon $dungeon, AffixGroupBase $affixGroup): Collection
    {
        $cacheKey = $this->getCacheKey(sprintf('%s:affix_group_%s:new', $dungeon->key, $affixGroup->id));

        return $this->rememberRoutes($cacheKey, fn() => $this->readRows(
            $this->newBuilder()
                ->where('dungeon_routes.dungeon_id', $dungeon->id)
                ->join('dungeon_route_affix_groups', 'dungeon_routes.id', '=', 'dungeon_route_affix_groups.dungeon_route_id')
                ->where('dungeon_route_affix_groups.affix_group_id', $affixGroup->id)
                ->get(),
        ));
    }

    public function newBySeason(Season $season): Collection
    {
        $this->withSeason($season);

        $cacheKey = $this->getCacheKey('new');

        return $this->rememberRoutes($cacheKey, fn() => $this->readRows($this->newBuilder()->get()));
    }

    public function newBySeasonAndAffixGroup(Season $season, AffixGroupBase $affixGroup): Collection
    {
        $this->withSeason($season);

        $cacheKey = $this->getCacheKey(sprintf('affix_group_%s:new', $affixGroup->id));

        return $this->rememberRoutes($cacheKey, fn() => $this->readRows(
            $this->newBuilder()
                ->join('dungeon_route_affix_groups', 'dungeon_routes.id', '=', 'dungeon_route_affix_groups.dungeon_route_id')
                ->where('dungeon_route_affix_groups.affix_group_id', $affixGroup->id)
                ->get(),
        ));
    }
}
