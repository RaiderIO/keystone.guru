<?php

namespace App\Service\Floor;

use App\Models\Dungeon;
use App\Models\Floor\Floor;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Interfaces\Floor\FloorRepositoryInterface;
use App\Service\Floor\Dtos\ResolvedFloor;

class FloorResolutionService implements FloorResolutionServiceInterface
{
    public function __construct(
        private readonly FloorRepositoryInterface $floorRepository,
    ) {
    }

    public function resolveDefaultFloor(Dungeon $dungeon, MappingVersion $mappingVersion, MapFacadeStyle $mapFacadeStyle): Floor
    {
        /** @var Floor $defaultFloor */
        $defaultFloor = $this->floorRepository->findDefaultOrFacadeInDungeon($dungeon->id, $mappingVersion, $mapFacadeStyle);

        return $defaultFloor;
    }

    public function resolveRequestedFloor(Dungeon $dungeon, MappingVersion $mappingVersion, string $rawFloorIndex, MapFacadeStyle $mapFacadeStyle): ResolvedFloor
    {
        $floorIndex = is_numeric($rawFloorIndex) ? (int)$rawFloorIndex : 1;

        $floor = $this->floorRepository->findByIndexOrFacadeInDungeon($dungeon->id, $mappingVersion, $floorIndex, $mapFacadeStyle);

        if ($floor === null) {
            return new ResolvedFloor($this->resolveDefaultFloor($dungeon, $mappingVersion, $mapFacadeStyle), false, false);
        }

        return new ResolvedFloor($floor, $floor->index === $floorIndex, true);
    }
}
