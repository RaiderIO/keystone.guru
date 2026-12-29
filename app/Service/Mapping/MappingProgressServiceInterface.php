<?php

namespace App\Service\Mapping;

use App\Models\GameVersion\GameVersion;
use App\Service\Mapping\Dtos\DungeonMappingProgress;
use Illuminate\Support\Collection;

interface MappingProgressServiceInterface
{
    /**
     * The progress of every active dungeon, by dungeon id.
     *
     * @param  GameVersion                             $gameVersion The game version whose mapping is measured, for every dungeon that has one.
     * @return Collection<int, DungeonMappingProgress>
     */
    public function getActiveDungeonProgress(GameVersion $gameVersion): Collection;
}
