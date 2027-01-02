<?php

namespace App\Service\MapObject;

use App\Http\Controllers\Traits\ChangesDungeonRoute;
use App\Http\Controllers\Traits\ChangesMapping;
use App\Logic\Structs\LatLng;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Floor\Floor;
use App\Models\Interfaces\BelongsToDungeonRouteInterface;
use App\Models\Interfaces\HasLatLngInterface;
use App\Models\Interfaces\HasPolylineInterface;
use App\Models\Mapping\MappingModelInterface;
use App\Models\Mapping\MappingVersion;
use App\Models\Polyline;
use App\Models\User;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\MapObject\Handlers\ArrowHandler;
use App\Service\MapObject\Handlers\BrushlineHandler;
use App\Service\MapObject\Handlers\DungeonFloorSwitchMarkerHandler;
use App\Service\MapObject\Handlers\DungeonStartHandler;
use App\Service\MapObject\Handlers\DungeonTransportHandler;
use App\Service\MapObject\Handlers\EnemyForcesCheckpointHandler;
use App\Service\MapObject\Handlers\EnemyHandler;
use App\Service\MapObject\Handlers\EnemyPackHandler;
use App\Service\MapObject\Handlers\EnemyPatrolHandler;
use App\Service\MapObject\Handlers\FloorUnionAreaHandler;
use App\Service\MapObject\Handlers\FloorUnionHandler;
use App\Service\MapObject\Handlers\MapIconHandler;
use App\Service\MapObject\Handlers\MapObjectHandlerInterface;
use App\Service\MapObject\Handlers\MapTextHandler;
use App\Service\MapObject\Handlers\MountableAreaHandler;
use App\Service\MapObject\Handlers\PathHandler;
use App\Service\MapObject\Handlers\PolygonHandler;
use App\Service\MapObject\Traits\SavesPolylines;
use Exception;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use UnexpectedValueException;

class MapObjectService implements MapObjectServiceInterface
{
    use ChangesDungeonRoute;
    use ChangesMapping;
    use SavesPolylines;

    /**
     * @var array<int, class-string<MapObjectHandlerInterface<*>>> One per type of map object, holding what that type
     *                                                             does differently from the others.
     */
    public const array HANDLERS = [
        ArrowHandler::class,
        BrushlineHandler::class,
        DungeonFloorSwitchMarkerHandler::class,
        DungeonStartHandler::class,
        DungeonTransportHandler::class,
        EnemyForcesCheckpointHandler::class,
        EnemyHandler::class,
        EnemyPackHandler::class,
        EnemyPatrolHandler::class,
        FloorUnionAreaHandler::class,
        FloorUnionHandler::class,
        MapIconHandler::class,
        MapTextHandler::class,
        MountableAreaHandler::class,
        PathHandler::class,
        PolygonHandler::class,
    ];

    /** @var array<class-string<Model>, MapObjectHandlerInterface<*>>|null */
    private ?array $handlersByModelClass = null;

    public function __construct(
        private readonly Container                   $container,
        private readonly CoordinatesServiceInterface $coordinatesService,
    ) {
    }

