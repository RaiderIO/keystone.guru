<?php

namespace App\Service\MapObject\Handlers;

use App\Events\Models\DungeonTransport\DungeonTransportChangedEvent;
use App\Events\Models\DungeonTransport\DungeonTransportDeletedEvent;
use App\Events\Models\ModelChangedEvent;
use App\Events\Models\ModelDeletedEvent;
use App\Logic\Structs\LatLng;
use App\Models\DungeonTransport;
use App\Models\Floor\Floor;
use App\Models\Mapping\MappingVersion;
use App\Models\User;
use App\Repositories\Interfaces\DungeonTransportRepositoryInterface;
use App\Service\Coordinates\CoordinatesServiceInterface;
use Illuminate\Database\Eloquent\Model;
use Override;

/**
 * @extends AbstractMapObjectHandler<DungeonTransport>
 */
class DungeonTransportHandler extends AbstractMapObjectHandler
{
    public function __construct(
        private readonly CoordinatesServiceInterface         $coordinatesService,
        private readonly DungeonTransportRepositoryInterface $dungeonTransportRepository,
    ) {
    }

    public function getModelClass(): string
    {
        return DungeonTransport::class;
    }

    #[Override]
    public function prepareData(array $data, ?MappingVersion $mappingVersion): array
    {
        if ($mappingVersion !== null && isset($data['path_vertices_json'])) {
            $data['path_vertices_json'] = json_encode($this->convertFacadePathVertices($mappingVersion, $data['path_vertices_json']));
        }

        return $data;
    }

    #[Override]
    public function addFacadeAttributes(Model $mapObject, MappingVersion $mappingVersion): void
    {
        $mapObject->addFacadePathVertices($this->coordinatesService, $mappingVersion);
    }

    #[Override]
    public function afterDelete(Model $mapObject): void
    {
        $this->dungeonTransportRepository->unlinkTransportsLinkedTo($mapObject->id);
    }

    public function makeChangedEvent(Model $context, User $user, Model $mapObject): ModelChangedEvent
    {
        return new DungeonTransportChangedEvent($context, $user, $mapObject);
    }

    public function makeDeletedEvent(Model $context, User $user, Model $mapObject): ModelDeletedEvent
    {
        return new DungeonTransportDeletedEvent($context, $user, $mapObject);
    }

    /**
     * Converts each vertex on a facade floor back onto the floor it belongs to.
     *
     * @param array<int, array{lat: float|string, lng: float|string, floor_id: int|string}> $pathVertices
     *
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
}
