<?php

namespace App\Repositories\Interfaces\Floor;

use App\Models\Floor\Floor;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MappingVersion;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method Floor                  create(array<string, mixed> $attributes)
 * @method Floor|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method Floor                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method Floor                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                   save(Floor $model)
 * @method bool                   update(Floor $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                   delete(Floor $model)
 * @method Collection<int, Floor> all()
 * @method bool                   exists(array<string, mixed> $columns)
 */
interface FloorRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * The dungeon's floor carrying this ui_map_id. A ui_map_id is not unique across dungeons: an instance map listed
     * under two dungeons (a classic and a retail version, two halves of a mega dungeon) carries it on both.
     */
    public function findByUiMapId(int $uiMapId, int $dungeonId): ?Floor;

    /**
     * Every floor carrying this ui_map_id in any dungeon, lowest index first. Only for a caller that learns which
     * dungeon it is in after the lookup; pick from the result by dungeon_id.
     *
     * @return Collection<int, Floor>
     */
    public function findAllByUiMapIdInAnyDungeon(int $uiMapId): Collection;

    /**
     * Every floor of the dungeon carrying this ui_map_id, lowest index first. A dungeon can map one in-game map onto
     * several floors, e.g. a phased copy of an area the party returns to later in the run.
     *
     * @return Collection<int, Floor>
     */
    public function findAllByUiMapId(int $uiMapId, int $dungeonId): Collection;

    /**
     * Every floor carrying one of these ui_map_ids in any dungeon. Unlike the lookups by a single ui_map_id, it does not
     * translate them through Floor::UI_MAP_ID_MAPPING.
     *
     * @param  Collection<int, int>   $uiMapIds
     * @return Collection<int, Floor>
     */
    public function getByUiMapIds(Collection $uiMapIds): Collection;

    /**
     * The floor the party walked onto when the logged ui_map_id changed while on $currentFloor.
     *
     * Floor indices follow the order in which the party visits the floors, so the first candidate at or ahead of the
     * current floor wins. When every candidate lies behind, the party went back, and the most recently passed one
     * wins. A ui_map_id carried by a single floor resolves to that floor wherever the party is.
     */
    public function findByUiMapIdInVisitOrder(int $uiMapId, int $dungeonId, ?Floor $currentFloor): ?Floor;

    /**
     * findByUiMapIdInVisitOrder() over candidates fetched earlier with findAllByUiMapId().
     *
     * @param Collection<int, Floor> $candidateFloors
     */
    public function pickFloorInVisitOrder(Collection $candidateFloors, ?Floor $currentFloor): ?Floor;

    public function getDefaultFloorForDungeon(int $dungeonId): ?Floor;

    /**
     * The floor to open the dungeon on: its facade floor when the mapping version and the style use it, else its default floor.
     */
    public function findDefaultOrFacadeInDungeon(int $dungeonId, MappingVersion $mappingVersion, MapFacadeStyle $mapFacadeStyle): ?Floor;

    /**
     * The floor to show for a requested floor index, see Floor::indexOrFacade().
     */
    public function findByIndexOrFacadeInDungeon(
        int            $dungeonId,
        MappingVersion $mappingVersion,
        int            $floorIndex,
        MapFacadeStyle $mapFacadeStyle,
    ): ?Floor;

    /**
     * The floor with the id if it is a non-facade floor of the dungeon.
     */
    public function findNonFacadeInDungeon(int $floorId, int $dungeonId): ?Floor;
}
