<?php

namespace App\Repositories\Database\CombatLog;

use App\Models\CombatLog\CombatLogRouteEnemyResolution;
use App\Models\Dungeon;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\CombatLog\CombatLogRouteEnemyResolutionRepositoryInterface;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

class CombatLogRouteEnemyResolutionRepository extends DatabaseRepository implements CombatLogRouteEnemyResolutionRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(CombatLogRouteEnemyResolution::class);
    }

    public function deleteOlderThan(CarbonInterface $cutoff, int $batchSize): int
    {
        $totalDeleted = 0;

        CombatLogRouteEnemyResolution::query()
            ->select(['id'])
            ->where('created_at', '<', $cutoff)
            ->chunkById($batchSize, function (Collection $resolutions) use (&$totalDeleted): void {
                $totalDeleted += CombatLogRouteEnemyResolution::query()
                    ->whereIn('id', $resolutions->pluck('id'))
                    ->delete();
            });

        return $totalDeleted;
    }

    public function getPageAfterId(
        Dungeon          $dungeon,
        int              $afterId,
        int              $limit,
        ?int             $mappingVersionId = null,
        ?array           $npcIds = null,
        ?CarbonInterface $since = null,
        ?float           $minDistance = null,
    ): Collection {
        /** @var Collection<int, CombatLogRouteEnemyResolution> $result */
        $result = CombatLogRouteEnemyResolution::query()
            ->where('dungeon_id', $dungeon->id)
            ->where('id', '>', $afterId)
            ->when($mappingVersionId !== null, static fn(Builder $builder) => $builder->where('mapping_version_id', $mappingVersionId))
            ->when(!empty($npcIds), static fn(Builder $builder) => $builder->whereIn('npc_id', $npcIds))
            ->when($since !== null, static fn(Builder $builder) => $builder->where('created_at', '>=', $since))
            ->when($minDistance !== null, static fn(Builder $builder) => $builder->where('weighted_distance', '>=', $minDistance))
            ->orderBy('id')
            ->limit($limit + 1)
            ->get();

        return $result;
    }

    public function cursorForHeatmap(Dungeon $dungeon, MappingVersion $mappingVersion, ?array $npcIds, ?float $minDistance): LazyCollection
    {
        return $this->filteredQuery($dungeon, $mappingVersion, $npcIds, $minDistance)->cursor();
    }

    public function getForAnalysis(Dungeon $dungeon, MappingVersion $mappingVersion, ?array $npcIds, ?float $minDistance): Collection
    {
        return $this->filteredQuery($dungeon, $mappingVersion, $npcIds, $minDistance)
            ->orderBy('id')
            ->get();
    }

    public function getFurthest(Dungeon $dungeon, MappingVersion $mappingVersion, ?array $npcIds, ?float $minDistance, int $limit): Collection
    {
        return $this->filteredQuery($dungeon, $mappingVersion, $npcIds, $minDistance)
            ->orderByDesc('weighted_distance')
            ->limit($limit)
            ->get();
    }

    public function getFurthestDungeonRouteIds(Dungeon $dungeon, MappingVersion $mappingVersion, ?array $npcIds, ?float $minDistance, int $limit): Collection
    {
        // Grouped rather than taking the worst rows and reducing them afterwards: one route that is off badly in
        // several places would otherwise fill the whole shortlist and hide every other route that shares the problem
        return $this->filteredQuery($dungeon, $mappingVersion, $npcIds, $minDistance)
            ->whereNotNull('dungeon_route_id')
            // An imported row's route id belongs to the deployment it came from and names an unrelated route here
            ->whereNull('source')
            ->selectRaw('dungeon_route_id, MAX(weighted_distance) AS worst_distance')
            ->groupBy('dungeon_route_id')
            ->orderByDesc('worst_distance')
            ->limit($limit)
            ->pluck('dungeon_route_id');
    }

    public function getCountsPerNpc(Dungeon $dungeon, MappingVersion $mappingVersion): Collection
    {
        /** @var Collection<int, int> $result */
        $result = $this->filteredQuery($dungeon, $mappingVersion, null, null)
            ->whereNotNull('npc_id')
            ->selectRaw('npc_id, COUNT(*) AS resolution_count')
            ->groupBy('npc_id')
            ->orderByDesc('resolution_count')
            ->pluck('resolution_count', 'npc_id')
            ->map(static fn($count): int => (int)$count);

        return $result;
    }

    public function getCountsPerMappingVersion(Dungeon $dungeon): Collection
    {
        /** @var Collection<int, int> $result */
        $result = CombatLogRouteEnemyResolution::query()
            ->where('dungeon_id', $dungeon->id)
            ->selectRaw('mapping_version_id, COUNT(*) AS resolution_count')
            ->groupBy('mapping_version_id')
            ->pluck('resolution_count', 'mapping_version_id')
            ->map(static fn($count): int => (int)$count);

        return $result;
    }

    public function getCountsPerDungeonRoute(array $dungeonRouteIds): Collection
    {
        /** @var Collection<int, int> $result */
        $result = CombatLogRouteEnemyResolution::query()
            ->whereIn('dungeon_route_id', $dungeonRouteIds)
            ->whereNull('source')
            ->selectRaw('dungeon_route_id, COUNT(*) AS resolution_count')
            ->groupBy('dungeon_route_id')
            ->pluck('resolution_count', 'dungeon_route_id')
            ->map(static fn($count): int => (int)$count);

        return $result;
    }

    public function countDungeonRoutes(Dungeon $dungeon, MappingVersion $mappingVersion): int
    {
        $routes = CombatLogRouteEnemyResolution::query()
            ->select(['source', 'dungeon_route_id'])
            ->where('dungeon_id', $dungeon->id)
            ->where('mapping_version_id', $mappingVersion->id)
            ->whereNotNull('dungeon_route_id')
            ->distinct()
            ->toBase();

        return $routes->newQuery()->fromSub($routes, 'routes')->count();
    }

    public function deleteByDungeonId(int $dungeonId): int
    {
        return CombatLogRouteEnemyResolution::query()->where('dungeon_id', $dungeonId)->delete();
    }

    /**
     * @param  int[]|null                             $npcIds
     * @return Builder<CombatLogRouteEnemyResolution>
     */
    private function filteredQuery(Dungeon $dungeon, MappingVersion $mappingVersion, ?array $npcIds, ?float $minDistance): Builder
    {
        return CombatLogRouteEnemyResolution::query()
            ->where('dungeon_id', $dungeon->id)
            ->where('mapping_version_id', $mappingVersion->id)
            ->when(!empty($npcIds), static fn(Builder $builder) => $builder->whereIn('npc_id', $npcIds))
            ->when($minDistance !== null, static fn(Builder $builder) => $builder->where('weighted_distance', '>=', $minDistance));
    }
}
