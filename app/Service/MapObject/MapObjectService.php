<?php

namespace App\Service\MapObject;

use App\Events\Models\Arrow\ArrowChangedEvent;
use App\Events\Models\Arrow\ArrowDeletedEvent;
use App\Events\Models\Brushline\BrushlineChangedEvent;
use App\Events\Models\Brushline\BrushlineDeletedEvent;
use App\Events\Models\DungeonFloorSwitchMarker\DungeonFloorSwitchMarkerChangedEvent;
use App\Events\Models\DungeonFloorSwitchMarker\DungeonFloorSwitchMarkerDeletedEvent;
use App\Events\Models\DungeonStart\DungeonStartChangedEvent;
use App\Events\Models\DungeonStart\DungeonStartDeletedEvent;
use App\Events\Models\DungeonTransport\DungeonTransportChangedEvent;
use App\Events\Models\DungeonTransport\DungeonTransportDeletedEvent;
use App\Events\Models\Enemy\EnemyChangedEvent;
use App\Events\Models\Enemy\EnemyDeletedEvent;
use App\Events\Models\EnemyForcesCheckpoint\EnemyForcesCheckpointChangedEvent;
use App\Events\Models\EnemyForcesCheckpoint\EnemyForcesCheckpointDeletedEvent;
use App\Events\Models\EnemyPack\EnemyPackChangedEvent;
use App\Events\Models\EnemyPack\EnemyPackDeletedEvent;
use App\Events\Models\EnemyPatrol\EnemyPatrolChangedEvent;
use App\Events\Models\EnemyPatrol\EnemyPatrolDeletedEvent;
use App\Events\Models\FloorUnion\FloorUnionChangedEvent;
use App\Events\Models\FloorUnion\FloorUnionDeletedEvent;
use App\Events\Models\FloorUnionArea\FloorUnionAreaChangedEvent;
use App\Events\Models\FloorUnionArea\FloorUnionAreaDeletedEvent;
use App\Events\Models\MapIcon\MapIconChangedEvent;
use App\Events\Models\MapIcon\MapIconDeletedEvent;
use App\Events\Models\MapText\MapTextChangedEvent;
use App\Events\Models\MapText\MapTextDeletedEvent;
use App\Events\Models\ModelChangedEvent;
use App\Events\Models\ModelDeletedEvent;
use App\Events\Models\MountableArea\MountableAreaChangedEvent;
use App\Events\Models\MountableArea\MountableAreaDeletedEvent;
use App\Events\Models\Path\PathChangedEvent;
use App\Events\Models\Path\PathDeletedEvent;
use App\Events\Models\Polygon\PolygonChangedEvent;
use App\Events\Models\Polygon\PolygonDeletedEvent;
use App\Http\Controllers\Traits\ChangesDungeonRoute;
use App\Http\Controllers\Traits\ChangesMapping;
use App\Logic\Structs\LatLng;
use App\Models\Arrow;
use App\Models\Brushline;
use App\Models\DungeonFloorSwitchMarker;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonStart;
use App\Models\DungeonTransport;
use App\Models\Enemy;
use App\Models\EnemyForcesCheckpoint;
use App\Models\EnemyPack;
use App\Models\EnemyPatrol;
use App\Models\Floor\Floor;
use App\Models\Floor\FloorUnion;
use App\Models\Floor\FloorUnionArea;
use App\Models\Interfaces\BelongsToDungeonRouteInterface;
use App\Models\Interfaces\HasLatLngInterface;
use App\Models\Interfaces\HasPolylineInterface;
use App\Models\MapIcon;
use App\Models\Mapping\MappingModelInterface;
use App\Models\Mapping\MappingVersion;
use App\Models\MapText;
use App\Models\MountableArea;
use App\Models\Path;
use App\Models\Polygon;
use App\Models\Polyline;
use App\Models\User;
use App\Repositories\Interfaces\DungeonTransportRepositoryInterface;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\MapObject\Traits\SavesPolylines;
use Exception;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use UnexpectedValueException;

class MapObjectService implements MapObjectServiceInterface
{
    use ChangesDungeonRoute;
    use ChangesMapping;
    use SavesPolylines;

    /** Their delete is broadcast before it is committed; that of the other types only after. */
    private const array DELETE_BROADCAST_INSIDE_TRANSACTION = [
        Enemy::class,
        EnemyForcesCheckpoint::class,
        EnemyPack::class,
        FloorUnion::class,
        FloorUnionArea::class,
        MountableArea::class,
    ];

