<?php

namespace App\Service\Coordinates;

use App\Logic\Structs\IngameXY;
use App\Logic\Structs\LatLng;
use App\Models\Floor\Floor;
use App\Models\Floor\FloorUnion;
use App\Models\Interfaces\ConvertsVerticesInterface;
use App\Models\Mapping\MappingVersion;
use App\Models\Polyline;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class CoordinatesService implements CoordinatesServiceInterface
{
    public const int MAP_MAX_LAT = -256;

    public const int MAP_MAX_LNG = 384;

    public const int MAP_SIZE = 256;

    public const float MAP_ASPECT_RATIO = 1.5;

    private const float POLYLINE_SPACING_EPSILON = 1e-6;

    /**
     * @see coordinatesservice.js
     */
    public function calculateIngameLocationForMapLocation(LatLng $latLng): IngameXY
    {
        $floor = $latLng->getFloor();

        if ($floor === null) {
            throw new InvalidArgumentException('No floor set for latlng!');
        } elseif ($floor->facade) {
            throw new InvalidArgumentException(
                sprintf('Unable to convert latlng %s that is on facade floor!', json_encode($latLng->toArrayWithFloor())),
            );
        }

        $ingameMapSizeX = $floor->ingame_max_x - $floor->ingame_min_x;
        $ingameMapSizeY = $floor->ingame_max_y - $floor->ingame_min_y;

        // Invert the lat/lngs
        $factorLat = ((self::MAP_MAX_LAT - $latLng->getLat()) / self::MAP_MAX_LAT);
        $factorLng = ((self::MAP_MAX_LNG - $latLng->getLng()) / self::MAP_MAX_LNG);

        return new IngameXY(
            ($ingameMapSizeX * $factorLng) + $floor->ingame_min_x,
            ($ingameMapSizeY * $factorLat) + $floor->ingame_min_y,
            $floor,
        );
    }

    public function calculateMapLocationForIngameLocation(IngameXY $ingameXY): LatLng
    {
        $targetFloor = $ingameXY->getFloor();

        if ($targetFloor === null) {
            throw new InvalidArgumentException('No floor set for ingame XY!');
        }

        $ingameMapSizeX  = $targetFloor->ingame_max_x - $targetFloor->ingame_min_x;
        $ingameMapSizeY  = $targetFloor->ingame_max_y - $targetFloor->ingame_min_y;
        $hasIngameBounds = (int)$ingameMapSizeX !== 0 && (int)$ingameMapSizeY !== 0;

        // Continent facades carry real world bounds, so they convert directly
        if ($targetFloor->facade && !$hasIngameBounds) {
            throw new InvalidArgumentException(
                sprintf('Unable to convert ingame XY %s that is on facade floor!', json_encode($ingameXY->toArrayWithFloor())),
            );
        }

        if (!$hasIngameBounds) {
            throw new InvalidArgumentException(
                sprintf('Floor %s (%d) does not have ingame coordinates set!', __($targetFloor->name, [], 'en_US'), $targetFloor->id),
            );
        }

        $factorX = (($targetFloor->ingame_min_x - $ingameXY->getX()) / $ingameMapSizeX);
        $factorY = (($targetFloor->ingame_min_y - $ingameXY->getY()) / $ingameMapSizeY);

        return new LatLng(
            (self::MAP_MAX_LAT * $factorY) + self::MAP_MAX_LAT,
            (self::MAP_MAX_LNG * $factorX) + self::MAP_MAX_LNG,
            $targetFloor,
        );
    }

    public function convertFacadeMapLocationToMapLocation(
        MappingVersion $mappingVersion,
        LatLng         $latLng,
        ?Floor         $forceFloor = null,
    ): LatLng {
        $sourceFloor = $latLng->getFloor();
        if ($sourceFloor === null) {
            throw new InvalidArgumentException('No floor set for latlng!');
        }

        $result = clone $latLng;
        // Nothing to do if facade is not enabled - the coordinates are the same always
        if (!$mappingVersion->facade_enabled) {
            return $result;
        }

        // Check if this floor has unions.
        // If it has unions, check if the lat/lng is inside the union floor area
        // If it is, we must use the target floor of the union instead to fetch the ingame_max_x etc.
        // Then, we must apply rotation to the MAP location (rotate it around union lat/lng) and do the conversion
        $floorUnion = $this->getFloorUnionForFacadeLatLng($mappingVersion, $latLng, $forceFloor);

        if ($floorUnion !== null) {
            $result->setFloor($floorUnion->target_floor_id === $forceFloor?->id ? $forceFloor : $floorUnion->targetFloor);

            // 1. Rotate the point according to the floor union's rotation
            $result->rotate($floorUnion->getLatLng(), $floorUnion->rotation);

            // Move the point according to the floor union's latlng + size
            // 2. Scale the point from the current floor map to the new floor map
            $result->scale(
                $floorUnion->getLatLng(),
                $floorUnion->size,
                self::getMapCenterLatLng($floorUnion->targetFloor),
                self::MAP_SIZE,
            );
        }

        return $result;
    }

    public function convertMapLocationToFacadeMapLocation(
        MappingVersion $mappingVersion,
        LatLng         $latLng,
        ?FloorUnion    $forceFloorUnion = null,
    ): LatLng {
        $sourceFloor = $latLng->getFloor();

        if ($sourceFloor === null) {
            throw new InvalidArgumentException('No floor set for latlng!');
        }

        // Check if this floor has unions.
        // If it has unions, check if the lat/lng is inside the union floor area
        // If it is, we must use the target floor of the union instead to fetch the ingame_max_x etc.
        // Then, we must apply rotation to the MAP location (rotate it around union lat/lng) and do the conversion
        /** @var FloorUnion|null $floorUnion */
        $floorUnion = $forceFloorUnion ?? $mappingVersion->getFloorUnionForLatLng($this, $latLng);

        // No floor unions mean we don't need to do anything - we're done
        if ($floorUnion === null) {
            return $latLng;
        }

        $result = clone $latLng;

        // Ok this lat lng is inside a floor union area - this means we must use it's attached floor union's target floor
        $result->setFloor($floorUnion->floor);

        // Move the enemy according to the floor union's latlng + size
        // 1. Scale the point from the current floor map to the new floor map
        $result->scale(
            self::getMapCenterLatLng($floorUnion->targetFloor),
            self::MAP_SIZE,
            $floorUnion->getLatLng(),
            $floorUnion->size,
        );

        // 2. Rotate the point according to the floor union's rotation
        $result->rotate($floorUnion->getLatLng(), $floorUnion->rotation * -1);

        return $result;
    }

    public function getFacadeScale(MappingVersion $mappingVersion, LatLng $latLng): float
    {
        if (!$mappingVersion->facade_enabled) {
            return 1.0;
        }

        $floorUnion = $mappingVersion->getFloorUnionForLatLng($this, $latLng);

        return $floorUnion === null ? 1.0 : $floorUnion->size / self::MAP_SIZE;
    }

    public function convertVerticesForFacade(
        MappingVersion                  $mappingVersion,
        ConvertsVerticesInterface&Model $hasVertices,
        Floor                           $floor,
    ): Floor {
        if (!$mappingVersion->facade_enabled) {
            return $floor;
        }

        $convertedLatLngs = collect();

        foreach ($hasVertices->getDecodedLatLngs($floor) as $latLng) {
            $convertedLatLngs->push($this->convertMapLocationToFacadeMapLocation(
                $mappingVersion,
                $latLng,
            ));
        }

        $newFloor = isset($convertedLatLngs[0]) ? $convertedLatLngs[0]->getFloor() : $floor;

        $hasVertices->setAttribute('vertices_json', json_encode($convertedLatLngs->map(static fn(
            LatLng $latLng,
        ) => $latLng->toArray())));

        return $newFloor;
    }

    public function distanceBetweenPoints(float $x1, float $x2, float $y1, float $y2): float
    {
        // Pythagoras theorem: a^2+b^2=c^2
        return sqrt(
            ($x1 - $x2) ** 2 +
            ($y1 - $y2) ** 2,
        );
    }

    /**
     * @return LatLng|null
     */
    public function intersection(LatLng $latLngA1, LatLng $latLngA2, LatLng $latLngB1, LatLng $latLngB2): ?LatLng
    {
        // Line AB represented as a1lng + b1lat = c1
        $a1 = $latLngA2->getLat() - $latLngA1->getLat();
        $b1 = $latLngA1->getLng() - $latLngA2->getLng();
        $c1 = $a1 * ($latLngA1->getLng()) + $b1 * ($latLngA1->getLat());

        // Line CD represented as a2lng + b2lat = c2
        $a2 = $latLngB2->getLat() - $latLngB1->getLat();
        $b2 = $latLngB1->getLng() - $latLngB2->getLng();
        $c2 = $a2 * ($latLngB1->getLng()) + $b2 * ($latLngB1->getLat());

        $determinant = $a1 * $b2 - $a2 * $b1;

        if ($determinant == 0) {
            // The lines are parallel and will never intersect
            return null;
        } else {
            $lng = ($b2 * $c1 - $b1 * $c2) / $determinant;
            $lat = ($a1 * $c2 - $a2 * $c1) / $determinant;

            $l1Length = $this->distanceBetweenPoints($latLngA1->getLng(), $latLngA2->getLng(), $latLngA1->getLat(), $latLngA2->getLat());
            // If the distance to the found point is greater than the length of EITHER of the lines, it's not a correct intersection!
            // This means that the intersection occurred in the extended line past the points of $p1 and $p2. We don't want them.
            if ($l1Length < $this->distanceBetweenPoints($latLngA1->getLng(), $lng, $latLngA1->getLat(), $lat) ||
                $l1Length < $this->distanceBetweenPoints($latLngA2->getLng(), $lng, $latLngA2->getLat(), $lat)
            ) {
                return null;
            }

            $l2Length = $this->distanceBetweenPoints($latLngB1->getLng(), $latLngB2->getLng(), $latLngB1->getLat(), $latLngB2->getLat());
            if ($l2Length < $this->distanceBetweenPoints($latLngB1->getLng(), $lng, $latLngB1->getLat(), $lat) ||
                $l2Length < $this->distanceBetweenPoints($latLngB2->getLng(), $lng, $latLngB2->getLat(), $lat)
            ) {
                return null;
            }

            return LatLng::fromArray([
                'lat' => $lat,
                'lng' => $lng,
            ]);
        }
    }

    public function distance(LatLng $latLngA, LatLng $latLngB): float
    {
        return $this->distanceBetweenPoints($latLngA->getLng(), $latLngB->getLng(), $latLngA->getLat(), $latLngB->getLat());
    }

    public function distanceIngameXY(IngameXY $ingameXYA, IngameXY $ingameXYB): float
    {
        return $this->distanceBetweenPoints($ingameXYA->getX(), $ingameXYB->getX(), $ingameXYA->getY(), $ingameXYB->getY());
    }

    /**
     * @return list<IngameXY>
     */
    public function calculateIngameLocationsForPolyline(Polyline $polyline, Floor $floor, ?float $maxSpacing = null): array
    {
        if ($maxSpacing !== null && $maxSpacing <= 0) {
            throw new InvalidArgumentException(sprintf('Max spacing must be positive, got %s', $maxSpacing));
        }

        $result   = [];
        $previous = null;
        foreach ($polyline->getDecodedLatLngs($floor) as $latLng) {
            $vertex = $this->calculateIngameLocationForMapLocation($latLng);

            if ($previous !== null && $maxSpacing !== null) {
                // The lat/lng round trip leaves a segment of exactly N * $maxSpacing a hair longer than that
                $steps = (int)ceil(($this->distanceIngameXY($previous, $vertex) / $maxSpacing) - self::POLYLINE_SPACING_EPSILON);
                for ($step = 1; $step < $steps; $step++) {
                    $result[] = new IngameXY(
                        $previous->getX() + ($vertex->getX() - $previous->getX()) * $step / $steps,
                        $previous->getY() + ($vertex->getY() - $previous->getY()) * $step / $steps,
                        $floor,
                    );
                }
            }

            $result[] = $vertex;
            $previous = $vertex;
        }

        return $result;
    }

    /**
     * @param list<IngameXY> $path
     */
    public function distanceIngameXYToPath(IngameXY $ingameXY, array $path): ?float
    {
        $closestDistance = null;
        $previous        = null;
        foreach ($path as $vertex) {
            $start = $previous ?? $vertex;

            $segmentX      = $vertex->getX() - $start->getX();
            $segmentY      = $vertex->getY() - $start->getY();
            $segmentLength = ($segmentX * $segmentX) + ($segmentY * $segmentY);

            $fraction = $segmentLength === 0.0 ? 0.0 : max(0.0, min(
                1.0,
                ((($ingameXY->getX() - $start->getX()) * $segmentX) + (($ingameXY->getY() - $start->getY()) * $segmentY)) / $segmentLength,
            ));

            $distance = $this->distanceBetweenPoints(
                $start->getX() + ($segmentX * $fraction),
                $ingameXY->getX(),
                $start->getY() + ($segmentY * $fraction),
                $ingameXY->getY(),
            );

            if ($closestDistance === null || $distance < $closestDistance) {
                $closestDistance = $distance;
            }

            $previous = $vertex;
        }

        return $closestDistance;
    }

    /**
     * @param array<int, array{lat: float, lng: float}> $polygon
     */
    public function polygonContainsPoint(LatLng $latLng, array $polygon): bool
    {
        return $this->polygonContainsXY(
            $latLng->getLng(),
            $latLng->getLat(),
            array_map(static fn(array $vertex): array => ['x' => $vertex['lng'], 'y' => $vertex['lat']], $polygon),
        );
    }

    public function calculateGridLocationForIngameLocation(IngameXY $ingameXY, int $gridSizeX, int $gridSizeY): IngameXY
    {
        $floor = $ingameXY->getFloor();

        if ($floor === null) {
            throw new InvalidArgumentException('No floor set for ingameXY!');
        }

        $width  = $floor->ingame_max_x - $floor->ingame_min_x;
        $height = $floor->ingame_max_y - $floor->ingame_min_y;
        $stepX  = $width / $gridSizeX;
        $stepY  = $height / $gridSizeY;

        $gx = (int)((($ingameXY->getX() - $floor->ingame_min_x) / $width) * $gridSizeX);
        $gy = (int)((($ingameXY->getY() - $floor->ingame_min_y) / $height) * $gridSizeY);

        return new IngameXY(
            ($gx * $stepX) + $floor->ingame_min_x,
            ($gy * $stepY) + $floor->ingame_min_y,
            $floor,
        );
    }

    /**
     * A forced floor wins from every area, also from one of another floor that contains the point. When the forced
     * floor has several floor unions, the one whose area contains the point is preferred.
     */
    private function getFloorUnionForFacadeLatLng(MappingVersion $mappingVersion, LatLng $latLng, ?Floor $forceFloor): ?FloorUnion
    {
        $floorUnions = $mappingVersion->getFloorUnionsOnFloor((int)$latLng->getFloor()?->id);

        if ($forceFloor !== null) {
            $forcedFloorUnions = $floorUnions->where('target_floor_id', $forceFloor->id);

            if ($forcedFloorUnions->isNotEmpty()) {
                return $this->findFloorUnionContainingPoint($forcedFloorUnions, $latLng) ?? $forcedFloorUnions->first();
            }
        }

        return $this->findFloorUnionContainingPoint($floorUnions, $latLng);
    }

    /**
     * @param EloquentCollection<int, FloorUnion> $floorUnions
     */
    private function findFloorUnionContainingPoint(EloquentCollection $floorUnions, LatLng $latLng): ?FloorUnion
    {
        foreach ($floorUnions as $floorUnion) {
            foreach ($floorUnion->floorUnionAreas as $floorUnionArea) {
                if ($floorUnionArea->containsPoint($this, $latLng)) {
                    return $floorUnion;
                }
            }
        }

        return null;
    }

    /**
     * Even-odd ray cast against the polygon, which is closed here when it is not already.
     *
     * @param array<int, array{x: float, y: float}> $polygon
     */
    private function polygonContainsXY(float $x, float $y, array $polygon): bool
    {
        if ($polygon[0] != $polygon[count($polygon) - 1]) {
            $polygon[] = $polygon[0];
        }

        $j        = 0;
        $oddNodes = false;
        $n        = count($polygon);
        for ($i = 0; $i < $n; $i++) {
            $j++;
            if ($j == $n) {
                $j = 0;
            }

            if ((($polygon[$i]['x'] < $x) && ($polygon[$j]['x'] >= $x)) || (($polygon[$j]['x'] < $x) && ($polygon[$i]['x'] >= $x))) {
                if ($polygon[$i]['y'] + ($x - $polygon[$i]['x']) / ($polygon[$j]['x'] - $polygon[$i]['x']) * ($polygon[$j]['y'] -
                        $polygon[$i]['y']) < $y) {
                    $oddNodes = !$oddNodes;
                }
            }
        }

        return $oddNodes;
    }

    public static function getMapCenterLatLng(?Floor $floor = null): LatLng
    {
        return new LatLng(
            self::MAP_MAX_LAT / 2,
            self::MAP_MAX_LNG / 2,
            $floor,
        );
    }
}