    public function saveMapObject(
        string          $modelClass,
        ?Model          $mapObject,
        array           $data,
        ?MappingVersion $mappingVersion,
        ?DungeonRoute   $dungeonRoute,
        ?User           $user,
    ): Model {
        $handler    = $this->getHandler($modelClass);
        $attributes = $this->getAttributesToWrite($handler, $mapObject, $data, $mappingVersion, $dungeonRoute);

        // The mapping version whose facade the incoming coordinates may be expressed in. An object of the mapping has
        // its own mapping version, an object of a route inherits it from the route
        $facadeMappingVersion = $mappingVersion ?? $dungeonRoute?->mappingVersion;
        // Mapping edits made on the facade must land on a real floor; route scoped edits keep whatever the facade gives them
        $requireRealFloor = $mappingVersion !== null;

        return DB::transaction(function () use (
            $handler,
            $mapObject,
            $data,
            $attributes,
            $dungeonRoute,
            $user,
            $facadeMappingVersion,
            $requireRealFloor,
        ) {
            $beforeMapObject = $mapObject === null ? null : clone $mapObject;

            // The client posts the facade floor's id when it drew on the facade map - everything it
            // sent along with it is then expressed in facade coordinates and needs converting back
            $facadeFloor = $facadeMappingVersion === null || !$handler->convertsFacadeCoordinates() ?
                null : $this->getFacadeFloor($attributes);
            $storedFloor  = $facadeFloor === null ? null : $this->getStoredFloor($mapObject);
            $facadeLatLng = $facadeFloor === null || !is_a($handler->getModelClass(), HasLatLngInterface::class, true) ?
                null : new LatLng((float)$attributes['lat'], (float)$attributes['lng'], $facadeFloor);

            if ($facadeMappingVersion !== null && $facadeLatLng !== null) {
                $latLng = $requireRealFloor ?
                    $this->convertFacadeLocationOntoRealFloor($facadeMappingVersion, $facadeLatLng, $storedFloor) :
                    $this->coordinatesService->convertFacadeMapLocationToMapLocation($facadeMappingVersion, $facadeLatLng);

                $attributes['lat']      = $latLng->getLat();
                $attributes['lng']      = $latLng->getLng();
                $attributes['floor_id'] = $latLng->getFloor()?->id;
            }

            $mapObject = $this->write($handler->getModelClass(), $mapObject, $attributes);
            $polyline  = $this->savePolyline(
                $mapObject,
                $attributes,
                $dungeonRoute,
                $user,
                $facadeMappingVersion,
                $facadeFloor,
                $storedFloor,
                $requireRealFloor,
            );

            $handler->afterSave($mapObject, $beforeMapObject, $data);

            $this->logSave($handler, $dungeonRoute, $user, $beforeMapObject, $mapObject);

            // The change logs above must record the real coordinates, so only now put the facade
            // coordinates back - the client drew those and cannot make sense of anything else
            if ($facadeFloor !== null) {
                $this->restoreFacadeCoordinates($mapObject, $facadeFloor, $facadeLatLng, $polyline, $attributes['polyline']['vertices_json'] ?? null);
            }

            if ($facadeMappingVersion !== null) {
                $handler->addFacadeAttributes($mapObject, $facadeMappingVersion);
            }

            $this->broadcastChanged($handler, $mapObject, $dungeonRoute, $user);

            return $mapObject;
        });
    }

    public function deleteMapObject(Model $mapObject, ?DungeonRoute $dungeonRoute, ?User $user): bool
    {
        $handler = $this->getHandler($mapObject::class);

        $deleted = DB::transaction(function () use ($handler, $mapObject, $dungeonRoute, $user): bool {
            // Nothing has been written yet, so there is nothing to roll back
            if (!$mapObject->delete()) {
                return false;
            }

            $handler->afterDelete($mapObject);

            // Trigger mapping changed event so the mapping gets saved across all environments
            if ($mapObject instanceof MappingModelInterface && $handler->logsMappingChange($mapObject, null)) {
                $this->mappingChanged($mapObject, null);
            }

            if ($dungeonRoute !== null) {
                $this->dungeonRouteChangedBy($dungeonRoute, $user, $mapObject, null);

                // Touch the route so that the thumbnail gets updated
                $dungeonRoute->touch();
            }

            return true;
        });

        if ($deleted && $user !== null) {
            // Broadcast only once the delete is committed, so no listener can read pre-commit state
            try {
                broadcast($handler->makeDeletedEvent($dungeonRoute ?? $mapObject->getAttribute('floor')->dungeon, $user, $mapObject));
            } catch (BroadcastException) {
                // Ignore broadcast failures
            }
        }

        return $deleted;
    }