    /** Their delete has no transaction, and is broadcast before it is logged. */
    private const array DELETE_WITHOUT_TRANSACTION = [
        DungeonFloorSwitchMarker::class,
        DungeonStart::class,
        DungeonTransport::class,
    ];

    public function __construct(
        private readonly CoordinatesServiceInterface         $coordinatesService,
        private readonly DungeonTransportRepositoryInterface $dungeonTransportRepository,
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
        // A new map object posts the placeholder id -1; the database assigns the real one
        unset($data['id']);

        if (is_a($modelClass, BelongsToDungeonRouteInterface::class, true)) {
            $data['dungeon_route_id'] = $dungeonRoute?->id;

            if (is_a($modelClass, HasPolylineInterface::class, true)) {
                $data['polyline_id'] = $mapObject?->getAttribute('polyline_id') ?? -1;
            }
        }

        // The team is only assigned once the icon is saved
        $teamId = null;
        if ($modelClass === MapIcon::class) {
            $teamId          = $data['team_id'] ?? null;
            $data['team_id'] = null;
        }

        if (is_a($modelClass, MappingModelInterface::class, true)) {
            $data['mapping_version_id'] = $mappingVersion?->id;
        }

        if ($mappingVersion !== null && isset($data['path_vertices_json']) && $modelClass === DungeonTransport::class) {
            $data['path_vertices_json'] = json_encode($this->convertFacadePathVertices($mappingVersion, $data['path_vertices_json']));
        }

        // The given enemy can already carry its new floor, so its previous one is read from the database
        $previousEnemyFloor = $mapObject instanceof Enemy ? Enemy::with(['floor'])->find($mapObject->id)?->floor : null;

        // The mapping version whose facade the incoming coordinates may be expressed in. An object of the mapping has
        // its own mapping version, an object of a route inherits it from the route
        $facadeMappingVersion = $mappingVersion ?? $dungeonRoute?->mappingVersion;
        // Mapping edits made on the facade must land on a real floor; route scoped edits keep whatever the facade gives them
        $requireRealFloor = $mappingVersion !== null;

        return DB::transaction(function () use (
            $modelClass,
            $mapObject,
            $data,
            $dungeonRoute,
            $user,
            $teamId,
            $previousEnemyFloor,
            $facadeMappingVersion,
            $requireRealFloor,
        ) {
            $beforeModel = $mapObject === null ? null : clone $mapObject;

            // The client posts the facade floor's id when it drew on the facade map - everything it
            // sent along with it is then expressed in facade coordinates and needs converting back
            $facadeFloor = $facadeMappingVersion === null || !$this->shouldConvertFacadeCoordinates($modelClass) ?
                null : $this->getFacadeFloor($data);
            $facadeLatLng = null;
            $storedFloor  = $facadeFloor === null ? null : $this->getStoredFloor($mapObject);

            if ($facadeFloor !== null && is_a($modelClass, HasLatLngInterface::class, true)) {
                $facadeLatLng = new LatLng((float)$data['lat'], (float)$data['lng'], $facadeFloor);

                $latLng = $requireRealFloor ?
                    $this->convertFacadeLocationOntoRealFloor($facadeMappingVersion, $facadeLatLng, $storedFloor) :
                    $this->coordinatesService->convertFacadeMapLocationToMapLocation($facadeMappingVersion, $facadeLatLng);

                $data['lat']      = $latLng->getLat();
                $data['lng']      = $latLng->getLng();
                $data['floor_id'] = $latLng->getFloor()?->id;
            }

            if ($mapObject === null) {
                $mapObject = $modelClass::create($data);
                $success   = $mapObject instanceof $modelClass;
            } else {
                $success = $mapObject->update($data);
            }

            if (!$success) {
                throw new Exception('Unable to save model!');
            }

            $mapObject->load($this->getRelationsToLoad($mapObject));

            $polyline = null;
            if ($mapObject instanceof HasPolylineInterface && isset($data['polyline'])) {
                /** @var int|null $polylineId */
                $polylineId = $mapObject->getAttribute('polyline_id');
                $polyline   = $this->savePolylineToModel(
                    $this->coordinatesService,
                    $dungeonRoute,
                    $facadeMappingVersion,
                    $facadeFloor,
                    Polyline::findOrNew($polylineId),
                    $mapObject,
                    $data['polyline'],
                    $user,
                    $requireRealFloor,
                    $storedFloor,
                );
            }

            if ($mapObject instanceof Enemy) {
                $this->completeEnemy($mapObject, $previousEnemyFloor);
            } elseif ($mapObject instanceof MapIcon) {
                $this->completeMapIcon($mapObject, $teamId, $data['linked_awakened_obelisk_id'] ?? null);
            } elseif ($mapObject instanceof Path) {
                $mapObject->setLinkedAwakenedObeliskByMapIconId($data['linked_awakened_obelisk_id'] ?? null);
            }

            if ($dungeonRoute !== null) {
                $this->dungeonRouteChangedBy($dungeonRoute, $user, $beforeModel, $mapObject);

                // Touch the route so that the thumbnail gets updated
                $dungeonRoute->touch();
            }

            // Trigger mapping changed event so the mapping gets saved across all environments
            if ($mapObject instanceof MappingModelInterface) {
                $beforeMappingModel = $beforeModel instanceof MappingModelInterface ? $beforeModel : null;

                if ($this->shouldCallMappingChanged($beforeMappingModel, $mapObject)) {
                    $this->mappingChanged($beforeMappingModel, $mapObject);
                }
            }

            // The change logs above must record the real coordinates, so only now put the facade
            // coordinates back - the client drew those and cannot make sense of anything else
            if ($facadeFloor !== null) {
                $this->restoreFacadeCoordinates($mapObject, $facadeFloor, $facadeLatLng, $polyline, $data['polyline']['vertices_json'] ?? null);
            }

            if ($facadeMappingVersion !== null) {
                $this->addFacadeAttributes($facadeMappingVersion, $mapObject);
            }

            if ($user !== null) {
                /** @var Floor|null $floor */
                $floor       = $mapObject->getAttribute('floor');
                $echoContext = $dungeonRoute ?? $floor->dungeon ?? throw new UnexpectedValueException(
                    sprintf('%s %s has no dungeon route or floor to broadcast to', $mapObject::class, $mapObject->getKey()),
                );

                try {
                    broadcast($this->getModelChangedEvent($echoContext, $user, $mapObject));
                } catch (BroadcastException) {
                    // Ignore broadcast failures
                }
            }

            return $mapObject;
        });
    }

