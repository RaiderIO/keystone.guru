<?php

namespace App\Repositories\Database\DungeonRoute;

use App\Models\Affix;
use App\Models\CombatLog\ChallengeModeRun;
use App\Models\Creator\CreatorFollow;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAiProvider;
use App\Models\DungeonRoute\DungeonRouteCollection;
use App\Models\DungeonRoute\DungeonRouteThumbnailVariant;
use App\Models\GameServerRegion;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\NpcClassification;
use App\Models\PublishedState;
use App\Models\Season;
use App\Models\Tags\TagCategory;
use App\Models\User;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Database\DungeonRoute\Dtos\KillZoneEnemyForces;
use App\Repositories\Database\DungeonRoute\Dtos\SimilarDungeonRoute;
use App\Repositories\Database\DungeonRoute\Dtos\WeeklyRoute;
use App\Repositories\Interfaces\DungeonRoute\Dtos\DungeonRouteSearchFilter;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Service\Season\SeasonServiceInterface;
use Closure;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Random\RandomException;
use stdClass;

class DungeonRouteRepository extends DatabaseRepository implements DungeonRouteRepositoryInterface
{
    /** The column defaults of a route whose thumbnail has never been rendered. */
    private const string THUMBNAIL_REFRESH_QUEUED_AT_DEFAULT = '1970-01-01 00:00:00';

    private const string THUMBNAIL_UPDATED_AT_DEFAULT = '1970-01-01 12:00:00';

    public function __construct(
        private readonly SeasonServiceInterface $seasonService,
    ) {
        parent::__construct(DungeonRoute::class);
    }

    public function generateRandomPublicKey(): string
    {
        try {
            return DungeonRoute::generateRandomPublicKey();
        } catch (RandomException) {
            return 'RandomException!';
        }
    }

    /**
     * @param  Collection<int, DungeonRoute>|null $dungeonRoutes
     * @return Collection<int, DungeonRoute>
     */
    public function getDungeonRoutesWithExpiredThumbnails(?Collection $dungeonRoutes = null): Collection
    {
        // ThumbnailService::queueThumbnailRefresh() reads dungeon and mappingVersion on every returned route
        return DungeonRoute::with(['dungeon', 'mappingVersion'])
            ->where('author_id', '>', '0')
            // Check if in queue, if so skip, unless the queue age is longer than keystoneguru.thumbnail.refresh_requeue_hours
            ->where(static function (EloquentBuilder $builder) {
                $builder->whereColumn('thumbnail_refresh_queued_at', '<', 'thumbnail_updated_at')
                    ->orWhere(static function (EloquentBuilder $builder) {
                        // If it is in the queue to be refreshed
                        $builder->whereColumn('thumbnail_refresh_queued_at', '>', 'thumbnail_updated_at')
                            ->where('thumbnail_refresh_queued_at', '<', now()->subHours(config('keystoneguru.thumbnail.refresh_requeue_hours'))->toDateTimeString());
                    });
            })
            ->where(static function (EloquentBuilder $builder) use ($dungeonRoutes) {
                $builder->whereColumn('updated_at', '>', 'thumbnail_updated_at')
                    // A displayed route also needs a render when it has no standard thumbnail at all
                    ->when($dungeonRoutes, static function (EloquentBuilder $builder) {
                        $builder->orWhereDoesntHave('dungeonRouteThumbnails', static function (EloquentBuilder $builder) {
                            $builder->where('variant', DungeonRouteThumbnailVariant::Standard->value);
                        });
                    });
            })
            ->where('updated_at', '<', now()->subMinutes(config('keystoneguru.thumbnail.refresh_min'))->toDateTimeString())
            ->when($dungeonRoutes, function (EloquentBuilder $builder, Collection $dungeonRoutes) {
                // If we have a specific set of routes to refresh, only select those
                $builder->whereIn('id', $dungeonRoutes->pluck('id'))
                    ->withExists(['dungeonRouteThumbnails as has_standard_thumbnail' => static function (EloquentBuilder $builder) {
                        $builder->where('variant', DungeonRouteThumbnailVariant::Standard->value);
                    }]);
            })->when(!$dungeonRoutes, function (EloquentBuilder $builder) {
                // Otherwise, only popular routes that were edited recently. An older stale route is rendered
                // when it is next displayed, through the branch above.
                $builder->where('popularity', '>', 0)
                    ->where('updated_at', '>=', now()->subDays(config('keystoneguru.thumbnail.refresh_recent_days'))->toDateTimeString());
            })
            // Published routes get priority! This is only really relevant initially while processing the thumbnail queue
            ->orderBy('published_state_id', 'desc')
            // Newest first
            ->orderBy('id', 'desc')
            // Limit the amount of routes at a time, do not overflow the queue since we cannot process more anyway
            ->limit(config('keystoneguru.thumbnail.refresh_outdated_count'))
            ->get();
    }

