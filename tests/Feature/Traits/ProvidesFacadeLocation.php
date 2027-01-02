<?php

namespace Tests\Feature\Traits;

use App\Logic\Structs\LatLng;
use App\Models\Floor\Floor;
use App\Models\Floor\FloorUnion;
use App\Models\Floor\FloorUnionArea;
use App\Models\Mapping\MappingVersion;
use App\Service\Coordinates\CoordinatesServiceInterface;
use Closure;
use Illuminate\Support\Collection;

trait ProvidesFacadeLocation
{
    use ProvidesDungeon;

    /**
     * Finds a seeded facade mapping version together with a facade lat/lng that genuinely converts
     * onto another floor at other coordinates. A facade point outside every floor union area converts
     * to itself, which would make a test assert nothing.
     *
     * @param  int|null                                                $precision Decimals to round the facade location to before it is checked
     * @param  (Closure(MappingVersion, LatLng): bool)|null            $accept    Further requirement the facade location must meet
     * @return array{0: MappingVersion, 1: Floor, 2: LatLng, 3: Floor}
     */
    protected function findConvertibleFacadeLocation(?int $precision = null, ?Closure $accept = null): array
    {
        /** @var CoordinatesServiceInterface $coordinatesService */
        $coordinatesService = app(CoordinatesServiceInterface::class);

        return $this->findDungeon(
            facadeEnabled: true,
            resolve:       static function ($dungeon, MappingVersion $mappingVersion) use ($coordinatesService, $precision, $accept) {
                $mappingVersion->load(['floorUnions.floor', 'floorUnions.floorUnionAreas']);

                /** @var FloorUnion $floorUnion */
                foreach ($mappingVersion->floorUnions as $floorUnion) {
                    /** @var FloorUnionArea $floorUnionArea */
                    foreach ($floorUnion->floorUnionAreas as $floorUnionArea) {
                        /** @var Collection<int, LatLng> $vertices */
                        $vertices = $floorUnionArea->getDecodedLatLngs();

                        if ($vertices->isEmpty()) {
                            continue;
                        }

                        // The centroid of the area is the point most likely to sit inside it
                        $facadeLatLng = new LatLng(
                            (float)$vertices->avg(static fn(LatLng $latLng) => $latLng->getLat()),
                            (float)$vertices->avg(static fn(LatLng $latLng) => $latLng->getLng()),
                            $floorUnion->floor,
                        );

                        if ($precision !== null) {
                            $facadeLatLng = new LatLng($facadeLatLng->getLat($precision), $facadeLatLng->getLng($precision), $floorUnion->floor);
                        }

                        $converted = $coordinatesService->convertFacadeMapLocationToMapLocation($mappingVersion, $facadeLatLng);

                        // A floor union can overlay its target floor 1:1 (Darkflame Cleft), changing the floor but not the coordinates
                        if ($converted->getFloor()?->id !== $floorUnion->floor_id
                            && abs($converted->getLat() - $facadeLatLng->getLat()) > 0.0001
                            && ($accept === null || $accept($mappingVersion, $facadeLatLng))) {
                            return [$mappingVersion, $floorUnion->floor, $facadeLatLng, $converted->getFloor()];
                        }
                    }
                }

                return null;
            },
        )[2];
    }
}
