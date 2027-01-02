<?php

namespace App\Service\MapObject\Handlers;

use App\Models\Mapping\MappingVersion;
use Illuminate\Database\Eloquent\Model;

/**
 * Supplies what most map object types do for every hook, so a concrete handler only implements where its type differs.
 *
 * @template TModel of Model
 *
 * @implements MapObjectHandlerInterface<TModel>
 */
abstract class AbstractMapObjectHandler implements MapObjectHandlerInterface
{
    public function prepareData(array $data, ?MappingVersion $mappingVersion): array
    {
        return $data;
    }

    public function convertsFacadeCoordinates(): bool
    {
        return true;
    }

    public function afterSave(Model $mapObject, ?Model $beforeMapObject, array $data): void
    {
    }

    public function logsMappingChange(?Model $beforeMapObject, ?Model $afterMapObject): bool
    {
        return true;
    }

    public function addFacadeAttributes(Model $mapObject, MappingVersion $mappingVersion): void
    {
    }

    public function afterDelete(Model $mapObject): void
    {
    }
}
