<?php

namespace App\Repositories\Interfaces\DungeonRoute;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAiProvider;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Models\User;
use App\Repositories\BaseRepositoryInterface;
use App\Repositories\Database\DungeonRoute\Dtos\KillZoneEnemyForces;
use App\Repositories\Database\DungeonRoute\Dtos\SimilarDungeonRoute;
use App\Repositories\Database\DungeonRoute\Dtos\WeeklyRoute;
use App\Repositories\Interfaces\DungeonRoute\Dtos\DungeonRouteSearchFilter;
use Closure;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @method DungeonRoute                  create(array<string, mixed> $attributes)
 * @method DungeonRoute|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method DungeonRoute                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method DungeonRoute                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                          save(DungeonRoute $model)
 * @method bool                          update(DungeonRoute $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                          delete(DungeonRoute $model)
 * @method Collection<int, DungeonRoute> all()
 * @method bool                          exists(array<string, mixed> $columns)
 */
interface DungeonRouteRepositoryInterface extends BaseRepositoryInterface
{
    public function generateRandomPublicKey(): string;

    /**
     * @param  Collection<int, DungeonRoute>|null $dungeonRoutes
     * @return Collection<int, DungeonRoute>
     */
    public function getDungeonRoutesWithExpiredThumbnails(?Collection $dungeonRoutes = null): Collection;

    /**
     * Sets last_accessed_at to now for the given routes that were not yet accessed today, without touching
     * updated_at.
     *
     * @param  Collection<int, int> $dungeonRouteIds
     * @return int                  The amount of routes that were stamped.
     */
    public function stampLastAccessedAt(Collection $dungeonRouteIds): int;

    /**
     * Sets last_hero_at to now for the given routes, without touching updated_at.
     *
     * @param  Collection<int, int> $dungeonRouteIds
     * @return int                  The amount of routes that were stamped.
     */
    public function stampLastHeroAt(Collection $dungeonRouteIds): int;

    /**
     * Publicly listed, non-sandbox, non-demo routes whose content_updated_at lies in [$changedAfter, $changedBefore)
     * and that somebody other than their author favorited, with `dungeon` and `favorites` loaded.
     *
     * @return Collection<int, DungeonRoute>
     */
    public function getFavoritedPublicRoutesChangedBetween(Carbon $changedAfter, Carbon $changedBefore): Collection;

    /**
     * Publicly listed, non-sandbox, non-demo routes whose content_updated_at lies in [$changedAfter, $changedBefore)
     * and whose author somebody follows, with `dungeon` and `author` loaded.
     *
     * @return Collection<int, DungeonRoute>
     */
    public function getFollowedCreatorPublicRoutesChangedBetween(Carbon $changedAfter, Carbon $changedBefore): Collection;

    /**
     * Non-sandbox, non-demo routes that are unpublished or shared with their team only, whose made_private_at lies
     * in [$madePrivateAfter, $madePrivateBefore) and that somebody other than their author favorited, with
     * `favorites` loaded.
     *
     * @return Collection<int, DungeonRoute>
     */
    public function getFavoritedRoutesMadePrivateBetween(Carbon $madePrivateAfter, Carbon $madePrivateBefore): Collection;

    /**
     * The IDs of routes that have a standard or front page thumbnail while neither their last edit nor their
     * last display is more recent than $inactiveSince. Custom (API) thumbnails do not count.
     *
     * @return Collection<int, int>
     */
    public function getDungeonRouteIdsWithInactiveThumbnails(Carbon $inactiveSince, int $limit): Collection;

    /**
     * Puts the thumbnail timestamps of the given routes back to their never-rendered defaults, so the next
     * display queues a render. Does not touch updated_at.
     *
     * @param Collection<int, int> $dungeonRouteIds
     */
    public function resetThumbnailTimestamps(Collection $dungeonRouteIds): int;

    /**
     * @param  Season|null                                      $season Defaults to the current season in $region.
     * @return Collection<string, Collection<int, WeeklyRoute>>
     */
    public function getWeeklyRoutes(GameServerRegion $region, ?Dungeon $dungeon = null, ?Season $season = null): Collection;

    /** @return Collection<int, SimilarDungeonRoute> */
    public function findSimilarRoutes(DungeonRoute $dungeonRoute, int $limit = 5): Collection;

    /**
     * Gets the summed enemy forces for each kill zone (pull) in the given route, ordered by the kill
     * zone's index, along with whether that pull contains a boss. Used to render the "route
     * fingerprint" bar graph. Single aggregate query mirroring the enemy-forces accounting of
     * DungeonRoute::getEnemyForces() but grouped per pull instead of per route.
     *
     * @return Collection<int, KillZoneEnemyForces>
     */
    public function getEnemyForcesPerKillZone(DungeonRoute $dungeonRoute): Collection;

    /**
     * Batched variant of {@see self::getEnemyForcesPerKillZone()} - fetches the per-pull enemy forces
     * for an entire collection of routes (e.g. a leaderboard page) in O(1) queries instead of one
     * query per route, keyed by dungeon route id.
     *
     * @param  Collection<int, DungeonRoute>                         $dungeonRoutes
     * @return Collection<int, Collection<int, KillZoneEnemyForces>>
     */
    public function getEnemyForcesPerKillZoneForRoutes(Collection $dungeonRoutes): Collection;

    /**
     * @return Collection<int, DungeonRoute>
     */
    public function findRoutes(DungeonRouteSearchFilter $filter): Collection;

    public function findCombatLogRouteByPublicKey(?string $publicKey): ?DungeonRoute;

    /**
     * Chunks all dungeon routes of the given season and/or dungeons, passing each chunk to the given callback.
     *
     * @param Collection<int, int>|null                    $dungeonIds
     * @param Closure(Collection<int, DungeonRoute>): void $callback
     */
    public function chunkBySeasonAndDungeonIds(?Season $season, ?Collection $dungeonIds, int $chunkSize, Closure $callback): void;

    /**
     * The routes cloned from one of the given routes, holding only the columns needed to tell which season
     * each clone is in and who made it.
     *
     * @param  Collection<int, string>       $publicKeys
     * @return Collection<int, DungeonRoute>
     */
    public function getClonesOf(Collection $publicKeys): Collection;

    /**
     * Whether the user authored at least one route that is not a sandbox (try) route.
     */
    public function hasNonSandboxRoutesByAuthor(User $user): bool;

    public function findByPublicKey(string $publicKey): ?DungeonRoute;

    /**
     * Whether the user authored any route that has no expiry set (sandbox routes carry one).
     */
    public function hasRoutesWithoutExpiryByAuthor(User $user): bool;

    /**
     * The user's own routes without an expiry that have one of the public keys, keyed by public key, with their dungeon and mapping version.
     *
     * @param  array<int, string>               $publicKeys
     * @return Collection<string, DungeonRoute>
     */
    public function getWithoutExpiryByAuthorAndPublicKeys(User $user, array $publicKeys): Collection;

    /**
     * The user's own routes without an expiry that have one of the ids, ordered by id, with their dungeon and mapping version.
     *
     * @param  array<int, int>               $dungeonRouteIds
     * @return Collection<int, DungeonRoute>
     */
    public function getWithoutExpiryByAuthorAndIds(User $user, array $dungeonRouteIds): Collection;

    /**
     * Only the id and dungeon id of the routes with the given ids.
     *
     * @param  Collection<int, int>          $dungeonRouteIds
     * @return Collection<int, DungeonRoute>
     */
    public function getIdAndDungeonIdByIds(Collection $dungeonRouteIds): Collection;

    /**
     * Find a route by its numeric id when the key is numeric, otherwise by its public key.
     *
     * @throws ModelNotFoundException
     */
    public function findByIdOrPublicKeyOrFail(int|string|null $key): DungeonRoute;

    /**
     * The user's own route with the public key, unless it is on a team.
     */
    public function findOwnedOutsideTeamByPublicKey(User $user, string $publicKey): ?DungeonRoute;

    /**
     * A page of the user's own routes that are on no team, optionally of one dungeon, most recently updated first, with
     * their dungeon.
     *
     * @return LengthAwarePaginator<int, DungeonRoute>
     */
    public function paginateOwnedOutsideTeam(User $user, ?Dungeon $dungeon, int $page, int $perPage): LengthAwarePaginator;

    /**
     * How many routes of the team its members can open, by the dungeon they are for.
     *
     * @return Collection<int, int> Dungeons without such a route are left out
     */
    public function getOpenToTeamCountsByDungeonId(int $teamId): Collection;

    /**
     * The routes of the team for one dungeon that its members can open, with everything the shared route cards read.
     *
     * @return Collection<int, DungeonRoute>
     */
    public function getOpenToTeamForCards(int $teamId, int $dungeonId): Collection;

    /**
     * Locks the route's row until the surrounding transaction ends.
     */
    public function lockForUpdate(DungeonRoute $dungeonRoute): void;

    /**
     * The route with the values under the lock, which is held until the surrounding transaction ends.
     */
    public function findByIdForUpdate(int $dungeonRouteId): ?DungeonRoute;

    /**
     * Writes columns of one route by its id and touches updated_at. The query builder writes them, so a column that is
     * not fillable is written as well, no model event fires and no value is cast. Correct in a retried transaction,
     * where saving a model that outlives the closure would write nothing.
     *
     * @param  array<string, mixed> $attributes
     * @return int                  The amount of routes that were updated.
     */
    public function updateById(int $dungeonRouteId, array $attributes): int;

    /**
     * The route's upgrade draft, whatever created it. A route has at most one.
     */
    public function findUpgradeDraftOf(int $originalDungeonRouteId): ?DungeonRoute;

    /**
     * @throws ModelNotFoundException When the route has no upgrade draft.
     */
    public function findUpgradeDraftOfOrFail(int $originalDungeonRouteId): DungeonRoute;

    public function findUpgradeDraftIdOf(int $originalDungeonRouteId): ?int;

    /**
     * The team's own copies of these routes that are for this season, published or not.
     *
     * @param  Collection<int, string>       $publicKeys Of the routes that were copied
     * @return Collection<int, DungeonRoute> Oldest first, with their author loaded
     */
    public function getTeamClonesInSeason(int $teamId, int $seasonId, Collection $publicKeys): Collection;

    /**
     * Holds these routes until the transaction ends.
     *
     * @param  array<int, int>               $dungeonRouteIds
     * @return Collection<int, DungeonRoute> By id, with the values under the lock. A deleted route is absent
     */
    public function getByIdsForUpdate(array $dungeonRouteIds): Collection;

    /**
     * Marks a route an AI client just created through the MCP server: its provenance, and that the AI manages it.
     */
    public function updatePublishedStateAndAiProvider(
        DungeonRoute           $dungeonRoute,
        int                    $publishedStateId,
        DungeonRouteAiProvider $aiProvider,
        ?string                $aiModel,
        ?string                $aiClientName,
    ): void;

    /**
     * Hands an AI-managed route over to its user, so the MCP server cannot delete it. Its AI provenance is kept.
     */
    public function handOverToUser(DungeonRoute $dungeonRoute): void;

    /**
     * Writes the enemy forces by key, leaving the given model as it is, so that a retried transaction writes them again.
     */
    public function updateEnemyForces(DungeonRoute $dungeonRoute, int $enemyForces): void;

    /**
     * The authors of the routes that a newer mapping version of their dungeon makes upgradable:
     * routes on a mapping version of that dungeon and game version below $version, edited since
     * $updatedSince, leaving out sandbox routes, demo routes and upgrade drafts.
     *
     * @return array<int, int>
     */
    public function getAuthorIdsOnOlderMappingVersion(int $dungeonId, int $gameVersionId, int $version, Carbon $updatedSince): array;

    /**
     * How many of one user's routes {@see self::getAuthorIdsOnOlderMappingVersion()} counts them for.
     */
    public function countForAuthorOnOlderMappingVersion(int $authorId, int $dungeonId, int $gameVersionId, int $version): int;
}
