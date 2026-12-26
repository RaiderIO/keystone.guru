<?php

namespace App\Service\MDT;

use App\Logic\MDT\Conversion;
use App\Logic\Structs\LatLng;
use App\Models\Floor\Floor;
use App\Models\Floor\FloorUnion;
use App\Models\Mapping\MappingVersion;
use App\Service\Coordinates\CoordinatesService;
use App\Service\Coordinates\CoordinatesServiceInterface;

/**
 * An MDT object on a facade stores a point and no floor behind it. The import takes the floor whose area contains the
 * point, which is another floor than the object's own when it was placed outside its own floor's area. The export then
 * adds the floor under a key of our own: MDT ignores keys it does not know, and keeps them in the strings it exports.
 */
class FacadeFloorHint
{
    public const string KEY = 'kg';

    /** @var float Half of the 0.1 that MDT coordinates are rounded to */
    private const float COORDINATE_TOLERANCE = 0.05;

    public function __construct(
        private readonly CoordinatesServiceInterface $coordinatesService,
    ) {
    }

    /**
     * What to add to an exported MDT object: nothing when the import finds $floor by itself.
     *
     * @param  Floor|null                                          $floor         The floor the object is on
     * @param  list<LatLng>                                        $facadeLatLngs The object's points as exported, in order
     * @return array{kg?: array{floor: int, x: string, y: string}}
     */
    public function export(MappingVersion $mappingVersion, ?Floor $floor, array $facadeLatLngs): array
    {
        if ($floor === null || $facadeLatLngs === [] || !$facadeLatLngs[0]->getFloor()?->facade || !$this->isOnMap($facadeLatLngs[0])) {
            return [];
        }

        if ($this->getFloorFoundByImport($mappingVersion, $facadeLatLngs)?->id === $floor->id) {
            return [];
        }

        $mdtCoordinates = Conversion::convertLatLngToMDTCoordinateString($facadeLatLngs[0]);

        return [
            self::KEY => [
                'floor' => $floor->index,
                // Moving the object in MDT leaves these behind, which tells the import to distrust the floor
                'x' => $mdtCoordinates['x'],
                'y' => $mdtCoordinates['y'],
            ],
        ];
    }

    /**
     * The floor an MDT object says it is on, or null when it says none, stands elsewhere than its hint
     * or lies outside the facade's image.
     *
     * @param array<mixed> $object
     * @param mixed        $x      The x of the object's first point
     * @param mixed        $y      The y of the object's first point
     */
    public function import(MappingVersion $mappingVersion, Floor $facadeFloor, array $object, mixed $x, mixed $y): ?Floor
    {
        $hint       = $object[self::KEY] ?? null;
        $floorIndex = is_array($hint) && is_numeric($hint['floor'] ?? null) ? filter_var($hint['floor'], FILTER_VALIDATE_INT) : false;

        if ($floorIndex === false ||
            !$this->isSameCoordinate($hint['x'] ?? null, $x) || !$this->isSameCoordinate($hint['y'] ?? null, $y)) {
            return null;
        }

        if (!$this->isOnMap(Conversion::convertMDTCoordinateToLatLng(['x' => (float)$x, 'y' => (float)$y], $facadeFloor))) {
            return null;
        }

        return $mappingVersion->getFloorUnionsOnFloor($facadeFloor->id)
            ->first(static fn(FloorUnion $floorUnion): bool => $floorUnion->targetFloor->index === $floorIndex)
            ?->targetFloor;
    }

    /**
     * A location outside the facade's image carries no hint: it belongs to no floor.
     */
    public function isOnMap(LatLng $facadeLatLng): bool
    {
        return $facadeLatLng->getLat() <= 0 && $facadeLatLng->getLat() >= CoordinatesService::MAP_MAX_LAT &&
            $facadeLatLng->getLng() >= 0 && $facadeLatLng->getLng() <= CoordinatesService::MAP_MAX_LNG;
    }

    /**
     * @param list<LatLng> $facadeLatLngs
     */
    private function getFloorFoundByImport(MappingVersion $mappingVersion, array $facadeLatLngs): ?Floor
    {
        foreach ($facadeLatLngs as $facadeLatLng) {
            $floor = $this->coordinatesService->convertFacadeMapLocationToMapLocation(
                $mappingVersion,
                Conversion::convertMDTCoordinateToLatLng(
                    Conversion::convertLatLngToMDTCoordinate($facadeLatLng),
                    $facadeLatLng->getFloor(),
                ),
            )->getFloor();

            if (!$floor?->facade) {
                return $floor;
            }
        }

        return null;
    }

    private function isSameCoordinate(mixed $hintCoordinate, mixed $coordinate): bool
    {
        return is_numeric($hintCoordinate) && is_numeric($coordinate) &&
            abs((float)$hintCoordinate - (float)$coordinate) < self::COORDINATE_TOLERANCE;
    }
}
