<?php

namespace App\Repositories\Database\Floor;

use App\Models\Floor\Floor;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Floor\FloorRepositoryInterface;
use Illuminate\Support\Collection;

class FloorRepository extends DatabaseRepository implements FloorRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(Floor::class);
    }

    public function findByUiMapId(int $uiMapId, int $dungeonId): ?Floor
    {
        if ($uiMapId === 0) {
            return null;
        }

        return Floor::where('ui_map_id', Floor::UI_MAP_ID_MAPPING[$uiMapId] ?? $uiMapId)
            ->where('dungeon_id', $dungeonId)
            ->first();
    }

    public function findAllByUiMapIdInAnyDungeon(int $uiMapId): Collection
    {
        if ($uiMapId === 0) {
            return collect();
        }

        return Floor::where('ui_map_id', Floor::UI_MAP_ID_MAPPING[$uiMapId] ?? $uiMapId)
            ->orderBy('dungeon_id')
            ->orderBy('index')
            ->get()
            ->toBase();
    }

    public function findAllByUiMapId(int $uiMapId, int $dungeonId): Collection
    {
        if ($uiMapId === 0) {
            return collect();
        }

        return Floor::where('ui_map_id', Floor::UI_MAP_ID_MAPPING[$uiMapId] ?? $uiMapId)
            ->where('dungeon_id', $dungeonId)
            ->orderBy('index')
            ->get()
            ->toBase();
    }

    public function getByUiMapIds(Collection $uiMapIds): Collection
    {
        return Floor::query()
            ->whereIn('ui_map_id', $uiMapIds)
            ->get();
    }

    public function findByUiMapIdInVisitOrder(int $uiMapId, int $dungeonId, ?Floor $currentFloor): ?Floor
    {
        return $this->pickFloorInVisitOrder($this->findAllByUiMapId($uiMapId, $dungeonId), $currentFloor);
    }

    public function pickFloorInVisitOrder(Collection $candidateFloors, ?Floor $currentFloor): ?Floor
    {
        if ($currentFloor === null) {
            return $candidateFloors->first();
        }

        return $candidateFloors->first(static fn(Floor $floor) => $floor->index >= $currentFloor->index)
            ?? $candidateFloors->last();
    }

    public function getDefaultFloorForDungeon(int $dungeonId): ?Floor
    {
        // Hotfix for Seat of the Triumvirate not having default floor set
        if ($dungeonId === 12) {
            return Floor::find(37);
        }

        return Floor::where('dungeon_id', $dungeonId)->where('default', 1)->first();
    }

    public function findDefaultOrFacadeInDungeon(int $dungeonId, MappingVersion $mappingVersion, MapFacadeStyle $mapFacadeStyle): ?Floor
    {
        return Floor::where('dungeon_id', $dungeonId)
            ->defaultOrFacade($mappingVersion, $mapFacadeStyle)
            ->first();
    }

    public function findByIndexOrFacadeInDungeon(
        int            $dungeonId,
        MappingVersion $mappingVersion,
        int            $floorIndex,
        MapFacadeStyle $mapFacadeStyle,
    ): ?Floor {
        return Floor::where('dungeon_id', $dungeonId)
            ->indexOrFacade($mappingVersion, $floorIndex, $mapFacadeStyle)
            ->first();
    }

    public function findNonFacadeInDungeon(int $floorId, int $dungeonId): ?Floor
    {
        return Floor::query()
            ->whereKey($floorId)
            ->where('dungeon_id', $dungeonId)
            ->where('facade', false)
            ->first();
    }
}
