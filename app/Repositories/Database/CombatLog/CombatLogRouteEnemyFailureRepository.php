<?php

namespace App\Repositories\Database\CombatLog;

use App\Models\CombatLog\CombatLogRouteEnemyFailure;
use App\Models\Dungeon;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\CombatLog\CombatLogRouteEnemyFailureRepositoryInterface;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

class CombatLogRouteEnemyFailureRepository extends DatabaseRepository implements CombatLogRouteEnemyFailureRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(CombatLogRouteEnemyFailure::class);
    }

    public function getPageAfterId(
        Dungeon          $dungeon,
        int              $afterId,
        int              $limit,
        ?int             $mappingVersionId = null,
        ?array           $npcIds = null,
        ?CarbonInterface $since = null,
    ): Collection {
        /** @var Collection<int, CombatLogRouteEnemyFailure> $result */
        $result = CombatLogRouteEnemyFailure::query()
            ->where('dungeon_id', $dungeon->id)
            ->where('id', '>', $afterId)
            ->when($mappingVersionId !== null, static fn(Builder $builder) => $builder->where('mapping_version_id', $mappingVersionId))
            ->when(!empty($npcIds), static fn(Builder $builder) => $builder->whereIn('npc_id', $npcIds))
            ->when($since !== null, static fn(Builder $builder) => $builder->where('created_at', '>=', $since))
            ->orderBy('id')
            ->limit($limit + 1)
            ->get();

        return $result;
    }

    public function cursorForHeatmap(
        Dungeon        $dungeon,
        MappingVersion $mappingVersion,
        array          $nonZeroEnemyForcesNpcIds,
        ?array         $npcIds,
    ): LazyCollection {
        return $this->relevantFailuresQuery($dungeon, $mappingVersion, $nonZeroEnemyForcesNpcIds)
            ->when(!empty($npcIds), static fn(Builder $builder) => $builder->whereIn('npc_id', $npcIds))
            ->cursor();
    }

    public function cursorForAnalysis(
        Dungeon        $dungeon,
        MappingVersion $mappingVersion,
        array          $nonZeroEnemyForcesNpcIds,
        ?array         $npcIds,
    ): LazyCollection {
        return CombatLogRouteEnemyFailure::query()
            ->where('dungeon_id', $dungeon->id)
            ->where('mapping_version_id', $mappingVersion->id)
            ->whereNotNull('npc_id')
            ->orderBy('id')
            ->when(!empty($npcIds), static fn(Builder $builder) => $builder->whereIn('npc_id', $npcIds))
            ->when($nonZeroEnemyForcesNpcIds !== [], static fn(Builder $builder) => $builder->whereIn('npc_id', $nonZeroEnemyForcesNpcIds))
            ->cursor();
    }

    public function getDungeonRouteIds(
        Dungeon        $dungeon,
        MappingVersion $mappingVersion,
        array          $nonZeroEnemyForcesNpcIds,
        array          $npcIds,
        int            $limit,
    ): Collection {
        return $this->relevantFailuresQuery($dungeon, $mappingVersion, $nonZeroEnemyForcesNpcIds)
            ->whereNotNull('dungeon_route_id')
            ->whereIn('npc_id', $npcIds)
            ->distinct()
            ->limit($limit)
            ->pluck('dungeon_route_id');
    }

    public function getCountsPerNpc(Dungeon $dungeon, MappingVersion $mappingVersion, array $nonZeroEnemyForcesNpcIds): Collection
    {
        /** @var Collection<int, int> $result */
        $result = $this->relevantFailuresQuery($dungeon, $mappingVersion, $nonZeroEnemyForcesNpcIds)
            ->whereNotNull('npc_id')
            ->selectRaw('npc_id, COUNT(*) AS failure_count')
            ->groupBy('npc_id')
            ->orderByDesc('failure_count')
            ->pluck('failure_count', 'npc_id')
            ->map(static fn($count): int => (int)$count);

        return $result;
    }

    public function getCountsPerMappingVersionAndNpc(Dungeon $dungeon): Collection
    {
        return CombatLogRouteEnemyFailure::query()
            ->where('dungeon_id', $dungeon->id)
            ->selectRaw('mapping_version_id, npc_id, COUNT(*) AS failure_count')
            ->groupBy('mapping_version_id', 'npc_id')
            ->get();
    }

    public function getCountsPerDungeonRouteAndNpc(array $dungeonRouteIds): Collection
    {
        return CombatLogRouteEnemyFailure::query()
            ->selectRaw('dungeon_route_id, npc_id, COUNT(*) AS failure_count')
            ->whereIn('dungeon_route_id', $dungeonRouteIds)
            ->groupBy('dungeon_route_id', 'npc_id')
            ->get();
    }

    public function deleteByDungeonId(int $dungeonId): int
    {
        return CombatLogRouteEnemyFailure::query()->where('dungeon_id', $dungeonId)->delete();
    }

    public function deleteByDungeonIds(?Collection $dungeonIds): int
    {
        return CombatLogRouteEnemyFailure::query()
            ->when($dungeonIds !== null, static fn(Builder $builder) => $builder->whereIn('dungeon_id', $dungeonIds))
            ->delete();
    }

    /**
     * The failures of the dungeon in the mapping version, minus those for npcs not worth any enemy forces there.
     *
     * @param  int[]                               $nonZeroEnemyForcesNpcIds
     * @return Builder<CombatLogRouteEnemyFailure>
     */
    private function relevantFailuresQuery(Dungeon $dungeon, MappingVersion $mappingVersion, array $nonZeroEnemyForcesNpcIds): Builder
    {
        $query = CombatLogRouteEnemyFailure::query()
            ->where('dungeon_id', $dungeon->id)
            ->where('mapping_version_id', $mappingVersion->id);

        // An empty set means nothing is tuned in this mapping version yet - filtering on it would blank the whole view
        if (!empty($nonZeroEnemyForcesNpcIds)) {
            // npc_id may be null - IN would drop those rows, so keep them explicitly
            $query->where(static function (Builder $builder) use ($nonZeroEnemyForcesNpcIds) {
                $builder->whereNull('npc_id')
                    ->orWhereIn('npc_id', $nonZeroEnemyForcesNpcIds);
            });
        }

        return $query;
    }
}
