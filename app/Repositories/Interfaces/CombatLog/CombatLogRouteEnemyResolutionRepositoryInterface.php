<?php

namespace App\Repositories\Interfaces\CombatLog;

use App\Models\CombatLog\CombatLogRouteEnemyResolution;
use App\Models\Dungeon;
use App\Models\Mapping\MappingVersion;
use App\Repositories\BaseRepositoryInterface;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * @method CombatLogRouteEnemyResolution                  create(array<string, mixed> $attributes)
 * @method CombatLogRouteEnemyResolution|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method CombatLogRouteEnemyResolution                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method CombatLogRouteEnemyResolution                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                                           save(CombatLogRouteEnemyResolution $model)
 * @method bool                                           update(CombatLogRouteEnemyResolution $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                                           delete(CombatLogRouteEnemyResolution $model)
 * @method Collection<int, CombatLogRouteEnemyResolution> all()
 * @method bool                                           exists(array<int, string> $columns)
 */
interface CombatLogRouteEnemyResolutionRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Deletes the resolutions recorded before $cutoff, in batches, and answers how many rows went.
     */
    public function deleteOlderThan(CarbonInterface $cutoff, int $batchSize): int;

    /**
     * A page of the dungeon's resolutions in ascending id order, starting after $afterId. Fetches one row MORE than
     * $limit so the caller can tell whether another page exists (pop it before handing the page to anyone).
     *
     * @param  int[]|null                                     $npcIds
     * @return Collection<int, CombatLogRouteEnemyResolution>
     */
    public function getPageAfterId(
        Dungeon          $dungeon,
        int              $afterId,
        int              $limit,
        ?int             $mappingVersionId = null,
        ?array           $npcIds = null,
        ?CarbonInterface $since = null,
        ?float           $minDistance = null,
    ): Collection;

    /**
     * The resolutions of the dungeon in the mapping version, read one at a time.
     *
     * @param  int[]|null                                         $npcIds
     * @return LazyCollection<int, CombatLogRouteEnemyResolution>
     */
    public function cursorForHeatmap(Dungeon $dungeon, MappingVersion $mappingVersion, ?array $npcIds, ?float $minDistance): LazyCollection;

    /**
     * The resolutions of the dungeon in the mapping version, in ascending id order.
     *
     * @param  int[]|null                                     $npcIds
     * @return Collection<int, CombatLogRouteEnemyResolution>
     */
    public function getForAnalysis(Dungeon $dungeon, MappingVersion $mappingVersion, ?array $npcIds, ?float $minDistance): Collection;

    /**
     * The resolutions of the dungeon in the mapping version that are furthest off, furthest first.
     *
     * @param  int[]|null                                     $npcIds
     * @return Collection<int, CombatLogRouteEnemyResolution>
     */
    public function getFurthest(Dungeon $dungeon, MappingVersion $mappingVersion, ?array $npcIds, ?float $minDistance, int $limit): Collection;

    /**
     * The local routes with the furthest resolution, furthest first. Imported resolutions are left out: their route id
     * belongs to the deployment they came from.
     *
     * @param  int[]|null           $npcIds
     * @return Collection<int, int>
     */
    public function getFurthestDungeonRouteIds(Dungeon $dungeon, MappingVersion $mappingVersion, ?array $npcIds, ?float $minDistance, int $limit): Collection;

    /**
     * @return Collection<int, int> npc_id => resolution count, most resolutions first
     */
    public function getCountsPerNpc(Dungeon $dungeon, MappingVersion $mappingVersion): Collection;

    /**
     * @return Collection<int, int> mapping_version_id => resolution count
     */
    public function getCountsPerMappingVersion(Dungeon $dungeon): Collection;

    /**
     * Counts what this environment recorded itself, so imported resolutions are left out.
     *
     * @param  int[]                $dungeonRouteIds
     * @return Collection<int, int> dungeon_route_id => resolution count
     */
    public function getCountsPerDungeonRoute(array $dungeonRouteIds): Collection;

    /**
     * How many routes have a resolution in the mapping version. The same route id from two sources is two routes.
     */
    public function countDungeonRoutes(Dungeon $dungeon, MappingVersion $mappingVersion): int;

    /**
     * @return int The number of resolutions deleted
     */
    public function deleteByDungeonId(int $dungeonId): int;
}
