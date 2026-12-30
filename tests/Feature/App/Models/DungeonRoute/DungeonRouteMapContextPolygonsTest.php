<?php

namespace Tests\Feature\App\Models\DungeonRoute;

use App\Logic\Structs\LatLng;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Floor\Floor;
use App\Models\Floor\FloorUnion;
use App\Models\Mapping\MappingVersion;
use App\Models\Polygon;
use App\Service\Coordinates\CoordinatesServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;

#[Group('DungeonRoute')]
#[Group('DungeonRouteMapContextPolygons')]
final class DungeonRouteMapContextPolygonsTest extends PublicTestCase
{
    use ProvidesDungeon;

    private const array VERTICES = [
        ['lat' => -100, 'lng' => 100],
        ['lat' => -100, 'lng' => 120],
        ['lat' => -120, 'lng' => 110],
    ];

    #[Test]
    public function mapContextPolygons_givenFacade_returnsThePolygonsOnTheFacadeFloor(): void
    {
        $route = null;

        try {
            // Arrange
            [$route, $floor, $facadeVertices, $facadeFloor] = $this->createRouteWithPolygonOnAFloorOfTheFacade();

            // Act
            $polygon = $route->mapContextPolygons(app(CoordinatesServiceInterface::class), true)->sole();

            // Assert
            $this->assertNotSame($floor->id, $facadeFloor->id);
            $this->assertSame($facadeFloor->id, $polygon->floor_id);
            $this->assertSame($facadeFloor->id, $polygon->floor->id);
            $this->assertEquals($facadeVertices, json_decode((string)$polygon->polyline?->vertices_json, true));
        } finally {
            $route?->delete();
        }
    }

    #[Test]
    public function mapContextPolygons_givenNoFacade_returnsThePolygonsAsStored(): void
    {
        $route = null;

        try {
            // Arrange
            [$route, $floor] = $this->createRouteWithPolygonOnAFloorOfTheFacade();

            // Act
            $polygon = $route->mapContextPolygons(app(CoordinatesServiceInterface::class), false)->sole();

            // Assert
            $this->assertSame($floor->id, $polygon->floor_id);
            $this->assertEquals(self::VERTICES, json_decode((string)$polygon->polyline?->vertices_json, true));
        } finally {
            $route?->delete();
        }
    }

    #[Test]
    public function mapContextPolygons_givenFacadeAndAPolygonWithoutPolyline_returnsAList(): void
    {
        $route = null;

        try {
            // Arrange - the one that is left out comes before the one that stays
            [$route, $floor] = $this->createRouteWithPolygonOnAFloorOfTheFacade();
            $route->polygons()->firstOrFail()->polyline?->delete();
            $polygon = Polygon::factory()->withPolyline(self::VERTICES)->create(['dungeon_route_id' => $route->id, 'floor_id' => $floor->id]);

            // Act
            $polygons = $route->mapContextPolygons(app(CoordinatesServiceInterface::class), true);

            // Assert - with a gap in its keys it would reach the map as an object, and the map would draw none
            $this->assertSame([0 => $polygon->id], $polygons->map(static fn(Polygon $polygon) => $polygon->id)->all());
        } finally {
            $route?->delete();
        }
    }

    /**
     * @return array{DungeonRoute, Floor, array<int, array<string, float>>, Floor} The route, the floor of its polygon, and the vertices and floor of that polygon on the facade
     */
    private function createRouteWithPolygonOnAFloorOfTheFacade(): array
    {
        $coordinatesService = app(CoordinatesServiceInterface::class);

        /** @var array{Floor, array<int, LatLng>} $resolved */
        [, $mappingVersion, $resolved] = $this->findDungeon(
            facadeEnabled: true,
            resolve: static function (Dungeon $dungeon, MappingVersion $mappingVersion) use ($coordinatesService): ?array {
                /** @var FloorUnion $floorUnion */
                foreach ($mappingVersion->floorUnions()->with('targetFloor')->get() as $floorUnion) {
                    $facadeLatLngs = array_map(static fn(array $vertex) => $coordinatesService->convertMapLocationToFacadeMapLocation(
                        $mappingVersion,
                        new LatLng($vertex['lat'], $vertex['lng'], $floorUnion->targetFloor),
                    ), self::VERTICES);

                    // A floor union can overlay its target floor 1:1, which leaves the coordinates as they are
                    if (abs($facadeLatLngs[0]->getLat() - self::VERTICES[0]['lat']) > 0.0001) {
                        return [$floorUnion->targetFloor, $facadeLatLngs];
                    }
                }

                return null;
            },
        );
        [$floor, $facadeLatLngs] = $resolved;

        $route = DungeonRoute::factory()->create([
            'dungeon_id'         => $mappingVersion->dungeon_id,
            'mapping_version_id' => $mappingVersion->id,
        ]);
        Polygon::factory()->withPolyline(self::VERTICES)->create(['dungeon_route_id' => $route->id, 'floor_id' => $floor->id]);

        $facadeFloor = $facadeLatLngs[0]->getFloor();
        $this->assertNotNull($facadeFloor);

        return [$route, $floor, array_map(static fn(LatLng $latLng) => $latLng->toArray(), $facadeLatLngs), $facadeFloor];
    }
}
