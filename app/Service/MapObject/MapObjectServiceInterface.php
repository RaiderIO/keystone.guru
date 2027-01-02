<?php

namespace App\Service\MapObject;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Mapping\MappingVersion;
use App\Models\User;
use Illuminate\Container\Attributes\Bind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Writes everything that is placed on a map, except pulls: those go through
 * {@see \App\Service\KillZone\KillZoneServiceInterface}.
 */
#[Bind(MapObjectService::class)]
interface MapObjectServiceInterface
{
    /**
     * Creates or updates a map object in its own transaction, logs the change and tells the other editors about it.
     * Whether the user may do this is up to the caller.
     *
     * Coordinates on a facade floor are stored on the real floor they belong to. The returned object has the
     * coordinates and the floor that were passed, so whoever drew it can still place it.
     *
     * @template TModel of Model
     *
     * @param class-string<TModel> $modelClass
     * @param TModel|null          $mapObject      The object to update, null to create one.
     * @param array<string, mixed> $data           Validated data, in the shape of the Form Request of the object's type.
     *                                             A `team_id` shares a map icon with that team instead of with the route.
     * @param MappingVersion|null  $mappingVersion Set when the object is part of the mapping. A facade location that
     *                                             belongs to no real floor is then refused; on a route it is kept.
     * @param DungeonRoute|null    $dungeonRoute   Set when the object is drawn on a route.
     * @param User|null            $user           The user making the change; nothing is broadcast without one.
     *
     * @return TModel
     *
     * @throws ValidationException When a facade location cannot be stored on one real floor
     * @throws Throwable
     */
    public function saveMapObject(
        string          $modelClass,
        ?Model          $mapObject,
        array           $data,
        ?MappingVersion $mappingVersion,
        ?DungeonRoute   $dungeonRoute,
        ?User           $user,
    ): Model;

    /**
     * Deletes a map object and logs the change in one transaction, and tells the other editors about it once that is
     * committed. Whether the user may do this is up to the caller.
     *
     * @param DungeonRoute|null $dungeonRoute The route the object is drawn on, null when it is part of the mapping.
     * @param User|null         $user         The user making the change; nothing is broadcast without one.
     *
     * @return bool False when the model refused the delete; nothing is then written or broadcast.
     *
     * @throws Throwable
     */
    public function deleteMapObject(Model $mapObject, ?DungeonRoute $dungeonRoute, ?User $user): bool;
}
