<?php

namespace App\Service\DungeonTransport;

use App\Models\DungeonTransport;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Service\DungeonTransport\Dtos\DungeonTransportNavigation;
use Illuminate\Support\Collection;

interface DungeonTransportNavigationServiceInterface
{
    /**
     * Where clicking the transport leads when viewed in the given game version: the transport sharing its link key in
     * its target dungeon's current mapping version, or that dungeon's default floor when there is none. Null when the
     * transport has no target dungeon, or the target is inactive or has no mapping.
     */
    public function resolveNavigation(DungeonTransport $dungeonTransport, GameVersion $gameVersion): ?DungeonTransportNavigation;

    /**
     * @return Collection<int, DungeonTransportNavigation> Keyed by transport id; transports that lead nowhere are absent.
     */
    public function getNavigationsForMappingVersion(MappingVersion $mappingVersion, GameVersion $gameVersion): Collection;
}
