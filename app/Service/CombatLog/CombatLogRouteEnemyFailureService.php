<?php

namespace App\Service\CombatLog;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Interfaces\CombatLog\CombatLogRouteEnemyFailureRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcEnemyForcesRepositoryInterface;
use App\Service\CombatLog\Dtos\CombatLogRouteEnemyFailureHeatmapResult;
use App\Service\Coordinates\CoordinatesService;
use App\Service\Coordinates\CoordinatesServiceInterface;
use Illuminate\Support\Collection;

readonly class CombatLogRouteEnemyFailureService implements CombatLogRouteEnemyFailureServiceInterface
{
    public function __construct(
        private CoordinatesServiceInterface                   $coordinatesService,
        private CombatLogRouteEnemyFailureRepositoryInterface $combatLogRouteEnemyFailureRepository,
        private DungeonRouteRepositoryInterface               $dungeonRouteRepository,
        private NpcEnemyForcesRepositoryInterface             $npcEnemyForcesRepository,
    ) {
    }

    /**
     * @param int[]|null $npcIds
     */
    public function getEnemyFailureHeatmapData(
        Dungeon        $dungeon,
        MappingVersion $mappingVersion,
        MapFacadeStyle $mapFacadeStyle,
        ?array         $npcIds,
    ): CombatLogRouteEnemyFailureHeatmapResult {
        $gridSizeX = (int)config('keystoneguru.heatmap.service.data.player.size_x');
        $gridSizeY = (int)config('keystoneguru.heatmap.service.data.player.size_y');

        $failures = $this->combatLogRouteEnemyFailureRepository->cursorForHeatmap(
            $dungeon,
            $mappingVersion,
            $this->getNonZeroEnemyForcesNpcIds($mappingVersion),
            $npcIds,
        );

        /** @var array<int, array<string, int>> $dataPerFloor */
        $dataPerFloor = [];
        $totalCount   = 0;

        foreach ($failures as $record) {
            $gridX = (int)floor(($record->lat / CoordinatesService::MAP_MAX_LAT) * $gridSizeX);
            $gridY = (int)floor(($record->lng / CoordinatesService::MAP_MAX_LNG) * $gridSizeY);
            $key   = sprintf('%d,%d', $gridX, $gridY);

            $dataPerFloor[$record->floor_id][$key] = ($dataPerFloor[$record->floor_id][$key] ?? 0) + 1;
            $totalCount++;
        }

        $dungeonRoutes = $this->getMatchingDungeonRoutes($dungeon, $mappingVersion, $npcIds);

        return new CombatLogRouteEnemyFailureHeatmapResult(
            $this->coordinatesService,
            $dungeon,
            $mappingVersion,
            $mapFacadeStyle,
            $dataPerFloor,
            $gridSizeX,
            $gridSizeY,
            $totalCount,
            $dungeonRoutes,
        );
    }

    public function getFailureCountsPerNpc(Dungeon $dungeon, MappingVersion $mappingVersion): Collection
    {
        return $this->combatLogRouteEnemyFailureRepository->getCountsPerNpc(
            $dungeon,
            $mappingVersion,
            $this->getNonZeroEnemyForcesNpcIds($mappingVersion),
        );
    }

    public function getFailureCountsPerMappingVersion(Dungeon $dungeon): Collection
    {
        $mappingVersionIds = $dungeon->mappingVersions->pluck('id');

        // Which npcs are worth enemy forces differs per mapping version, so the filter the repository applies for
        // one mapping version is applied here per (mapping version, npc) pair - the counts must agree with what the
        // heatmap draws for each version.
        /** @var array<int, array<int, true>> $nonZeroEnemyForcesNpcIdsPerMappingVersion mapping_version_id => [npc_id => true] */
        $nonZeroEnemyForcesNpcIdsPerMappingVersion = [];
        foreach ($this->npcEnemyForcesRepository->getNonZeroByMappingVersionIds($mappingVersionIds) as $npcEnemyForces) {
            $nonZeroEnemyForcesNpcIdsPerMappingVersion[$npcEnemyForces->mapping_version_id][$npcEnemyForces->npc_id] = true;
        }

        /** @var array<int, int> $counts mapping_version_id => failure count */
        $counts = [];
        /** @var array<int, array{mapping_version_id: int, npc_id: int|null, failure_count: int}> $rows */
        $rows = $this->combatLogRouteEnemyFailureRepository->getCountsPerMappingVersionAndNpc($dungeon)->toArray();
        foreach ($rows as $row) {
            $nonZeroEnemyForcesNpcIds = $nonZeroEnemyForcesNpcIdsPerMappingVersion[$row['mapping_version_id']] ?? [];

            if ($row['npc_id'] !== null && $nonZeroEnemyForcesNpcIds !== [] && !isset($nonZeroEnemyForcesNpcIds[$row['npc_id']])) {
                continue;
            }

            $counts[$row['mapping_version_id']] = ($counts[$row['mapping_version_id']] ?? 0) + (int)$row['failure_count'];
        }

        /** @var Collection<int, int> $result */
        $result = $dungeon->mappingVersions
            ->mapWithKeys(static fn(MappingVersion $mappingVersion) => [$mappingVersion->id => $counts[$mappingVersion->id] ?? 0]);

        return $result;
    }

    public function getFailureCountsPerDungeonRoute(Collection $dungeonRoutes): Collection
    {
        if ($dungeonRoutes->isEmpty()) {
            return collect();
        }

        /** @var array<int, array<int, true>> $nonZeroEnemyForcesNpcIdsPerMappingVersion mapping_version_id => [npc_id => true] */
        $nonZeroEnemyForcesNpcIdsPerMappingVersion = [];
        foreach ($this->npcEnemyForcesRepository->getNonZeroByMappingVersionIds($dungeonRoutes->pluck('mapping_version_id')->unique()) as $npcEnemyForces) {
            $nonZeroEnemyForcesNpcIdsPerMappingVersion[$npcEnemyForces->mapping_version_id][$npcEnemyForces->npc_id] = true;
        }

        /** @var array<int, int> $counts dungeon_route_id => failure count */
        $counts = [];
        /** @var array<int, array{dungeon_route_id: int, npc_id: int|null, failure_count: int}> $rows */
        $rows = $this->combatLogRouteEnemyFailureRepository
            ->getCountsPerDungeonRouteAndNpc($dungeonRoutes->keys()->all())
            ->toArray();
        foreach ($rows as $row) {
            $mappingVersionId         = $dungeonRoutes->get($row['dungeon_route_id'])?->mapping_version_id;
            $nonZeroEnemyForcesNpcIds = $nonZeroEnemyForcesNpcIdsPerMappingVersion[$mappingVersionId] ?? [];

            if ($row['npc_id'] !== null && $nonZeroEnemyForcesNpcIds !== [] && !isset($nonZeroEnemyForcesNpcIds[$row['npc_id']])) {
                continue;
            }

            $counts[$row['dungeon_route_id']] = ($counts[$row['dungeon_route_id']] ?? 0) + (int)$row['failure_count'];
        }

        return collect($counts);
    }

    public function getNonZeroEnemyForcesNpcIds(MappingVersion $mappingVersion): array
    {
        return $this->npcEnemyForcesRepository->getNonZeroNpcIds($mappingVersion)->all();
    }

    /**
     * @param  int[]|null                                                        $npcIds
     * @return array<int, array{public_key: string, title: string, url: string}>
     */
    private function getMatchingDungeonRoutes(Dungeon $dungeon, MappingVersion $mappingVersion, ?array $npcIds): array
    {
        if (empty($npcIds)) {
            return [];
        }

        $dungeonRouteIds = $this->combatLogRouteEnemyFailureRepository->getDungeonRouteIds(
            $dungeon,
            $mappingVersion,
            $this->getNonZeroEnemyForcesNpcIds($mappingVersion),
            $npcIds,
            5,
        );

        if ($dungeonRouteIds->isEmpty()) {
            return [];
        }

        return $this->dungeonRouteRepository->getByIdsWithDungeon($dungeonRouteIds)
            ->map(static fn(DungeonRoute $route) => [
                'public_key' => $route->public_key,
                'title'      => $route->title,
                'url'        => route('dungeonroute.view', [
                    'dungeon'      => $route->dungeon,
                    'dungeonroute' => $route,
                    'title'        => $route->getTitleSlug(),
                ]),
            ])
            ->values()
            ->all();
    }
}