    public function deleteMapObject(Model $mapObject, ?DungeonRoute $dungeonRoute, ?User $user): bool
    {
        if (in_array($mapObject::class, self::DELETE_WITHOUT_TRANSACTION, true)) {
            return $this->deleteWithoutTransaction($mapObject, $user);
        }

        $broadcastInsideTransaction = in_array($mapObject::class, self::DELETE_BROADCAST_INSIDE_TRANSACTION, true);

        $deleted = DB::transaction(function () use ($mapObject, $dungeonRoute, $user, $broadcastInsideTransaction): bool {
            // Nothing has been written yet, so there is nothing to roll back
            if (!$mapObject->delete()) {
                return false;
            }

            // Trigger mapping changed event so the mapping gets saved across all environments
            if ($mapObject instanceof MappingModelInterface && $this->shouldCallMappingChanged($mapObject, null)) {
                $this->mappingChanged($mapObject, null);
            }

            if ($dungeonRoute !== null) {
                $this->dungeonRouteChangedBy($dungeonRoute, $user, $mapObject, null);

                // Touch the route so that the thumbnail gets updated
                $dungeonRoute->touch();
            }

            if ($broadcastInsideTransaction) {
                $this->broadcastDeleted($mapObject, $dungeonRoute, $user);
            }

            return true;
        });

        if ($deleted && !$broadcastInsideTransaction) {
            // Broadcast only once the delete is committed, so no listener can read pre-commit state
            $this->broadcastDeleted($mapObject, $dungeonRoute, $user);
        }

        return $deleted;
    }

    private function deleteWithoutTransaction(Model $mapObject, ?User $user): bool
    {
        // The change log below holds the relations that are loaded, the dungeon among them
        $mapObject->loadMissing('floor.dungeon');

        if (!$mapObject->delete()) {
            return false;
        }

        if ($mapObject instanceof DungeonTransport) {
            $this->dungeonTransportRepository->unlinkTransportsLinkedTo($mapObject->id);
        }

        $this->broadcastDeleted($mapObject, null, $user);

        // Trigger mapping changed event so the mapping gets saved across all environments
        if ($mapObject instanceof MappingModelInterface) {
            $this->mappingChanged($mapObject, null);
        }

        return true;
    }

