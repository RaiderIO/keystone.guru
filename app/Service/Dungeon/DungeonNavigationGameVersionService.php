<?php

namespace App\Service\Dungeon;

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Repositories\Interfaces\GameVersion\GameVersionRepositoryInterface;

class DungeonNavigationGameVersionService implements DungeonNavigationGameVersionServiceInterface
{
    public function __construct(
        private readonly GameVersionRepositoryInterface $gameVersionRepository,
    ) {
    }

    public function resolveGameVersion(Dungeon $dungeon, GameVersion $gameVersion): ?GameVersion
    {
        if (!$dungeon->active) {
            return null;
        }

        if ($dungeon->getCurrentMappingVersionForGameVersion($gameVersion) !== null) {
            return $gameVersion;
        }

        $gameVersionIds = $dungeon->loadMappingVersions()->mappingVersions
            ->pluck('game_version_id')
            ->unique()
            ->values()
            ->all();

        return $this->gameVersionRepository->findFirstInDisplayOrder($gameVersionIds);
    }
}
