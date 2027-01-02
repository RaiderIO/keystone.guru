<?php

namespace App\Service\MapObject\Handlers;

use App\Events\Models\ModelChangedEvent;
use App\Events\Models\ModelDeletedEvent;
use App\Models\Mapping\MappingVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * What one type of map object does differently from the others when
 * {@see \App\Service\MapObject\MapObjectService} writes it.
 *
 * A handler holds no state: one instance serves every write of its type.
 *
 * @template TModel of Model
 */
interface MapObjectHandlerInterface
{
    /**
     * @return class-string<TModel>
     */
    public function getModelClass(): string;

    /**
     * @param array<string, mixed> $data Validated data, in the shape of the Form Request of this type.
     *
     * @return array<string, mixed> The attributes to write.
     */
    public function prepareData(array $data, ?MappingVersion $mappingVersion): array;

    /**
     * Whether a location that was posted on a facade floor is converted to the real floor it belongs to.
     */
    public function convertsFacadeCoordinates(): bool;

    /**
     * Called inside the transaction once the object and its polyline are written, before the change is logged.
     *
     * @param TModel               $mapObject
     * @param TModel|null          $beforeMapObject The object as it was before the write, null for a new one.
     * @param array<string, mixed> $data            The data as it was passed to the service.
     */
    public function afterSave(Model $mapObject, ?Model $beforeMapObject, array $data): void;

    /**
     * Whether a change of an object that is part of the mapping is written to the mapping change log. At least one of
     * the two is set.
     *
     * @param TModel|null $beforeMapObject Null for a new object.
     * @param TModel|null $afterMapObject  Null for a deleted object.
     */
    public function logsMappingChange(?Model $beforeMapObject, ?Model $afterMapObject): bool;

    /**
     * Adds the facade's view of any attributes beyond lat/lng and the polyline that the object stores in real floor
     * coordinates, so a client showing the facade floor next to the other floors can draw them there.
     *
     * @param TModel $mapObject
     */
    public function addFacadeAttributes(Model $mapObject, MappingVersion $mappingVersion): void;

    /**
     * Called inside the transaction once the object is deleted, before the change is logged.
     *
     * @param TModel $mapObject
     */
    public function afterDelete(Model $mapObject): void;

    /**
     * @param Model  $context   The dungeon route or dungeon whose editors are told.
     * @param TModel $mapObject
     */
    public function makeChangedEvent(Model $context, User $user, Model $mapObject): ModelChangedEvent;

    /**
     * @param Model  $context   The dungeon route or dungeon whose editors are told.
     * @param TModel $mapObject
     */
    public function makeDeletedEvent(Model $context, User $user, Model $mapObject): ModelDeletedEvent;
}
