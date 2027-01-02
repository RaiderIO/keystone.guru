<?php

namespace App\Service\Mapping;

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Interfaces\DungeonRepositoryInterface;
use App\Repositories\Interfaces\EnemyRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcDungeonRepositoryInterface;
use App\Service\Mapping\Dtos\DungeonMappingProgress;
use Illuminate\Support\Collection;

class MappingProgressService implements MappingProgressServiceInterface
{
    public function __construct(
        private readonly DungeonRepositoryInterface    $dungeonRepository,
        private readonly NpcDungeonRepositoryInterface $npcDungeonRepository,
        private readonly EnemyRepositoryInterface      $enemyRepository,
    ) {
    }

    public function getActiveDungeonProgress(GameVersion $gameVersion): Collection
    {
        $dungeons = $this->dungeonRepository->getActiveWithMappingVersions();

        // Resolved once: every lookup of the default game version is a cache read
        $defaultGameVersion = GameVersion::getDefaultGameVersion();
        /** @var Collection<int, MappingVersion|null> $mappingVersions */
        $mappingVersions = $dungeons->mapWithKeys(static fn(Dungeon $dungeon) => [
            $dungeon->id => $dungeon->getCurrentMappingVersionForGameVersion($gameVersion)
                ?? $dungeon->getCurrentMappingVersionOrDefault($defaultGameVersion),
        ]);

        $npcCounts                   = $this->npcDungeonRepository->getNonBossNpcCounts();
        $npcWithoutEnemyForcesCounts = $this->npcDungeonRepository->getNonBossNpcCountsWithoutEnemyForces();
        $enemyCounts                 = $this->enemyRepository->getAssignmentCountsPerMappingVersion(
            $mappingVersions->filter()->map(static fn(MappingVersion $mappingVersion) => $mappingVersion->id)->values(),
        );

        return $dungeons->map(static function (Dungeon $dungeon) use ($mappingVersions, $npcCounts, $npcWithoutEnemyForcesCounts, $enemyCounts) {
            $enemyCount = $enemyCounts->get($mappingVersions->get($dungeon->id)->id ?? 0);

            return new DungeonMappingProgress(
                dungeon: $dungeon,
                npcCount: $npcCounts->get($dungeon->id, 0),
                npcWithoutEnemyForcesCount: $npcWithoutEnemyForcesCounts->get($dungeon->id, 0),
                enemyCount: $enemyCount['total'] ?? 0,
                enemyWithoutNpcCount: $enemyCount['without_npc'] ?? 0,
                hasEnemyOnlyVisibleTeeming: ($enemyCount['only_visible_teeming'] ?? 0) > 0,
            );
        });
    }
}
