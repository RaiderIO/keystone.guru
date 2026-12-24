<?php

namespace Tests\Feature\App\Models\DungeonRoute;

use App\Logic\Structs\LatLng;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\MapIcon;
use App\Service\Coordinates\CoordinatesServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('DungeonRoute')]
#[Group('DungeonRouteMapContextMapIcons')]
#[Group(Tier::FULL)]
final class DungeonRouteMapContextMapIconsTest extends PublicTestCase
{
    #[Test]
    public function mapContextMapIcons_givenFacadeEnabledMappingVersion_returnsConvertedMapIcons(): void
    {
        $route   = null;
        $mapIcon = null;

        try {
            // Arrange
            $route = DungeonRoute::factory()->create();
            $this->assertNotNull($route->mappingVersion);
            $route->mappingVersion->facade_enabled = true;
            $floor                                 = $route->dungeon->floors->firstOrFail();
            $mapIcon                               = $this->createMapIcon($route, $floor->id);

            $coordinatesService = $this->createStubPublic(CoordinatesServiceInterface::class);
            $coordinatesService->method('convertMapLocationToFacadeMapLocation')
                ->willReturn(new LatLng(-50.0, 50.0, $floor));

            // Act
            $mapIcons = $route->mapContextMapIcons($coordinatesService, true);

            // Assert
            $this->assertCount(1, $mapIcons);
            $this->assertEquals(-50.0, $mapIcons->firstOrFail()->lat);
            $this->assertEquals(50.0, $mapIcons->firstOrFail()->lng);
        } finally {
            $mapIcon?->delete();
            $route?->delete();
        }
    }

    #[Test]
    public function mapContextMapIcons_givenFacadeDisabledMappingVersion_returnsUnconvertedMapIcons(): void
    {
        $route   = null;
        $mapIcon = null;

        try {
            // Arrange
            $route = DungeonRoute::factory()->create();
            $this->assertNotNull($route->mappingVersion);
            $route->mappingVersion->facade_enabled = false;
            $floor                                 = $route->dungeon->floors->firstOrFail();
            $mapIcon                               = $this->createMapIcon($route, $floor->id);

            $coordinatesService = $this->createStubPublic(CoordinatesServiceInterface::class);
            $coordinatesService->method('convertMapLocationToFacadeMapLocation')
                ->willReturn(new LatLng(-50.0, 50.0, $floor));

            // Act
            $mapIcons = $route->mapContextMapIcons($coordinatesService, true);

            // Assert
            $this->assertCount(1, $mapIcons);
            $this->assertEquals(-100.0, $mapIcons->firstOrFail()->lat);
            $this->assertEquals(100.0, $mapIcons->firstOrFail()->lng);
            $this->assertSame($floor->id, $mapIcons->firstOrFail()->floor_id);
        } finally {
            $mapIcon?->delete();
            $route?->delete();
        }
    }

    private function createMapIcon(DungeonRoute $route, int $floorId): MapIcon
    {
        return MapIcon::factory()->create([
            'dungeon_route_id' => $route->id,
            'floor_id'         => $floorId,
            'lat'              => -100.0,
            'lng'              => 100.0,
        ]);
    }
}
