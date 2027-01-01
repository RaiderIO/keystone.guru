<?php

namespace App\Service\DungeonRoute;

use App\Http\Controllers\Traits\ChangesDungeonRoute;
use App\Jobs\RefreshEnemyForces;
use App\Jobs\UpgradeDungeonRouteMappingVersion;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteScheduledPublish;
use App\Models\Mapping\MappingVersion;
use App\Models\Patreon\PatreonBenefit;
use App\Models\PublishedState;
use App\Models\User;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteEnemyRaidMarkerRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\DungeonStartRepositoryInterface;
use App\Repositories\Interfaces\KillZone\KillZoneEnemyRepositoryInterface;
use App\Repositories\Interfaces\PageViewRepositoryInterface;
use App\Service\DungeonRoute\Logging\DungeonRouteServiceLoggingInterface;
use Exception;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

readonly class DungeonRouteService implements DungeonRouteServiceInterface
{
    use ChangesDungeonRoute;

    private const int POPULARITY_UPDATE_CHUNK_SIZE = 1000;

    public function __construct(
        private DungeonRouteRepositoryInterface                $dungeonRouteRepository,
        private KillZoneEnemyRepositoryInterface               $killZoneEnemyRepository,
        private DungeonRouteEnemyRaidMarkerRepositoryInterface $dungeonRouteEnemyRaidMarkerRepository,
        private DungeonStartRepositoryInterface                $dungeonStartRepository,
        private PageViewRepositoryInterface                    $pageViewRepository,
        private ThumbnailServiceInterface                      $thumbnailService,
        private DungeonRouteServiceLoggingInterface            $log,
    ) {
    }

    public function updatePopularity(): int
    {
        $updatedRouteCount = 0;
        $resetRouteCount   = 0;

        try {
            $this->log->updatePopularityStart();

            // Reading page_views inside the UPDATE itself takes shared next-key locks that block every page view insert until it commits
            $viewCountsByRouteId = $this->pageViewRepository->getViewCountsByModelIdSince(
                DungeonRoute::class,
                now()->subDays(config('keystoneguru.discover.service.popular_days')),
            );

            foreach ($viewCountsByRouteId->chunk(self::POPULARITY_UPDATE_CHUNK_SIZE) as $chunk) {
                $updatedRouteCount += $this->updatePopularityFromViewCounts($chunk);
            }

            // The popularity is a multiple of the recent views, so without any it is 0
            $resetRouteCount = $this->dungeonRouteRepository->resetPopularityExcept(
                $viewCountsByRouteId->keys(),
                self::POPULARITY_UPDATE_CHUNK_SIZE,
            );
        } finally {
            $this->log->updatePopularityEnd(updatedRouteCount: $updatedRouteCount, resetRouteCount: $resetRouteCount);
        }

        return $updatedRouteCount + $resetRouteCount;
    }

    public function updateRating(): int
    {
        $updatedRouteCount = 0;

        try {
            $this->log->updateRatingStart();

            $updatedRouteCount = DB::update('
            UPDATE dungeon_routes, (
                SELECT dungeon_route_id, truncate(avg(dungeon_route_ratings.rating), 1) as ratingAvg, count(dungeon_route_ratings.rating) as ratingCount
                            FROM dungeon_route_ratings
                            GROUP BY dungeon_route_ratings.dungeon_route_id
                ) as ratings
            SET dungeon_routes.rating = ratings.ratingAvg, dungeon_routes.rating_count = ratings.ratingCount
            WHERE dungeon_routes.id = ratings.dungeon_route_id
        ');
        } finally {
            $this->log->updateRatingEnd(updatedRouteCount: $updatedRouteCount);
        }

        return $updatedRouteCount;
    }

    public function refreshOutdatedThumbnails(): int
    {
        $routes = collect();

        $sendResult = true;

        try {
            $this->log->refreshOutdatedThumbnailsStart();

            $dungeonRoutesWithExpiredThumbnails = $this->dungeonRouteRepository->getDungeonRoutesWithExpiredThumbnails();

            // All routes that come from the above will need their thumbnails regenerated, loop over them and queue the jobs at once
            foreach ($dungeonRoutesWithExpiredThumbnails as $dungeonRoute) {
                $sendResult = $this->thumbnailService->queueThumbnailRefresh($dungeonRoute) && $sendResult;
            }
        } finally {
            $this->log->refreshOutdatedThumbnailsEnd(queuedRouteCount: $routes->count(), sendResult: $sendResult);
        }

        return 0;
    }

    public function deleteExpiredDungeonRoutes(): int
    {
        $deletedRouteCount = 0;

        try {
            $this->log->deleteOutdatedDungeonRoutesStart();

            DungeonRoute::with([
                'brushLines',
                'paths',
                'killZones',
                'liveSessions',
            ])
                ->where('expires_at', '<', Carbon::now())
                ->where('expires_at', '!=', 0)
                ->whereNotNull('expires_at')
                ->chunkById(100, function ($dungeonRoutes) use (&$deletedRouteCount) {
                    foreach ($dungeonRoutes as $dungeonRoute) {
                        /** @var DungeonRoute $dungeonRoute */
                        try {
                            $dungeonRoute->delete();
                            $deletedRouteCount++;
                        } catch (Exception $ex) {
                            $this->log->deleteOutdatedDungeonRouteException(dungeonRouteId: $dungeonRoute->id, ex: $ex);
                        }
                    }
                });
        } finally {
            $this->log->deleteOutdatedDungeonRoutesEnd(deletedRouteCount: $deletedRouteCount);
        }

        return $deletedRouteCount;
    }

    public function touchRoutesForTeam(int $teamId): int
    {
        $updatedRouteCount = 0;

        try {
            $this->log->touchRoutesForTeamStart(teamId: $teamId);

            $now = now()->toDateTimeString();

            // A thumbnail that was fresh before the touch stays fresh, so the touch does not queue a re-render
            // of every route of the team. MySQL assigns a single-table UPDATE left to right, so the IF() must
            // come before updated_at to still compare against its old value. toBase() stops Eloquent from
            // prepending its own updated_at assignment.
            $updatedRouteCount = DungeonRoute::query()
                ->where('team_id', $teamId)
                ->toBase()
                ->update([
                    // @phpstan-ignore argument.type ($now is a server-generated timestamp, and update() cannot bind a value inside a raw expression)
                    'thumbnail_updated_at' => DB::raw(sprintf("IF(thumbnail_updated_at >= updated_at, '%s', thumbnail_updated_at)", $now)),
                    'updated_at'           => $now,
                ]);
        } finally {
            $this->log->touchRoutesForTeamEnd(teamId: $teamId, updatedRouteCount: $updatedRouteCount);
        }

        return $updatedRouteCount;
    }

    /**
     * @throws \Throwable
     */
    public function upgradeMappingVersion(DungeonRoute $dungeonRoute): void
    {
        $newMappingVersionId = $dungeonRoute->dungeon->getCurrentMappingVersionOrFail(
            $dungeonRoute->getMappingVersionOrFail()->gameVersion,
        )->id;

        // Carry the chosen dungeon start over to the new mapping version (matched by comment)
        $newDungeonStartId = $this->remapDungeonStartId($dungeonRoute, $newMappingVersionId);

        DB::transaction(function () use ($dungeonRoute, $newMappingVersionId, $newDungeonStartId): void {
            $this->dungeonRouteRepository->update($dungeonRoute, [
                'mapping_version_id' => $newMappingVersionId,
                'dungeon_start_id'   => $newDungeonStartId,
            ]);

            $killZoneIds = $dungeonRoute->killZones->pluck('id');

            // Reset enemy_id so we don't keep stale references to the old mapping version
            $this->killZoneEnemyRepository->resetEnemyIdByKillZoneIds($killZoneIds);

            // Re-resolve enemy_id against the new mapping version
            $this->killZoneEnemyRepository->updateEnemyIdsByMappingVersion($dungeonRoute->id, $newMappingVersionId);

            // Remove enemies that do not exist in the new mapping version
            $this->killZoneEnemyRepository->deleteOrphanedByKillZoneIds($killZoneIds);

            // Reset enemy_id so we don't keep stale raid marker references to the old mapping version
            $this->dungeonRouteEnemyRaidMarkerRepository->resetEnemyIdByDungeonRouteId($dungeonRoute->id);

            // Re-resolve enemy_id against the new mapping version
            $this->dungeonRouteEnemyRaidMarkerRepository->updateEnemyIdsByMappingVersion($dungeonRoute->id, $newMappingVersionId);

            // Remove raid markers whose enemy does not exist in the new mapping version
            $this->dungeonRouteEnemyRaidMarkerRepository->deleteOrphanedByDungeonRouteId($dungeonRoute->id);

            // Refresh the enemy forces
            new RefreshEnemyForces($dungeonRoute->id)->handle();
        });

        DungeonRoute::dropCaches($dungeonRoute->id);
    }

    /**
     * Finds the dungeon start in the new mapping version that matches the route's currently chosen start,
     * matched by the dungeon_starts.comment field. Returns null when the route has no chosen start, the old
     * start is gone, it has no comment to match on, or no matching start exists in the new mapping version
     * (which later falls back to the first dungeon start).
     */
    private function remapDungeonStartId(DungeonRoute $dungeonRoute, int $newMappingVersionId): ?int
    {
        if ($dungeonRoute->dungeon_start_id === null) {
            return null;
        }

        return $this->dungeonStartRepository->findMatchingDungeonStartIdInMappingVersion(
            $dungeonRoute->dungeon_start_id,
            $newMappingVersionId,
        );
    }

    public function upgradeMappingVersionBulk(MappingVersion $mappingVersion): int
    {
        if ($mappingVersion->isLatestForDungeon()) {
            return 0;
        }

        $count = 0;

        DungeonRoute::query()
            ->where('mapping_version_id', $mappingVersion->id)
            ->chunkById(100, function (EloquentCollection $dungeonRoutes) use (&$count): void {
                foreach ($dungeonRoutes as $dungeonRoute) {
                    UpgradeDungeonRouteMappingVersion::dispatch($dungeonRoute);
                    $count++;
                }
            });

        return $count;
    }

    public function publishScheduledDungeonRoutes(): int
    {
        $publishedCount = 0;

        try {
            $this->log->publishScheduledDungeonRoutesStart();

            /** @var Collection<int, DungeonRouteScheduledPublish> $scheduledPublishes */
            $scheduledPublishes = DungeonRouteScheduledPublish::query()
                ->where('publish_at', '<=', now())
                ->with([
                    'user',
                    'dungeonRoute.team',
                    'dungeonRoute.dungeon',
                    'dungeonRoute.author',
                    'dungeonRoute.mappingVersion.enemies',
                    // .npc because KillZone::getEnemies() loads it - without it that is a query per kill zone
                    'dungeonRoute.killZones.enemies.npc',
                ])
                ->get();

            foreach ($scheduledPublishes as $scheduledPublish) {
                $dungeonRoute   = $scheduledPublish->dungeonRoute;
                $publishedState = $scheduledPublish->published_state;

                // Schedules created before the scheduler was recorded have no user_id; those publish unchecked
                if ($scheduledPublish->user_id !== null &&
                    ($scheduledPublish->user === null ||
                        Gate::forUser($scheduledPublish->user)->denies('cancel-scheduled-publish', $dungeonRoute))) {
                    $this->log->publishScheduledDungeonRouteSkippedSchedulerNotAllowed(dungeonRouteId: $dungeonRoute->id, scheduledPublishId: $scheduledPublish->id, userId: $scheduledPublish->user_id);
                    $scheduledPublish->delete();
                    continue;
                }

                if ($publishedState === PublishedState::WORLD_WITH_LINK &&
                    ($dungeonRoute->author === null || !$dungeonRoute->author->hasPatreonBenefit(PatreonBenefit::UNLISTED_ROUTES))) {
                    $this->log->publishScheduledDungeonRouteSkippedNoPatreon(dungeonRouteId: $dungeonRoute->id, scheduledPublishId: $scheduledPublish->id);
                    $scheduledPublish->delete();
                    continue;
                }

                if ($publishedState === PublishedState::WORLD && !$dungeonRoute->dungeon->active) {
                    $this->log->publishScheduledDungeonRouteSkippedInactiveDungeon(dungeonRouteId: $dungeonRoute->id, dungeonId: $dungeonRoute->dungeon_id, scheduledPublishId: $scheduledPublish->id);
                    $scheduledPublish->delete();
                    continue;
                }

                // An upgrade draft may never be published on its own; deleting the schedule rather than
                // leaving it makes this visible instead of silently "succeeding" every run
                if ($dungeonRoute->is_upgrade_draft) {
                    $this->log->publishScheduledDungeonRouteSkippedUpgradeDraft(dungeonRouteId: $dungeonRoute->id, scheduledPublishId: $scheduledPublish->id);
                    $scheduledPublish->delete();
                    continue;
                }

                if (!$dungeonRoute->hasKilledAllRequiredEnemies()) {
                    $this->log->publishScheduledDungeonRouteSkippedRequiredEnemiesNotKilled(dungeonRouteId: $dungeonRoute->id, scheduledPublishId: $scheduledPublish->id);
                    $scheduledPublish->delete();
                    continue;
                }

                $dungeonRoute->published_state_id = PublishedState::ALL[$publishedState];

                if ($publishedState === PublishedState::WORLD) {
                    $dungeonRoute->published_at = now();
                }

                $dungeonRoute->save();
                $scheduledPublish->delete();
                $publishedCount++;
            }
        } finally {
            $this->log->publishScheduledDungeonRoutesEnd(publishedCount: $publishedCount);
        }

        return $publishedCount;
    }

    public function publishToTeam(DungeonRoute $dungeonRoute, User $user): bool
    {
        if ($dungeonRoute->published_state_id !== PublishedState::ALL[PublishedState::UNPUBLISHED]) {
            return true;
        }

        if (Gate::forUser($user)->denies('publish', [$dungeonRoute, PublishedState::TEAM])) {
            return false;
        }

        $beforeDungeonRoute = clone $dungeonRoute;

        $dungeonRoute->published_state_id = PublishedState::ALL[PublishedState::TEAM];
        // Joining a team is not an edit of the route
        DungeonRoute::withoutTimestamps(static fn(): bool => $dungeonRoute->save());

        $this->dungeonRouteChanged($dungeonRoute->load('team'), $beforeDungeonRoute, $dungeonRoute);

        return true;
    }

    /**
     * @param Collection<int, int> $viewCountsByRouteId
     */
    private function updatePopularityFromViewCounts(Collection $viewCountsByRouteId): int
    {
        $viewCountRows = [];
        $bindings      = [];
        foreach ($viewCountsByRouteId as $routeId => $viewCount) {
            $viewCountRows[] = 'ROW(?, ?)';
            $bindings[]      = $routeId;
            $bindings[]      = $viewCount;
        }

        return DB::update(sprintf('
            UPDATE dungeon_routes
            INNER JOIN (VALUES %s) AS view_counts (model_id, views)
                ON view_counts.model_id = dungeon_routes.id
            INNER JOIN mapping_versions AS route_mapping_versions
                ON route_mapping_versions.id = dungeon_routes.mapping_version_id
            INNER JOIN (
                SELECT dungeon_id, game_version_id, MAX(id) as id
                FROM mapping_versions
                GROUP BY mapping_versions.dungeon_id, mapping_versions.game_version_id
            ) as latest_mapping_version_ids
                ON latest_mapping_version_ids.dungeon_id = dungeon_routes.dungeon_id
                AND latest_mapping_version_ids.game_version_id = route_mapping_versions.game_version_id
            SET dungeon_routes.popularity = view_counts.views
            /*
                This will calculate a number between 1 and 0 depending on the age of the route. A new route will generate 1.
                A route at popularityFalloffDays days will produce 0. This will ensure that old routes fall off the
                popularity board over time and the overview stays fresh
            */
                * GREATEST(0, (1 - DATEDIFF(NOW(), dungeon_routes.updated_at) / ?))
            /*
                Adds a penalty if your route does not use the latest mapping version for your dungeon in the game version of your mapping version
             */
                * IF(dungeon_routes.mapping_version_id = latest_mapping_version_ids.id, 1, ?)
            /*
               Only public routes can have their popularity updated for performance reasons
             */
            WHERE dungeon_routes.published_state_id IN (?)
            /*
                If your route is cloned, it cannot show up in any popularity pages
             */
                AND dungeon_routes.clone_of IS NULL
        ', implode(', ', $viewCountRows)), [
            ...$bindings,
            config('keystoneguru.discover.service.popular_falloff_days'),
            config('keystoneguru.discover.service.popular_out_of_date_mapping_version_penalty'),
            implode(',', [PublishedState::ALL[PublishedState::WORLD]]),
        ]);
    }
}