    /**
     * @param Collection<int, int> $dungeonRouteIds
     */
    public function stampLastAccessedAt(Collection $dungeonRouteIds): int
    {
        if ($dungeonRouteIds->isEmpty()) {
            return 0;
        }

        $notAccessedToday = static function (EloquentBuilder $builder) {
            $builder->whereNull('last_accessed_at')
                ->orWhere('last_accessed_at', '<', now()->startOfDay()->toDateTimeString());
        };

        // A plain (non-locking) read first: an UPDATE locks every row it scans even when none match, and most
        // displays are of routes that were already stamped today
        $unstampedIds = DungeonRoute::query()
            ->whereIn('id', $dungeonRouteIds)
            ->where($notAccessedToday)
            ->pluck('id');

        if ($unstampedIds->isEmpty()) {
            return 0;
        }

        // Through the base query builder: Eloquent would bump updated_at, which marks the thumbnail as stale
        return DungeonRoute::query()
            ->whereIn('id', $unstampedIds)
            ->where($notAccessedToday)
            ->toBase()
            ->update(['last_accessed_at' => now()->toDateTimeString()]);
    }

    /**
     * @param Collection<int, int> $dungeonRouteIds
     */
    public function stampLastHeroAt(Collection $dungeonRouteIds): int
    {
        if ($dungeonRouteIds->isEmpty()) {
            return 0;
        }

        // Through the base query builder: Eloquent would bump updated_at, which marks the thumbnail as stale
        return DungeonRoute::query()
            ->whereIn('id', $dungeonRouteIds)
            ->toBase()
            ->update(['last_hero_at' => now()->toDateTimeString()]);
    }

