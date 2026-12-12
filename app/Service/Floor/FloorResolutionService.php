<?php

namespace App\Service\Floor;

use App\Models\Dungeon;
use App\Models\Floor\Floor;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MappingVersion;
use App\Service\Floor\Dtos\ResolvedFloor;

class FloorResolutionService implements FloorResolutionServiceInterface
{
    public function resolveDefaultFloor(Dungeon $dungeon, MappingVersion $mappingVersion, MapFacadeStyle $mapFacadeStyle): Floor
    {
        /** @var Floor $defaultFloor */
        $defaultFloor = Floor::where('dungeon_id', $dungeon->id)
            ->defaultOrFacade($mappingVersion, $mapFacadeStyle)
            ->first();

        return $defaultFloor;
    }

    public function resolveRequestedFloor(Dungeon $dungeon, MappingVersion $mappingVersion, string $rawFloorIndex, MapFacadeStyle $mapFacadeStyle): ResolvedFloor
    {
        $floorIndex = is_numeric($rawFloorIndex) ? (int)$rawFloorIndex : 1;

        /** @var Floor|null $floor */
        $floor = Floor::where('dungeon_id', $dungeon->id)
            ->indexOrFacade($mappingVersion, $floorIndex, $mapFacadeStyle)
            ->first();

        if ($floor === null) {
            return new ResolvedFloor($this->resolveDefaultFloor($dungeon, $mappingVersion, $mapFacadeStyle), false, false);
        }

        return new ResolvedFloor($floor, $floor->index === $floorIndex, true);
    }
}