    /**
     * @template TModel of Model
     *
     * @param class-string<TModel> $modelClass
     *
     * @return MapObjectHandlerInterface<TModel>
     */
    private function getHandler(string $modelClass): MapObjectHandlerInterface
    {
        if ($this->handlersByModelClass === null) {
            $this->handlersByModelClass = [];
            foreach (self::HANDLERS as $handlerClass) {
                $handler                                               = $this->container->make($handlerClass);
                $this->handlersByModelClass[$handler->getModelClass()] = $handler;
            }
        }

        /** @var MapObjectHandlerInterface<TModel> */
        return $this->handlersByModelClass[$modelClass] ?? throw new UnexpectedValueException(
            sprintf('%s is not a map object', $modelClass),
        );
    }

    /**
     * @template TModel of Model
     *
     * @param MapObjectHandlerInterface<TModel> $handler
     * @param TModel|null                       $mapObject
     * @param array<string, mixed>              $data
     *
     * @return array<string, mixed>
     */
    private function getAttributesToWrite(
        MapObjectHandlerInterface $handler,
        ?Model                    $mapObject,
        array                     $data,
        ?MappingVersion           $mappingVersion,
        ?DungeonRoute             $dungeonRoute,
    ): array {
        $modelClass = $handler->getModelClass();

        // A new map object posts the placeholder id -1; the database assigns the real one
        unset($data['id']);

        if (is_a($modelClass, BelongsToDungeonRouteInterface::class, true)) {
            $data['dungeon_route_id'] = $dungeonRoute?->id;

            if (is_a($modelClass, HasPolylineInterface::class, true)) {
                $data['polyline_id'] = $mapObject?->getAttribute('polyline_id') ?? -1;
            }
        }

        $attributes = $handler->prepareData($data, $mappingVersion);

        if (is_a($modelClass, MappingModelInterface::class, true)) {
            $attributes['mapping_version_id'] = $mappingVersion?->id;
        }

        return $attributes;
    }

    /**
     * @template TModel of Model
     *
     * @param class-string<TModel> $modelClass
     * @param TModel|null          $mapObject
     * @param array<string, mixed> $attributes
     *
     * @return TModel
     *
     * @throws Exception
     */
    private function write(string $modelClass, ?Model $mapObject, array $attributes): Model
    {
        if ($mapObject === null) {
            $mapObject = $modelClass::create($attributes);
            $success   = $mapObject instanceof $modelClass;
        } else {
            $success = $mapObject->update($attributes);
        }

        if (!$success) {
            throw new Exception('Unable to save model!');
        }

        return $mapObject->load($this->getRelationsToLoad($mapObject));
    }

    /**
     * @param array<string, mixed> $attributes
     * @param Floor|null           $facadeFloor The facade floor the vertices were drawn on, if any
     * @param Floor|null           $storedFloor The real floor the object is stored on, null for a new one
     *
     * @throws Exception
     * @throws ValidationException
     */
    private function savePolyline(
        Model           $mapObject,
        array           $attributes,
        ?DungeonRoute   $dungeonRoute,
        ?User           $user,
        ?MappingVersion $facadeMappingVersion,
        ?Floor          $facadeFloor,
        ?Floor          $storedFloor,
        bool            $requireRealFloor,
    ): ?Polyline {
        if (!$mapObject instanceof HasPolylineInterface || !isset($attributes['polyline'])) {
            return null;
        }

        /** @var int|null $polylineId */
        $polylineId = $mapObject->getAttribute('polyline_id');

        return $this->savePolylineToModel(
            $this->coordinatesService,
            $dungeonRoute,
            $facadeMappingVersion,
            $facadeFloor,
            Polyline::findOrNew($polylineId),
            $mapObject,
            $attributes['polyline'],
            $user,
            $requireRealFloor,
            $storedFloor,
        );
    }

