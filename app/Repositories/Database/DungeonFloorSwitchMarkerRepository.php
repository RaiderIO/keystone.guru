<?php

namespace App\Repositories\Database;

use App\Models\DungeonFloorSwitchMarker;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Interfaces\DungeonFloorSwitchMarkerRepositoryInterface;
use Illuminate\Support\Collection;

class DungeonFloorSwitchMarkerRepository extends DatabaseRepository implements DungeonFloorSwitchMarkerRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(DungeonFloorSwitchMarker::class);
    }

    public function getLocationsOnFloor(int $mappingVersionId, int $floorId): Collection
    {
        return DungeonFloorSwitchMarker::query()
            ->where('mapping_version_id', $mappingVersionId)
            ->where('floor_id', $floorId)
            ->get(['id', 'lat', 'lng']);
    }

    public function getByMappingVersionWithFloor(MappingVersion $mappingVersion): Collection
    {
        return DungeonFloorSwitchMarker::query()
            ->with('floor')
            ->where('mapping_version_id', $mappingVersion->id)
            ->orderBy('id')
            ->get();
    }
}
