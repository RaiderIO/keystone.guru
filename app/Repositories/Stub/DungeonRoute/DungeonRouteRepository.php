<?php

namespace App\Repositories\Stub\DungeonRoute;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAiProvider;
use App\Models\DungeonRoute\DungeonRouteCollection;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Models\User;
use App\Repositories\Database\DungeonRoute\Dtos\KillZoneEnemyForces;
use App\Repositories\Database\DungeonRoute\Dtos\SimilarDungeonRoute;
use App\Repositories\Database\DungeonRoute\Dtos\WeeklyRoute;
use App\Repositories\Interfaces\DungeonRoute\Dtos\DungeonRouteSearchFilter;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Stub\StubRepository;
use Closure;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class DungeonRouteRepository extends StubRepository implements DungeonRouteRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(DungeonRoute::class);
    }

    public function generateRandomPublicKey(): string
    {
        // Just do something that is mostly unique
        return md5(uniqid());
    }
    /**
     * @param  Collection<int, DungeonRoute>|null $dungeonRoutes
     * @return Collection<int, DungeonRoute>
     */
    public function getDungeonRoutesWithExpiredThumbnails(?Collection $dungeonRoutes = null): Collection
    {
        return $dungeonRoutes ?? collect();
    }

    /**
     * @param Collection<int, int> $dungeonRouteIds
     */
    public function stampLastAccessedAt(Collection $dungeonRouteIds): int
    {
        return $dungeonRouteIds->count();
    }

    /**
     * @param Collection<int, int> $dungeonRouteIds
     */
    public function stampLastHeroAt(Collection $dungeonRouteIds): int
    {
        return $dungeonRouteIds->count();
    }

    /**
     * @return Collection<int, DungeonRoute>
     */
    public function getFavoritedPublicRoutesChangedBetween(Carbon $changedAfter, Carbon $changedBefore): Collection
    {
        return collect();
    }

    /**
     * @return Collection<int, DungeonRoute>
     */
    public function getFollowedCreatorPublicRoutesChangedBetween(Carbon $changedAfter, Carbon $changedBefore): Collection
    {
        return collect();
    }

    /**
     * @return Collection<int, DungeonRoute>
     */
    public function getFavoritedRoutesMadePrivateBetween(Carbon $madePrivateAfter, Carbon $madePrivateBefore): Collection
    {
        return collect();
    }

    /**
     * @return Collection<int, int>
     */
    public function getDungeonRouteIdsWithInactiveThumbnails(Carbon $inactiveSince, int $limit): Collection
    {
        return collect();
    }

    /**
     * @param Collection<int, int> $dungeonRouteIds
     */
    public function resetThumbnailTimestamps(Collection $dungeonRouteIds): int
    {
        return $dungeonRouteIds->count();
    }

    public function resetThumbnailRefreshQueuedAt(int $dungeonRouteId): int
    {
        return 1;
    }

    /**
     * @return Collection<string, Collection<int, WeeklyRoute>>
     */
    public function getWeeklyRoutes(GameServerRegion $region, ?Dungeon $dungeon = null, ?Season $season = null): Collection
    {
        return collect();
    }

    /**
     * @return Collection<int, SimilarDungeonRoute>
     */
    public function findSimilarRoutes(DungeonRoute $dungeonRoute, int $limit = 5): Collection
    {
        return collect();
    }

    /**
     * @return Collection<int, DungeonRoute>
     */
    public function findRoutes(DungeonRouteSearchFilter $filter): Collection
    {
        return collect();
    }

    public function findWithChallengeModeRunData(int $dungeonRouteId): ?DungeonRoute
    {
        return null;
    }

    public function findCombatLogRouteByPublicKey(?string $publicKey): ?DungeonRoute
    {
        return null;
    }

    /**
     * @return Collection<int, KillZoneEnemyForces>
     */
    public function getEnemyForcesPerKillZone(DungeonRoute $dungeonRoute): Collection
    {
        return collect();
    }

    /**
     * @param  Collection<int, DungeonRoute>                         $dungeonRoutes
     * @return Collection<int, Collection<int, KillZoneEnemyForces>>
     */
    public function getEnemyForcesPerKillZoneForRoutes(Collection $dungeonRoutes): Collection
    {
        return collect();
    }

    /**
     * @param Collection<int, int>|null                    $dungeonIds
     * @param Closure(Collection<int, DungeonRoute>): void $callback
     */
    public function chunkBySeasonAndDungeonIds(?Season $season, ?Collection $dungeonIds, int $chunkSize, Closure $callback): void
    {
    }

    public function getClonesOf(Collection $publicKeys): Collection
    {
        return collect();
    }

    public function getTaggedByAuthor(string $tagName, ?User $author, int $limit): Collection
    {
        return collect();
    }

    public function countTaggedByAuthor(string $tagName, ?User $author): int
    {
        return 0;
    }

    public function hasNonSandboxRoutesByAuthor(User $user): bool
    {
        return false;
    }

    public function findByPublicKey(string $publicKey): ?DungeonRoute
    {
        return null;
    }

    public function hasRoutesWithoutExpiryByAuthor(User $user): bool
    {
        return false;
    }

    public function getWithoutExpiryByAuthorAndPublicKeys(User $user, array $publicKeys): Collection
    {
        return collect();
    }

    public function getWithoutExpiryByAuthorAndIds(User $user, array $dungeonRouteIds): Collection
    {
        return collect();
    }

    public function getTeamClonesInSeason(int $teamId, int $seasonId, Collection $publicKeys): Collection
    {
        return collect();
    }

    public function getByIdsForUpdate(array $dungeonRouteIds): Collection
    {
        return collect();
    }

    public function getOpenToTeamCountsByDungeonId(int $teamId): Collection
    {
        return collect();
    }

    public function getOpenToTeamForCards(int $teamId, int $dungeonId): Collection
    {
        return collect();
    }

    public function getWithoutExpiryByAuthorAndSeasonWithHasEnemyForces(User $user, Season $season): EloquentCollection
    {
        return new EloquentCollection();
    }

    public function getByCollectionAndPublishedStateIds(DungeonRouteCollection $dungeonRouteCollection, Collection $publishedStateIds): Collection
    {
        return collect();
    }

    public function getIdAndDungeonIdByIds(Collection $dungeonRouteIds): Collection
    {
        return collect();
    }

    public function findByIdOrPublicKeyOrFail(int|string|null $key): DungeonRoute
    {
        throw new ModelNotFoundException();
    }

    public function findOwnedOutsideTeamByPublicKey(User $user, string $publicKey): ?DungeonRoute
    {
        return null;
    }

    /**
     * @return LengthAwarePaginator<int, DungeonRoute>
     */
    public function paginateOwnedOutsideTeam(User $user, ?Dungeon $dungeon, int $page, int $perPage): LengthAwarePaginator
    {
        return new LengthAwarePaginator([], 0, $perPage, $page);
    }

    public function lockForUpdate(DungeonRoute $dungeonRoute): void
    {
    }

    public function updatePublishedStateAndAiProvider(
        DungeonRoute           $dungeonRoute,
        int                    $publishedStateId,
        DungeonRouteAiProvider $aiProvider,
        ?string                $aiModel,
        ?string                $aiClientName,
    ): void {
    }

    public function handOverToUser(DungeonRoute $dungeonRoute): void
    {
    }

    public function getAuthorIdsOnOlderMappingVersion(int $dungeonId, int $gameVersionId, int $version, Carbon $updatedSince): array
    {
        return [];
    }

    public function countAll(): int
    {
        return 0;
    }

    public function countWithoutAuthor(): int
    {
        return 0;
    }

    public function countWithAuthorByPublishedState(int $publishedStateId): int
    {
        return 0;
    }

    public function countForAuthorOnOlderMappingVersion(int $authorId, int $dungeonId, int $gameVersionId, int $version): int
    {
        return 0;
    }
}