    /**
     * @template TModel of Model
     *
     * @param MapObjectHandlerInterface<TModel> $handler
     * @param TModel|null                       $beforeMapObject
     * @param TModel                            $mapObject
     *
     * @throws Exception
     */
    private function logSave(
        MapObjectHandlerInterface $handler,
        ?DungeonRoute             $dungeonRoute,
        ?User                     $user,
        ?Model                    $beforeMapObject,
        Model                     $mapObject,
    ): void {
        if ($dungeonRoute !== null) {
            $this->dungeonRouteChangedBy($dungeonRoute, $user, $beforeMapObject, $mapObject);

            // Touch the route so that the thumbnail gets updated
            $dungeonRoute->touch();
        }

        // Trigger mapping changed event so the mapping gets saved across all environments
        if ($mapObject instanceof MappingModelInterface && $handler->logsMappingChange($beforeMapObject, $mapObject)) {
            $this->mappingChanged($beforeMapObject instanceof MappingModelInterface ? $beforeMapObject : null, $mapObject);
        }
    }

    /**
     * @template TModel of Model
     *
     * @param MapObjectHandlerInterface<TModel> $handler
     * @param TModel                            $mapObject
     */
    private function broadcastChanged(MapObjectHandlerInterface $handler, Model $mapObject, ?DungeonRoute $dungeonRoute, ?User $user): void
    {
        if ($user === null) {
            return;
        }

        /** @var Floor|null $floor */
        $floor       = $mapObject->getAttribute('floor');
        $echoContext = $dungeonRoute ?? $floor->dungeon ?? throw new UnexpectedValueException(
            sprintf('%s %s has no dungeon route or floor to broadcast to', $mapObject::class, $mapObject->getKey()),
        );

        try {
            broadcast($handler->makeChangedEvent($echoContext, $user, $mapObject));
        } catch (BroadcastException) {
            // Ignore broadcast failures
        }
    }

    /**
     * A point outside every floor union area stays on the facade floor when converted. An existing model shown on the
     * facade from a floor with a single floor union can lie outside that union's areas, so it keeps its own floor.
     *
     * @throws ValidationException When the location belongs to no floor other than the facade
     */
    private function convertFacadeLocationOntoRealFloor(
        MappingVersion $mappingVersion,
        LatLng         $facadeLatLng,
        ?Floor         $storedFloor,
    ): LatLng {
        $latLng = $this->coordinatesService->convertFacadeMapLocationToMapLocation($mappingVersion, $facadeLatLng);

        if ($latLng->getFloor()?->facade && $storedFloor !== null) {
            $latLng = $this->coordinatesService->convertFacadeMapLocationToMapLocation($mappingVersion, $facadeLatLng, $storedFloor);
        }

        if ($latLng->getFloor()?->facade) {
            throw ValidationException::withMessages([
                'lat' => __('validation.custom.facade_location.outside_floor_union_areas'),
            ]);
        }

        return $latLng;
    }

    /**
     * The real floor an existing model is stored on in the database, null for a new model.
     */
    private function getStoredFloor(?Model $model): ?Floor
    {
        /** @var int|null $floorId */
        $floorId = $model?->getOriginal('floor_id');
        if ($floorId === null) {
            return null;
        }

        /** @var Floor|null $floor */
        $floor = Floor::find($floorId);

        return $floor?->facade ? null : $floor;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function getFacadeFloor(array $data): ?Floor
    {
        if (!isset($data['floor_id'])) {
            return null;
        }

        /** @var Floor|null $floor */
        $floor = Floor::find($data['floor_id']);

        return $floor?->facade ? $floor : null;
    }

    private function restoreFacadeCoordinates(
        Model     $model,
        Floor     $facadeFloor,
        ?LatLng   $facadeLatLng,
        ?Polyline $polyline,
        ?string   $facadeVerticesJson,
    ): void {
        if ($model instanceof HasLatLngInterface && $facadeLatLng !== null) {
            $model->setLatLng($facadeLatLng);
        }

        if ($polyline !== null && $facadeVerticesJson !== null) {
            $model->setAttribute('floor_id', $facadeFloor->id);
            $polyline->setAttribute('vertices_json', $facadeVerticesJson);
        }

        $model->setRelation('floor', $facadeFloor);
    }

    /** @return array<int, string> */
    private function getRelationsToLoad(Model $model): array
    {
        $relations = ['floor', 'floor.dungeon'];

        if ($model instanceof MappingModelInterface) {
            $relations[] = 'mappingVersion';
        }

        return $relations;
    }
}
