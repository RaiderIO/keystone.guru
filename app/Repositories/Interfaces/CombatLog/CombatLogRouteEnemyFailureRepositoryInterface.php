<?php

namespace App\Repositories\Interfaces\CombatLog;

use App\Models\CombatLog\CombatLogRouteEnemyFailure;
use App\Models\Dungeon;
use App\Models\Mapping\MappingVersion;
use App\Repositories\BaseRepositoryInterface;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

/**
 * @method CombatLogRouteEnemyFailure                  create(array<string, mixed> $attributes)
 * @method CombatLogRouteEnemyFailure|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method CombatLogRouteEnemyFailure                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method CombatLogRouteEnemyFailure                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                                        save(CombatLogRouteEnemyFailure $model)
 * @method bool                                        update(CombatLogRouteEnemyFailure $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                                        delete(CombatLogRouteEnemyFailure $model)
 * @method Collection<int, CombatLogRouteEnemyFailure> all()
 * @method bool                                        exists(array<int, string> $columns)
 */
interface CombatLogRouteEnemyFailureRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * A page of the dungeon's failures in ascending id order, starting after $afterId. Fetches one row MORE than
     * $limit so the caller can tell whether another page exists (pop it before handing the page to anyone).
     *
     * @param  int[]|null                                  $npcIds
     * @return Collection<int, CombatLogRouteEnemyFailure>
     */
    public function getPageAfterId(
        Dungeon          $dungeon,
        int              $afterId,
        int              $limit,
        ?int             $mappingVersionId = null,
        ?array           $npcIds = null,
        ?CarbonInterface $since = null,
    ): Collection;

    /**
     * The failures of the dungeon in the mapping version, read one at a time. Those without an npc are only left out
     * when $npcIds asks for specific npcs.
     *
     * @param  int[]                                           $nonZeroEnemyForcesNpcIds The npcs worth enemy forces in the mapping version; empty means none are set yet, so nothing is left out
     * @param  int[]|null                                      $npcIds
     * @return LazyCollection<int, CombatLogRouteEnemyFailure>
     */
    public function cursorForHeatmap(
        Dungeon        $dungeon,
        MappingVersion $mappingVersion,
        array          $nonZeroEnemyForcesNpcIds,
        ?array         $npcIds,
    ): LazyCollection;

    /**
     * The failures of the dungeon in the mapping version that have an npc, read one at a time in ascending id order.
     *
     * @param  int[]                                           $nonZeroEnemyForcesNpcIds See {@see self::cursorForHeatmap()}
     * @param  int[]|null                                      $npcIds
     * @return LazyCollection<int, CombatLogRouteEnemyFailure>
     */
    public function cursorForAnalysis(
        Dungeon        $dungeon,
        MappingVersion $mappingVersion,
        array          $nonZeroEnemyForcesNpcIds,
        ?array         $npcIds,
    ): LazyCollection;

    /**
     * Some of the routes behind the failures of the given npcs, in no particular order.
     *
     * @param  int[]                $nonZeroEnemyForcesNpcIds See {@see self::cursorForHeatmap()}
     * @param  int[]                $npcIds
     * @return Collection<int, int>
     */
    public function getDungeonRouteIds(
        Dungeon        $dungeon,
        MappingVersion $mappingVersion,
        array          $nonZeroEnemyForcesNpcIds,
        array          $npcIds,
        int            $limit,
    ): Collection;

    /**
     * @param  int[]                $nonZeroEnemyForcesNpcIds See {@see self::cursorForHeatmap()}
     * @return Collection<int, int> npc_id => failure count, most failures first
     */
    public function getCountsPerNpc(Dungeon $dungeon, MappingVersion $mappingVersion, array $nonZeroEnemyForcesNpcIds): Collection;

    /**
     * One row per mapping version and npc of the dungeon: mapping_version_id, npc_id and failure_count.
     *
     * @return Collection<int, CombatLogRouteEnemyFailure>
     */
    public function getCountsPerMappingVersionAndNpc(Dungeon $dungeon): Collection;

    /**
     * One row per route and npc: dungeon_route_id, npc_id and failure_count.
     *
     * @param  int[]                                       $dungeonRouteIds
     * @return Collection<int, CombatLogRouteEnemyFailure>
     */
    public function getCountsPerDungeonRouteAndNpc(array $dungeonRouteIds): Collection;

    /**
     * @return int The number of failures deleted
     */
    public function deleteByDungeonId(int $dungeonId): int;

    /**
     * @param  Collection<int, int>|null $dungeonIds Null deletes the failures of every dungeon
     * @return int                       The number of failures deleted
     */
    public function deleteByDungeonIds(?Collection $dungeonIds): int;
}