    private function broadcastDeleted(Model $mapObject, ?DungeonRoute $dungeonRoute, ?User $user): void
    {
        if ($user === null) {
            return;
        }

        try {
            broadcast($this->getModelDeletedEvent($dungeonRoute ?? $mapObject->getAttribute('floor')->dungeon, $user, $mapObject));
        } catch (BroadcastException) {
            // Ignore broadcast failures
        }
    }

    /**
     * Loads what the admin map reads from a saved enemy, and moves an enemy that changed floors to the same in-game
     * location on its new floor.
     */
    private function completeEnemy(Enemy $enemy, ?Floor $previousFloor): void
    {
        $enemy->load([
            'npc',
            'npc.enemyForces',
            // The admin map re-assigns the enemy's npc from this response - include what the visuals/tooltips read
            'npc.type',
            'npc.class',
            'npc.npcBolsteringWhitelists',
            'npc.npcHealths',
            'npc.spells',
            'floor',
        ])->makeHidden(['floor']);

        // Perform floor change and move enemy to the correct location on the new floor
        if ($previousFloor !== null && $enemy->floor->id !== $previousFloor->id) {
            $ingameXY  = $this->coordinatesService->calculateIngameLocationForMapLocation($enemy->getLatLng()->setFloor($previousFloor));
            $newLatLng = $this->coordinatesService->calculateMapLocationForIngameLocation($ingameXY->setFloor($enemy->floor));

            $enemy->update($newLatLng->toArray());
        }

        if ($enemy->npc !== null) {
            $enemy->npc->name = __($enemy->npc->name);
            foreach ($enemy->npc->spells as $spell) {
                $spell->name           = $spell->getTranslatedName();
                $spell->category       = __($spell->category);
                $spell->cooldown_group = __($spell->cooldown_group);
            }
        }
    }

    private function completeMapIcon(MapIcon $mapIcon, ?int $teamId, ?int $linkedAwakenedObeliskId): void
    {
        if ($teamId !== null) {
            $mapIcon->update([
                'team_id'          => $teamId,
                'dungeon_route_id' => null,
            ]);
        }

        // Set or unset the linked awakened obelisks now that we have an ID
        $mapIcon->setLinkedAwakenedObeliskByMapIconId($linkedAwakenedObeliskId);
    }

    private function shouldCallMappingChanged(?MappingModelInterface $beforeModel, ?MappingModelInterface $afterModel): bool
    {
        $model = $beforeModel ?? $afterModel;

        return match (true) {
            $model instanceof FloorUnion => false,
            // An icon that is shared with a team has no route either, so only its mapping version tells it is part of the mapping
            $model instanceof MapIcon => $beforeModel?->getAttribute('mapping_version_id') !== null || $afterModel?->getAttribute('mapping_version_id') !== null,
            default                   => true,
        };
    }

    /**
     * A floor union positions a floor onto the facade floor - its own lat/lng is a facade coordinate and must be stored
     * exactly as it came in.
     *
     * @param class-string<Model> $modelClass
     */
    private function shouldConvertFacadeCoordinates(string $modelClass): bool
    {
        return $modelClass !== FloorUnion::class;
    }

    /**
     * Adds the facade's view of any attributes beyond lat/lng and the polyline that the model stores in real floor
     * coordinates, so a client showing the facade floor next to the other floors can draw them there.
     */
    private function addFacadeAttributes(MappingVersion $mappingVersion, Model $mapObject): void
    {
        if ($mapObject instanceof DungeonTransport) {
            $mapObject->addFacadePathVertices($this->coordinatesService, $mappingVersion);
        } elseif ($mapObject instanceof MapText) {
            $mapObject->addFontScale($this->coordinatesService, $mappingVersion);
        }
    }

