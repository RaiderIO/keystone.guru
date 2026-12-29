<?php

namespace App\Repositories\Interfaces;

use App\Models\MapIcon;
use App\Models\Mapping\MappingVersion;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method MapIcon                  create(array<string, mixed> $attributes)
 * @method MapIcon|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method MapIcon                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method MapIcon                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                     save(MapIcon $model)
 * @method bool                     update(MapIcon $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                     delete(MapIcon $model)
 * @method Collection<int, MapIcon> all()
 * @method bool                     exists(array<int, string> $columns)
 */
interface MapIconRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * The first map icon of the type on any of the floors that shows in the seasonal index, or in every one.
     *
     * @param Collection<int, int> $floorIds
     */
    public function findByTypeOnFloorsOrFail(int $mapIconTypeId, Collection $floorIds, int $seasonalIndex): MapIcon;

    /**
     * Deletes the mapping version's own map icons of the given types, without model events.
     *
     * @param  array<int, int> $mapIconTypeIds
     * @return int             The number of map icons deleted
     */
    public function deleteByTypes(MappingVersion $mappingVersion, array $mapIconTypeIds): int;
}