    /**
     * {@inheritDoc}
     */
    public function getFavoritedPublicRoutesChangedBetween(Carbon $changedAfter, Carbon $changedBefore): Collection
    {
        return DungeonRoute::query()
            ->select(['id', 'public_key', 'dungeon_id', 'author_id', 'title', 'content_updated_at'])
            ->with(['dungeon', 'favorites:id,dungeon_route_id,user_id,created_at'])
            ->where('published_state_id', PublishedState::ALL[PublishedState::WORLD])
            ->whereNull('expires_at')
            ->where('content_updated_at', '>=', $changedAfter->toDateTimeString())
            ->where('content_updated_at', '<', $changedBefore->toDateTimeString())
            ->where('demo', false)
            ->whereHas('favorites', static function (EloquentBuilder $builder) {
                $builder->whereColumn('dungeon_route_favorites.user_id', '!=', 'dungeon_routes.author_id');
            })
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function getFollowedCreatorPublicRoutesChangedBetween(Carbon $changedAfter, Carbon $changedBefore): Collection
    {
        return DungeonRoute::query()
            ->select(['id', 'public_key', 'dungeon_id', 'author_id', 'title', 'content_updated_at'])
            ->with(['dungeon', 'author'])
            ->where('published_state_id', PublishedState::ALL[PublishedState::WORLD])
            ->whereNull('expires_at')
            ->where('content_updated_at', '>=', $changedAfter->toDateTimeString())
            ->where('content_updated_at', '<', $changedBefore->toDateTimeString())
            ->where('demo', false)
            ->whereExists(
                CreatorFollow::query()
                    ->select('creator_follows.id')
                    ->whereColumn('creator_follows.creator_user_id', 'dungeon_routes.author_id')
                    ->whereColumn('creator_follows.user_id', '!=', 'dungeon_routes.author_id')
                    ->toBase(),
            )
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function getFavoritedRoutesMadePrivateBetween(Carbon $madePrivateAfter, Carbon $madePrivateBefore): Collection
    {
        return DungeonRoute::query()
            ->select(['id', 'author_id', 'team_id', 'title', 'published_state_id', 'made_private_at'])
            ->with(['favorites:id,dungeon_route_id,user_id'])
            ->where('made_private_at', '>=', $madePrivateAfter->toDateTimeString())
            ->where('made_private_at', '<', $madePrivateBefore->toDateTimeString())
            ->whereIn('published_state_id', [
                PublishedState::ALL[PublishedState::UNPUBLISHED],
                PublishedState::ALL[PublishedState::TEAM],
            ])
            ->whereNull('expires_at')
            ->where('demo', false)
            ->whereHas('favorites', static function (EloquentBuilder $builder) {
                $builder->whereColumn('dungeon_route_favorites.user_id', '!=', 'dungeon_routes.author_id');
            })
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function getDungeonRouteIdsWithInactiveThumbnails(Carbon $inactiveSince, int $limit): Collection
    {
        return DungeonRoute::query()
            ->where('updated_at', '<', $inactiveSince->toDateTimeString())
            ->where(static function (EloquentBuilder $builder) use ($inactiveSince) {
                $builder->whereNull('last_accessed_at')
                    ->orWhere('last_accessed_at', '<', $inactiveSince->toDateTimeString());
            })
            ->whereHas('dungeonRouteThumbnails', static function (EloquentBuilder $builder) {
                $builder->whereIn('variant', [
                    DungeonRouteThumbnailVariant::Standard->value,
                    DungeonRouteThumbnailVariant::FrontPage->value,
                ]);
            })
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');
    }

    /**
     * {@inheritDoc}
     */
    public function resetThumbnailTimestamps(Collection $dungeonRouteIds): int
    {
        if ($dungeonRouteIds->isEmpty()) {
            return 0;
        }

        // Through the base query builder: Eloquent would bump updated_at
        return DungeonRoute::query()
            ->whereIn('id', $dungeonRouteIds)
            ->toBase()
            ->update([
                'thumbnail_refresh_queued_at' => self::THUMBNAIL_REFRESH_QUEUED_AT_DEFAULT,
                'thumbnail_updated_at'        => self::THUMBNAIL_UPDATED_AT_DEFAULT,
            ]);
    }

    public function resetThumbnailRefreshQueuedAt(int $dungeonRouteId): int
    {
        // Through the base query builder: Eloquent would bump updated_at
        return DungeonRoute::query()
            ->whereKey($dungeonRouteId)
            ->toBase()
            ->update(['thumbnail_refresh_queued_at' => self::THUMBNAIL_REFRESH_QUEUED_AT_DEFAULT]);
    }

    public function getClonesOf(Collection $publicKeys): Collection
    {
        if ($publicKeys->isEmpty()) {
            return collect();
        }

        return DungeonRoute::query()
            ->select(['id', 'clone_of', 'author_id', 'team_id', 'season_id'])
            ->whereIn('clone_of', $publicKeys)
            ->get();
    }

    public function getTaggedByAuthor(string $tagName, ?User $author, int $limit): Collection
    {
        return $this->taggedByAuthorQuery($tagName, $author)->orderBy('id')->limit($limit)->get();
    }

    public function countTaggedByAuthor(string $tagName, ?User $author): int
    {
        return $this->taggedByAuthorQuery($tagName, $author)->count();
    }

    public function hasNonSandboxRoutesByAuthor(User $user): bool
    {
        return DungeonRoute::query()
            ->where('author_id', $user->id)
            // Same try-route exclusion as the route list: expires_at is 0 on some rows and null on others
            ->where(static function (EloquentBuilder $query): void {
                $query->where('expires_at', 0)
                    ->orWhereNull('expires_at');
            })
            ->exists();
    }

    /**
     * @return Collection<string, Collection<int, WeeklyRoute>>
     */
    public function getWeeklyRoutes(GameServerRegion $region, ?Dungeon $dungeon = null, ?Season $season = null): Collection
    {
        $season ??= $this->seasonService->getCurrentSeason($region);

        $weeklyRouteTags = config('keystoneguru.raider_io.weekly_route.tags');
        $tagCategoryId   = TagCategory::ALL[TagCategory::DUNGEON_ROUTE_TEAM];
        $raiderIOTeamId  = config('keystoneguru.raider_io.team_id');
        $tagsFilterFn    = function (HasMany|EloquentBuilder $query) use (
            $weeklyRouteTags,
            $tagCategoryId,
            $raiderIOTeamId
        ) {
            $query->whereIn('name', $weeklyRouteTags)
                ->where('tag_category_id', $tagCategoryId)
                ->where('context_id', $raiderIOTeamId);
        };

        return DungeonRoute::where('team_id', config('keystoneguru.raider_io.team_id'))
            ->withCardRelations()
            ->with([
                'tags' => $tagsFilterFn,
            ])
            ->withCount('favorites')
            ->when($dungeon, fn(EloquentBuilder $query) => $query->where('dungeon_id', $dungeon?->id))
            ->whereRelation(
                'dungeon.seasonDungeons',
                'season_id',
                $season?->id,
            )
            ->whereRelation('tags', $tagsFilterFn)
            ->orderBy('dungeon_id')
            ->get()
            ->groupBy(fn(DungeonRoute $route) => $route->dungeon->key)
            ->map(function (Collection $dungeonRoutes) use ($weeklyRouteTags) {
                /** @var Collection<int, WeeklyRoute> $result */
                $result = collect();
                foreach ($weeklyRouteTags as $key => $value) {
                    /** @var DungeonRoute|null $dungeonRoute */
                    $dungeonRoute = $dungeonRoutes->first(fn(DungeonRoute $route) => $route->tags->first()?->name === $value);
                    if ($dungeonRoute) {
                        $result->push(new WeeklyRoute($key, $dungeonRoute));
                    }
                }

                return $result;
            });
    }

    /**
     * @return Collection<int, SimilarDungeonRoute>
     */
    public function findSimilarRoutes(DungeonRoute $dungeonRoute, int $limit = 5): Collection
    {
        $candidateRoutesQuery = $this->findRoutesBuilder(
            new DungeonRouteSearchFilter($dungeonRoute->getMappingVersionOrFail()),
            $dungeonRoute,
        )->selectRaw('id, public_key, title, popularity')
            // Need to add a popularity check so that we don't get all garbage routes as suggestions
            ->where('popularity', '>', 0);

        $sql = '
            SELECT
                dr2.id,
                dr2.popularity,
                originalRouteEnemies.total,
                COUNT(*) / originalRouteEnemies.total as ratio
            FROM
                (
                    SELECT DISTINCT kze.npc_id, kze.mdt_id
                    FROM kill_zones kz
                             JOIN kill_zone_enemies kze ON kze.kill_zone_id = kz.id
                    WHERE kz.dungeon_route_id = ?
                ) base
                    JOIN
                (
                    SELECT COUNT(*) as total
                    FROM (
                             SELECT DISTINCT kze.npc_id, kze.mdt_id
                             FROM kill_zones kz
                                      JOIN kill_zone_enemies kze ON kze.kill_zone_id = kz.id
                             WHERE kz.dungeon_route_id = ?
                               AND kze.npc_id IS NOT NULL
                               AND kze.mdt_id IS NOT NULL
                         ) as cnt
                ) originalRouteEnemies
                    JOIN
                (
                    ' . $candidateRoutesQuery->toSql() . '
                ) dr2
                    JOIN kill_zones kz2 ON kz2.dungeon_route_id = dr2.id
                    JOIN kill_zone_enemies kze2
                         ON kze2.kill_zone_id = kz2.id
                        AND kze2.npc_id = base.npc_id
                        AND kze2.mdt_id = base.mdt_id
            GROUP BY dr2.id, dr2.public_key, dr2.title, originalRouteEnemies.total, dr2.popularity
            HAVING ratio < 1
            ORDER BY ratio DESC, dr2.popularity DESC
            LIMIT ' . $limit . ';
        ';

        // PDO rejects named and positional placeholders in one statement, and the candidate subquery is positional
        $rows = collect(DB::select($sql, [
            $dungeonRoute->id,
            $dungeonRoute->id,
            ...$candidateRoutesQuery->getBindings(),
        ]))->keyBy('id');

        $ids          = $rows->pluck('id')->map(fn($v) => (int)$v)->values();
        $positionById = $ids->flip();

        // Use Eloquent to fetch the routes and their relationships
        return DungeonRoute::query()
            ->whereIn('id', $ids)
            ->get()
            ->sortBy(static fn(DungeonRoute $route): int => (int)$positionById->get($route->id))
            ->values()
            ->map(function (DungeonRoute $route) use ($rows) {
                /** @var object{ratio: float} $row */
                $row = $rows->get($route->id);

                return new SimilarDungeonRoute((float)$row->ratio, $route);
            });
    }

    public function getEnemyForcesPerKillZone(DungeonRoute $dungeonRoute): Collection
    {
        return $this->getEnemyForcesPerKillZoneForRoutes(collect([$dungeonRoute]))->get($dungeonRoute->id, collect());
    }

    /**
     * Batched variant of {@see self::getEnemyForcesPerKillZone()} - fetches the per-pull enemy forces
     * for an entire collection of routes (e.g. a leaderboard page) in at most two grouped queries
     * (one per shrouded/non-shrouded bucket, see below) instead of one query per route, keyed by
     * dungeon route id.
     *
     * @param  Collection<int, DungeonRoute>                         $dungeonRoutes
     * @return Collection<int, Collection<int, KillZoneEnemyForces>>
     */
    public function getEnemyForcesPerKillZoneForRoutes(Collection $dungeonRoutes): Collection
    {
        $existingRoutes = $dungeonRoutes->filter(static fn(DungeonRoute $dungeonRoute) => $dungeonRoute->exists);
        EloquentCollection::make($existingRoutes->all())->loadMissing(['season.expansion']);

        // The shrouded enemy-forces expression differs from the non-shrouded one (it reads from
        // mapping_versions.enemy_forces_shrouded* instead of npc_enemy_forces), so shrouded and
        // non-shrouded routes are batched into two separate queries rather than one per route.
        // partition() (not reject()+filter()) so getSeasonalAffix() - which re-queries
        // affixGroupCouplings for TWW routes - only runs once per route instead of twice.
        [$shroudedRoutes, $nonShroudedRoutes] = $existingRoutes->partition(
            static fn(DungeonRoute $dungeonRoute) => $dungeonRoute->getSeasonalAffix()?->key === Affix::AFFIX_SHROUDED,
        );
        /** @var Collection<int, DungeonRoute> $shroudedRoutes partition() always returns two collections */
        /** @var Collection<int, DungeonRoute> $nonShroudedRoutes partition() always returns two collections */

        return $this->queryEnemyForcesPerKillZoneForRouteIds($nonShroudedRoutes->pluck('id'), false)
            ->union($this->queryEnemyForcesPerKillZoneForRouteIds($shroudedRoutes->pluck('id'), true));
    }

    /**
     * @param  Collection<int, int>                                  $dungeonRouteIds
     * @return Collection<int, Collection<int, KillZoneEnemyForces>>
     */
    private function queryEnemyForcesPerKillZoneForRouteIds(Collection $dungeonRouteIds, bool $isShrouded): Collection
    {
        if ($dungeonRouteIds->isEmpty()) {
            return collect();
        }

        // Ignore the shrouded query if we're not shrouded (make it fail)
        $ifIsShroudedEnemyForcesQuery = $isShrouded ? '
            IF(
                enemies.seasonal_type = "shrouded",
                mapping_versions.enemy_forces_shrouded,
                IF(
                    enemies.seasonal_type = "shrouded_zul_gamux",
                    mapping_versions.enemy_forces_shrouded_zul_gamux,
                    npc_enemy_forces.enemy_forces
                )
            )
        ' : 'npc_enemy_forces.enemy_forces';

        $ifIsShroudedJoins = $isShrouded ? '
            left join `mapping_versions` on `mapping_versions`.`id` = `dungeon_routes`.`mapping_version_id`
        ' : '';

        $bossClassificationIds = sprintf(
            '%d, %d',
            NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_BOSS],
            NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_FINAL_BOSS],
        );

        $dungeonRouteIdList = implode(',', $dungeonRouteIds->map(static fn($id) => (int)$id)->all());

        // Mirrors DungeonRoute::getEnemyForces()'s accounting, scoped per kill zone instead of summed for
        // the whole route: the inner query groups by (route, kill zone, enemy identity) to cancel join
        // fan-out per enemy (the `/ COUNT(...)` normalization - an enemy matching >1 npc_enemy_forces/enemies
        // row must not be counted more than once), then the outer query sums those per-identity values back
        // up per route and kill zone. The `enemies.mapping_version_id = dungeon_routes.mapping_version_id`
        // WHERE filter (also mirrored from getEnemyForces()) turns the `enemies` LEFT JOIN into an effective
        // INNER JOIN, dropping kill_zone_enemies rows with no matching enemies row for the route's mapping
        // version. `dungeon_routes`.`id` is repeated in the inner GROUP BY (functionally redundant given
        // `kill_zones`.`id`) purely so ONLY_FULL_GROUP_BY doesn't reject it through the LEFT JOIN chain.
        $queryResult = DB::select("
            select `per_identity`.`dungeon_route_id` as `dungeon_route_id`,
                   `per_identity`.`kill_zone_index` as `index`,
                   MAX(`per_identity`.`has_boss`) as has_boss,
                   SUM(`per_identity`.`enemy_forces`) as enemy_forces
            from (
                select `dungeon_routes`.`id` as `dungeon_route_id`,
                       `kill_zones`.`id` as `kill_zone_id`,
                       `kill_zones`.`index` as `kill_zone_index`,
                       MAX(IF(`npcs`.`classification_id` IN ({$bossClassificationIds}), 1, 0)) as has_boss,
                       CAST(
                       CAST(IFNULL(
                               IF(dungeon_routes.teeming = 1,
                                  SUM(
                                          IF(
                                                  enemies.enemy_forces_override_teeming IS NOT NULL,
                                                  enemies.enemy_forces_override_teeming,
                                                  IF(
                                                      npc_enemy_forces.enemy_forces_teeming IS NOT NULL,
                                                      npc_enemy_forces.enemy_forces_teeming,
                                                      {$ifIsShroudedEnemyForcesQuery}
                                                  )
                                              )
                                      ),
                                  SUM(
                                          IF(
                                                  enemies.enemy_forces_override IS NOT NULL,
                                                  enemies.enemy_forces_override,
                                                  {$ifIsShroudedEnemyForcesQuery}
                                              )
                                      )
                                   ), 0
                           ) AS SIGNED)  / COUNT(concat(`kill_zone_enemies`.`npc_id`, `kill_zone_enemies`.`mdt_id`)) AS SIGNED) as enemy_forces
                from `dungeon_routes`
                         left join `dungeons` on `dungeons`.`id` = `dungeon_routes`.`dungeon_id`
                         left join `kill_zones` on `kill_zones`.`dungeon_route_id` = `dungeon_routes`.`id`
                         left join `kill_zone_enemies` on `kill_zone_enemies`.`kill_zone_id` = `kill_zones`.`id`
                         left join `enemies` on coalesce(`enemies`.`mdt_npc_id`, `enemies`.`npc_id`) = `kill_zone_enemies`.`npc_id`
                            AND `enemies`.`mdt_id` = `kill_zone_enemies`.`mdt_id`
                            AND `enemies`.`mapping_version_id` = `dungeon_routes`.`mapping_version_id`
                         left join `npcs` on `npcs`.`id` = `kill_zone_enemies`.`npc_id`
                         left join `npc_enemy_forces` on `npcs`.`id` = `npc_enemy_forces`.`npc_id` AND `dungeon_routes`.`mapping_version_id` = `npc_enemy_forces`.`mapping_version_id`
                         {$ifIsShroudedJoins}
                where `dungeon_routes`.`id` in ({$dungeonRouteIdList})
                  and `kill_zones`.`id` is not null
                  and `enemies`.`mapping_version_id` = `dungeon_routes`.`mapping_version_id`
                group by `dungeon_routes`.`id`, `kill_zones`.`id`, `kill_zones`.`index`, concat(`kill_zone_enemies`.`npc_id`, `kill_zone_enemies`.`mdt_id`)
            ) as `per_identity`
            group by `per_identity`.`dungeon_route_id`, `per_identity`.`kill_zone_id`, `per_identity`.`kill_zone_index`
            order by `per_identity`.`dungeon_route_id`, `per_identity`.`kill_zone_index`
            ");

        return collect($queryResult)
            ->groupBy(static fn(stdClass $row) => (int)$row->dungeon_route_id)
            ->map(static fn(Collection $rows) => $rows
                ->map(static fn(stdClass $row) => new KillZoneEnemyForces((int)$row->enemy_forces, (bool)$row->has_boss))
                ->values());
    }

    /**
     * @return Collection<int, DungeonRoute>
     */
    public function findRoutes(DungeonRouteSearchFilter $filter): Collection
    {
        /** @var Collection<int, DungeonRoute> $result */
        $result = $this->findRoutesBuilder($filter)
            ->limit(5)
            ->get();

        return $result;
    }

    public function findByPublicKey(string $publicKey): ?DungeonRoute
    {
        return DungeonRoute::where('public_key', $publicKey)->first();
    }

    public function findWithChallengeModeRunData(int $dungeonRouteId): ?DungeonRoute
    {
        return DungeonRoute::with(['challengeModeRun', 'challengeModeRun.challengeModeRunData'])->find($dungeonRouteId);
    }

    public function findCombatLogRouteByPublicKey(?string $publicKey): ?DungeonRoute
    {
        if ($publicKey === null) {
            return null;
        }

        $dungeonRoute = DungeonRoute::where('public_key', $publicKey)->first();
        if ($dungeonRoute === null) {
            return null;
        }

        // ChallengeModeRun lives in a different connection, so we need to use the model directly
        $challengeModeRun = ChallengeModeRun::where('dungeon_route_id', $dungeonRoute->id)->first();

        if ($challengeModeRun === null) {
            return null;
        }

        return $dungeonRoute;
    }

    /**
     * @param Collection<int, int>|null                    $dungeonIds
     * @param Closure(Collection<int, DungeonRoute>): void $callback
     */
    public function chunkBySeasonAndDungeonIds(?Season $season, ?Collection $dungeonIds, int $chunkSize, Closure $callback): void
    {
        DungeonRoute::query()
            ->when($season !== null, static fn(EloquentBuilder $builder) => $builder->where('season_id', $season?->id))
            ->when($dungeonIds !== null, static fn(EloquentBuilder $builder) => $builder->whereIn('dungeon_id', $dungeonIds))
            ->chunkById($chunkSize, $callback);
    }

    /**
     * @return EloquentBuilder<DungeonRoute>
     */
    private function findRoutesBuilder(
        DungeonRouteSearchFilter $filter,
        ?DungeonRoute            $excludeDungeonRoute = null,
    ): EloquentBuilder {
        $query = DungeonRoute::query()
            // Everything a search result reads
            ->with([
                'dungeon',
                'mappingVersion',
                'thumbnails',
                // The pull forces read the route's seasonal affix
                'affixes.affixes',
                'season.expansion',
            ])
            ->when(
                $filter->username !== null,
                fn(EloquentBuilder $query) => $query->whereRelation('author', 'name', 'LIKE', '%' . $filter->username . '%'),
            )
            ->when($excludeDungeonRoute !== null, fn(EloquentBuilder $query) => $query->where('id', '!=', $excludeDungeonRoute?->id))
            ->when($filter->title !== null, fn(EloquentBuilder $query) => $query->where('title', 'like', '%' . $filter->title . '%'))
            ->when($filter->minKeyLevel !== null, fn(EloquentBuilder $query) => $query->where('level_min', '>=', $filter->minKeyLevel))
            ->when($filter->maxKeyLevel !== null, fn(EloquentBuilder $query) => $query->where('level_max', '<=', $filter->maxKeyLevel))
            ->where('mapping_version_id', $filter->mappingVersion->id)
            ->where('published_state_id', PublishedState::ALL[PublishedState::WORLD])
            ->whereNull('clone_of')
            ->whereNull('expires_at')
            ->orderByDesc('popularity');

        if ($filter->includedEnemies !== null) {
            $pairs = $this->parseEnemyPairs($filter->includedEnemies);

            if (!empty($pairs)) {
                $query->whereIn('id', $this->buildDungeonRouteEnemyPairsSubquery(
                    pairs: $pairs,
                    mappingVersionId: $filter->mappingVersion->id,
                    requireAllPairs: true,
                ));
            }
        }

        if ($filter->excludedEnemies !== null) {
            $pairs = $this->parseEnemyPairs($filter->excludedEnemies);

            if (!empty($pairs)) {
                $query->whereNotIn('id', $this->buildDungeonRouteEnemyPairsSubquery(
                    pairs: $pairs,
                    mappingVersionId: $filter->mappingVersion->id,
                    requireAllPairs: false,
                ));
            }
        }

        return $query;
    }

    /**
     * AI function:
     *
     * Builds a subquery that returns dungeon_route_id values matching any of the given NPC/MDT pairs.
     *
     * If $requireAllPairs is true, the subquery only returns routes that contain every requested pair.
     * If $requireAllPairs is false, the subquery returns routes that contain at least one requested pair.
     *
     * @param array<int, array{0:int,1:int}> $pairs
     */
    private function buildDungeonRouteEnemyPairsSubquery(
        array $pairs,
        int   $mappingVersionId,
        bool  $requireAllPairs,
    ): QueryBuilder {
        $pairCount = count($pairs);

        $subQuery = DB::table('kill_zones as kz')
            ->select('kz.dungeon_route_id')
            ->join('kill_zone_enemies as kze', 'kze.kill_zone_id', '=', 'kz.id')
            ->join('dungeon_routes as dr', 'dr.id', '=', 'kz.dungeon_route_id')
            ->where('dr.mapping_version_id', $mappingVersionId)
            ->where(function ($query) use ($pairs) {
                foreach ($pairs as [$npcId, $mdtId]) {
                    $query->orWhere(function ($pairQuery) use ($npcId, $mdtId) {
                        $pairQuery->where('kze.npc_id', $npcId)
                            ->where('kze.mdt_id', $mdtId);
                    });
                }
            })
            ->groupBy('kz.dungeon_route_id');

        if ($requireAllPairs) {
            $subQuery->havingRaw(
                'COUNT(DISTINCT CONCAT(kze.npc_id, ":", kze.mdt_id)) = ?',
                [$pairCount],
            );
        }

        return $subQuery;
    }

    /**
     * @param  array<int, int|string>         $values like ["165529;5", ...]
     * @return array<int, array{0:int,1:int}> like [[165529, 5], ...]
     */
    private function parseEnemyPairs(array $values): array
    {
        $result = [];

        foreach ($values as $value) {
            if (!is_string($value)) {
                continue;
            }

            $parts = explode(';', $value, 2);
            if (count($parts) !== 2) {
                continue;
            }

            $npcId = (int)$parts[0];
            $mdtId = (int)$parts[1];

            $result[] = [
                $npcId,
                $mdtId,
            ];
        }

        return $result;
    }

    public function hasRoutesWithoutExpiryByAuthor(User $user): bool
    {
        return DungeonRoute::query()
            ->where('author_id', $user->id)
            ->whereNull('expires_at')
            ->exists();
    }

    /**
     * @param  array<int, string>               $publicKeys
     * @return Collection<string, DungeonRoute>
     */
    public function getWithoutExpiryByAuthorAndPublicKeys(User $user, array $publicKeys): Collection
    {
        return DungeonRoute::query()
            ->where('author_id', $user->id)
            ->whereNull('expires_at')
            ->whereIn('public_key', $publicKeys)
            ->with(['dungeon', 'mappingVersion'])
            ->get()
            ->keyBy('public_key');
    }

    /**
     * @param  array<int, int>               $dungeonRouteIds
     * @return Collection<int, DungeonRoute>
     */
    public function getWithoutExpiryByAuthorAndIds(User $user, array $dungeonRouteIds): Collection
    {
        return DungeonRoute::query()
            ->where('author_id', $user->id)
            ->whereNull('expires_at')
            ->whereIn('id', $dungeonRouteIds)
            ->with(['dungeon', 'mappingVersion'])
            ->orderBy('id')
            ->get();
    }

    public function getWithoutExpiryByAuthorAndSeasonWithHasEnemyForces(User $user, Season $season): EloquentCollection
    {
        return DungeonRoute::with(['affixes'])
            ->selectRaw('dungeon_routes.*, IF(dungeon_routes.enemy_forces < mapping_versions.enemy_forces_required, 0, 1) as has_enemy_forces')
            ->join('dungeons', 'dungeons.id', 'dungeon_routes.dungeon_id')
            ->join('mapping_versions', 'mapping_versions.id', 'dungeon_routes.mapping_version_id')
            ->where('dungeon_routes.author_id', $user->id)
            ->where('dungeon_routes.season_id', $season->id)
            ->whereNull('expires_at')
            ->groupBy('dungeon_routes.id')
            ->get();
    }

    public function getByCollectionAndPublishedStateIds(DungeonRouteCollection $dungeonRouteCollection, Collection $publishedStateIds): Collection
    {
        return DungeonRoute::query()
            ->join('dungeon_route_collection_routes', 'dungeon_route_collection_routes.dungeon_route_id', '=', 'dungeon_routes.id')
            ->where('dungeon_route_collection_routes.dungeon_route_collection_id', $dungeonRouteCollection->id)
            ->whereIn('dungeon_routes.published_state_id', $publishedStateIds)
            ->select('dungeon_routes.*')
            ->with(['team', 'dungeon'])
            ->get();
    }

    /**
     * @param  Collection<int, int>          $dungeonRouteIds
     * @return Collection<int, DungeonRoute>
     */
    public function getIdAndDungeonIdByIds(Collection $dungeonRouteIds): Collection
    {
        return DungeonRoute::query()->whereIn('id', $dungeonRouteIds)->get(['id', 'dungeon_id']);
    }

    public function findByIdOrPublicKeyOrFail(int|string|null $key): DungeonRoute
    {
        return DungeonRoute::when(is_numeric($key), function (EloquentBuilder $builder) use ($key) {
            $builder->where('id', $key);
        }, function (EloquentBuilder $builder) use ($key) {
            $builder->where('public_key', $key);
        })->firstOrFail();
    }

    public function findOwnedOutsideTeamByPublicKey(User $user, string $publicKey): ?DungeonRoute
    {
        return $this->ownedOutsideTeamQuery($user)
            ->where('public_key', $publicKey)
            ->first();
    }

    /**
     * @return LengthAwarePaginator<int, DungeonRoute>
     */
    public function paginateOwnedOutsideTeam(User $user, ?Dungeon $dungeon, int $page, int $perPage): LengthAwarePaginator
    {
        return $this->ownedOutsideTeamQuery($user)
            ->with('dungeon')
            ->when($dungeon !== null, static fn(EloquentBuilder $query) => $query->where('dungeon_id', $dungeon?->id))
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate($perPage, ['*'], 'page', $page);
    }

    public function getOpenToTeamCountsByDungeonId(int $teamId): Collection
    {
        /** @var Collection<int, int> */
        return $this->openToTeamQuery($teamId)
            ->toBase()
            ->selectRaw('dungeon_id, COUNT(*) as aggregate')
            ->groupBy('dungeon_id')
            ->pluck('aggregate', 'dungeon_id');
    }

    public function getOpenToTeamForCards(int $teamId, int $dungeonId): Collection
    {
        return $this->openToTeamQuery($teamId)
            ->where('dungeon_id', $dungeonId)
            ->withCardRelations()
            ->with(['author.roles', 'heroThumbnails'])
            ->withCount('favorites')
            ->get();
    }

    public function lockForUpdate(DungeonRoute $dungeonRoute): void
    {
        DungeonRoute::query()->whereKey($dungeonRoute->id)->lockForUpdate()->first();
    }

    public function getTeamClonesInSeason(int $teamId, int $seasonId, Collection $publicKeys): Collection
    {
        return DungeonRoute::query()
            ->with('author')
            ->whereIn('clone_of', $publicKeys)
            ->where('team_id', $teamId)
            ->where('season_id', $seasonId)
            ->whereNull('upgrade_of_dungeon_route_id')
            ->orderBy('id')
            ->get();
    }

    public function getByIdsForUpdate(array $dungeonRouteIds): Collection
    {
        // Always in the same order, so that two transactions wait for each other instead of deadlocking
        return DungeonRoute::query()->whereKey($dungeonRouteIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    public function updatePublishedStateAndAiProvider(
        DungeonRoute           $dungeonRoute,
        int                    $publishedStateId,
        DungeonRouteAiProvider $aiProvider,
        ?string                $aiModel,
        ?string                $aiClientName,
    ): void {
        DungeonRoute::query()->whereKey($dungeonRoute->id)->update([
            'published_state_id' => $publishedStateId,
            'ai_client_name'     => $aiClientName,
            'ai_provider'        => $aiProvider->value,
            'ai_model'           => $aiModel,
            'ai_managed'         => true,
        ]);
    }

    public function handOverToUser(DungeonRoute $dungeonRoute): void
    {
        if (!$dungeonRoute->isManagedByAi()) {
            return;
        }

        DungeonRoute::query()->whereKey($dungeonRoute->id)->toBase()->update(['ai_managed' => false]);

        $dungeonRoute->ai_managed = false;
        $dungeonRoute->syncOriginalAttribute('ai_managed');
    }

    /**
     * {@inheritDoc}
     */
    public function getAuthorIdsOnOlderMappingVersion(int $dungeonId, int $gameVersionId, int $version, Carbon $updatedSince): array
    {
        return $this->onOlderMappingVersionQuery($dungeonId, $gameVersionId, $version)
            ->where('dungeon_routes.updated_at', '>=', $updatedSince)
            ->distinct()
            ->pluck('dungeon_routes.author_id')
            ->map(static fn($authorId): int => (int)$authorId)
            ->filter(static fn(int $authorId): bool => $authorId > 0)
            ->values()
            ->all();
    }

    public function countAll(): int
    {
        return DungeonRoute::count();
    }

    public function countWithoutAuthor(): int
    {
        return DungeonRoute::where('author_id', '<=', 0)->count();
    }

    public function countWithAuthorByPublishedState(int $publishedStateId): int
    {
        return DungeonRoute::where('published_state_id', $publishedStateId)
            ->where('author_id', '>', 0)
            ->count();
    }

    public function countForAuthorOnOlderMappingVersion(int $authorId, int $dungeonId, int $gameVersionId, int $version): int
    {
        return $this->onOlderMappingVersionQuery($dungeonId, $gameVersionId, $version)
            ->where('dungeon_routes.author_id', $authorId)
            ->count();
    }

    /**
     * @return EloquentBuilder<DungeonRoute>
     */
    private function taggedByAuthorQuery(string $tagName, ?User $author): EloquentBuilder
    {
        return DungeonRoute::query()
            ->when($author !== null, static fn(EloquentBuilder $query) => $query->where('author_id', $author?->id))
            ->whereExists(static fn($query) => $query
                ->select(DB::raw(1))
                ->from('tags')
                ->whereColumn('tags.model_id', 'dungeon_routes.id')
                ->whereColumn('tags.context_id', 'dungeon_routes.author_id')
                ->where('tags.context_class', User::class)
                ->where('tags.model_class', DungeonRoute::class)
                ->where('tags.tag_category_id', TagCategory::ALL[TagCategory::DUNGEON_ROUTE_PERSONAL])
                ->where('tags.name', $tagName));
    }

    /**
     * The user's own routes. A route on a team is left out: its teammates can edit it.
     *
     * @return EloquentBuilder<DungeonRoute>
     */
    private function ownedOutsideTeamQuery(User $user): EloquentBuilder
    {
        return DungeonRoute::query()
            ->where('author_id', $user->id)
            ->where(static fn(EloquentBuilder $query) => $query->whereNull('team_id')->orWhere('team_id', '<=', 0));
    }

    /**
     * The same routes as the team's own route table shows to its members, whatever their role.
     *
     * @return EloquentBuilder<DungeonRoute>
     */
    private function openToTeamQuery(int $teamId): EloquentBuilder
    {
        return DungeonRoute::query()
            ->visible()
            ->where('team_id', $teamId)
            ->whereIn('published_state_id', DungeonRoute::OPEN_TO_TEAM_PUBLISHED_STATE_IDS)
            ->where(static fn(EloquentBuilder $query) => $query->whereNull('expires_at')->orWhere('expires_at', 0));
    }

    /**
     * @return EloquentBuilder<DungeonRoute>
     */
    private function onOlderMappingVersionQuery(int $dungeonId, int $gameVersionId, int $version): EloquentBuilder
    {
        return DungeonRoute::query()
            ->whereIn('dungeon_routes.mapping_version_id', MappingVersion::query()
                ->select('mapping_versions.id')
                ->where('mapping_versions.dungeon_id', $dungeonId)
                ->where('mapping_versions.game_version_id', $gameVersionId)
                ->where('mapping_versions.version', '<', $version))
            ->whereNull('dungeon_routes.expires_at')
            ->whereNull('dungeon_routes.upgrade_of_dungeon_route_id')
            ->where('dungeon_routes.demo', false);
    }
}