    /**
     * Converts each vertex on a facade floor back onto the floor it belongs to.
     *
     * @param  array<int, array{lat: float|string, lng: float|string, floor_id: int|string}> $pathVertices
     * @return array<int, array{lat: float, lng: float, floor_id: int}>
     */
    private function convertFacadePathVertices(MappingVersion $mappingVersion, array $pathVertices): array
    {
        $floorsById = $mappingVersion->dungeon->floors->keyBy('id');

        $result = [];
        foreach ($pathVertices as $pathVertex) {
            /** @var Floor $floor */
            $floor  = $floorsById->get((int)$pathVertex['floor_id']);
            $latLng = new LatLng((float)$pathVertex['lat'], (float)$pathVertex['lng'], $floor);

            if ($floor->facade) {
                $latLng = $this->coordinatesService->convertFacadeMapLocationToMapLocation($mappingVersion, $latLng);
            }

            $result[] = [
                'lat'      => $latLng->getLat(DungeonTransport::PATH_VERTEX_PRECISION),
                'lng'      => $latLng->getLng(DungeonTransport::PATH_VERTEX_PRECISION),
                'floor_id' => ($latLng->getFloor() ?? $floor)->id,
            ];
        }

        return $result;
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

    private function getModelChangedEvent(Model $context, User $user, Model $mapObject): ModelChangedEvent
    {
        return match ($mapObject::class) {
            Arrow::class                    => new ArrowChangedEvent($context, $user, $mapObject),
            Brushline::class                => new BrushlineChangedEvent($context, $user, $mapObject),
            DungeonFloorSwitchMarker::class => new DungeonFloorSwitchMarkerChangedEvent($context, $user, $mapObject),
            DungeonStart::class             => new DungeonStartChangedEvent($context, $user, $mapObject),
            DungeonTransport::class         => new DungeonTransportChangedEvent($context, $user, $mapObject),
            Enemy::class                    => new EnemyChangedEvent($this->coordinatesService, $context, $user, $mapObject),
            EnemyForcesCheckpoint::class    => new EnemyForcesCheckpointChangedEvent($context, $user, $mapObject),
            EnemyPack::class                => new EnemyPackChangedEvent($context, $user, $mapObject),
            EnemyPatrol::class              => new EnemyPatrolChangedEvent($context, $user, $mapObject),
            FloorUnion::class               => new FloorUnionChangedEvent($context, $user, $mapObject),
            FloorUnionArea::class           => new FloorUnionAreaChangedEvent($context, $user, $mapObject),
            MapIcon::class                  => new MapIconChangedEvent($this->coordinatesService, $context, $user, $mapObject),
            MapText::class                  => new MapTextChangedEvent($context, $user, $mapObject),
            MountableArea::class            => new MountableAreaChangedEvent($context, $user, $mapObject),
            Path::class                     => new PathChangedEvent($context, $user, $mapObject),
            Polygon::class                  => new PolygonChangedEvent($context, $user, $mapObject),
            default                         => throw new UnexpectedValueException(sprintf('%s is not a map object', $mapObject::class)),
        };
    }

    private function getModelDeletedEvent(Model $context, User $user, Model $mapObject): ModelDeletedEvent
    {
        return match ($mapObject::class) {
            Arrow::class                    => new ArrowDeletedEvent($context, $user, $mapObject),
            Brushline::class                => new BrushlineDeletedEvent($context, $user, $mapObject),
            DungeonFloorSwitchMarker::class => new DungeonFloorSwitchMarkerDeletedEvent($context, $user, $mapObject),
            DungeonStart::class             => new DungeonStartDeletedEvent($context, $user, $mapObject),
            DungeonTransport::class         => new DungeonTransportDeletedEvent($context, $user, $mapObject),
            Enemy::class                    => new EnemyDeletedEvent($context, $user, $mapObject),
            EnemyForcesCheckpoint::class    => new EnemyForcesCheckpointDeletedEvent($context, $user, $mapObject),
            EnemyPack::class                => new EnemyPackDeletedEvent($context, $user, $mapObject),
            EnemyPatrol::class              => new EnemyPatrolDeletedEvent($context, $user, $mapObject),
            FloorUnion::class               => new FloorUnionDeletedEvent($context, $user, $mapObject),
            FloorUnionArea::class           => new FloorUnionAreaDeletedEvent($context, $user, $mapObject),
            MapIcon::class                  => new MapIconDeletedEvent($context, $user, $mapObject),
            MapText::class                  => new MapTextDeletedEvent($context, $user, $mapObject),
            MountableArea::class            => new MountableAreaDeletedEvent($context, $user, $mapObject),
            Path::class                     => new PathDeletedEvent($context, $user, $mapObject),
            Polygon::class                  => new PolygonDeletedEvent($context, $user, $mapObject),
            default                         => throw new UnexpectedValueException(sprintf('%s is not a map object', $mapObject::class)),
        };
    }
}
