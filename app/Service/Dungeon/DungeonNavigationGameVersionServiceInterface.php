<?php

namespace App\Service\Dungeon;

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;

interface DungeonNavigationGameVersionServiceInterface
{
    /**
     * The game version to open the dungeon in: the one being viewed if the dungeon has mapping there, otherwise the
     * first game version the dungeon does have mapping in. Null when the dungeon is inactive or has no mapping at all.
     */
    public function resolveGameVersion(Dungeon $dungeon, GameVersion $gameVersion): ?GameVersion;
}
