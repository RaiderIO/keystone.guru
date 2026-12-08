<?php

namespace App\Models\Traits;

use App\Logic\Structs\LatLng;
use App\Models\Floor\Floor;
use App\Models\Mapping\MapFacadeStyle;
use App\Service\Coordinates\CoordinatesServiceInterface;
use LogicException;

/**
 * @property float|null $lat
 * @property float|null $lng
 * @property Floor|null $floor
 */
trait HasLatLng
{
    public function hasValidLatLng(): bool
    {
        return $this->lat !== null && $this->lng !== null && $this->floor !== null;
    }

    public function getLatLng(): LatLng
    {
        return self::createLatLng($this->lat, $this->lng, $this->floor);
    }

    public function setLatLng(LatLng $latLng): self
    {
        $this->lat = $latLng->getLat();
        $this->lng = $latLng->getLng();
        $this->setAttribute('floor_id', $latLng->getFloor()?->id);

        return $this;
    }

    /** @return array<string, array<string, mixed>> */
    public function getCoordinatesData(CoordinatesServiceInterface $coordinatesService): array
    {
        if (!$this->hasValidLatLng()) {
            return [];
        }

        $splitFloorsLatLng = $this->getLatLng();

        // If we for some reason currently have facade floor assigned to this map icon (shouldn't happen, but just in case)
        // then we flip the coordinates
        if ($splitFloorsLatLng->getFloor()?->facade) {
            $facadeLatLng      = $splitFloorsLatLng;
            $splitFloorsLatLng = $coordinatesService->convertFacadeMapLocationToMapLocation(
                // Use the direct mapping version, otherwise proxy through dungeonRoute, finally as a fallback use the dungeon's current mapping version
                $this->mappingVersion ?? $this->dungeonRoute->mappingVersion ?? self::requireFloor($this->floor)->dungeon->getCurrentMappingVersionOrFail(),
                $facadeLatLng,
            );
        } else {
            $facadeLatLng = $coordinatesService->convertMapLocationToFacadeMapLocation(
                // Use the direct mapping version, otherwise proxy through dungeonRoute, finally as a fallback use the dungeon's current mapping version
                $this->mappingVersion ?? $this->dungeonRoute->mappingVersion ?? self::requireFloor($this->floor)->dungeon->getCurrentMappingVersionOrFail(),
                $splitFloorsLatLng,
            );
        }

        return [
            'coordinates' => [
                MapFacadeStyle::SplitFloors->value => $splitFloorsLatLng->toArrayWithFloor(),
                MapFacadeStyle::Facade->value      => $facadeLatLng->toArrayWithFloor(),
            ],
        ];
    }

    private static function createLatLng(?float $lat, ?float $lng, ?Floor $floor): LatLng
    {
        if ($lat === null || $lng === null) {
            throw new LogicException('The model has no location');
        }

        return new LatLng($lat, $lng, $floor);
    }

    private static function requireFloor(?Floor $floor): Floor
    {
        return $floor ?? throw new LogicException('The model has no floor');
    }
}
