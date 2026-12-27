<?php

namespace Tests\Feature\App\Service\MDT;

use App\Logic\MDT\Conversion;
use App\Logic\Structs\LatLng;
use App\Models\Arrow;
use App\Models\Brushline;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemy;
use App\Models\Floor\Floor;
use App\Models\KillZone\KillZone;
use App\Models\MapIcon;
use App\Models\Mapping\MappingVersion;
use App\Models\MapText;
use App\Models\Path;
use App\Models\Polygon;
use App\Models\Polyline;
use App\Models\Spell\KnownSpell;
use App\Service\Coordinates\CoordinatesService;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\MDT\Import\ObjectImporter;
use App\Service\MDT\Models\ImportStringObjects;
use Closure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Tier\Tier;

/**
 * Exports what stands on one floor, at a place the facade shows inside the area of another floor.
 */
#[Group('UsesLua')]
#[Group('MDT')]
#[Group('FacadeFloorHint')]
#[Group(Tier::FULL)]
final class MDTFacadeFloorRoundTripTest extends MDTImportStringServiceTestBase
{
    /** @var int Further than any note is placed from the enemy it belongs to, in map units */
    private const int MARGIN = 7;

    #[Test]
    public function getDungeonRoute_givenMapIconInTheAreaOfAnotherFloor_returnsMapIconOnItsOwnFloor(): void
    {
        $dungeonRoute  = null;
        $importedRoute = null;

        try {
            // Arrange
            [$dungeonRoute, $latLng] = $this->createRouteWithMisleadingLocation();
            MapIcon::factory()->create([
                'dungeon_route_id' => $dungeonRoute->id,
                'floor_id'         => $latLng->getFloor()?->id,
                'lat'              => $latLng->getLat(),
                'lng'              => $latLng->getLng(),
                'comment'          => 'Wait here',
            ]);

            // Act
            $importedRoute = $this->importStringToDungeonRoute($this->exportDungeonRouteToString($dungeonRoute));

            // Assert
            $mapIcon = $importedRoute->mapIcons()->sole();
            $this->assertSame($latLng->getFloor()?->id, $mapIcon->floor_id);
            $this->assertIsAt($latLng, $mapIcon->lat, $mapIcon->lng);
        } finally {
            $importedRoute?->delete();
            $dungeonRoute?->delete();
        }
    }

    #[Test]
    public function getDungeonRoute_givenMapTextInTheAreaOfAnotherFloor_returnsMapTextOnItsOwnFloor(): void
    {
        $dungeonRoute  = null;
        $importedRoute = null;

        try {
            // Arrange
            [$dungeonRoute, $latLng] = $this->createRouteWithMisleadingLocation();
            MapText::factory()->create([
                'dungeon_route_id' => $dungeonRoute->id,
                'floor_id'         => $latLng->getFloor()?->id,
                'lat'              => $latLng->getLat(),
                'lng'              => $latLng->getLng(),
            ]);

            // Act
            $importedRoute = $this->importStringToDungeonRoute($this->exportDungeonRouteToString($dungeonRoute));

            // Assert
            $mapText = $importedRoute->mapTexts()->sole();
            $this->assertSame($latLng->getFloor()?->id, $mapText->floor_id);
            $this->assertIsAt($latLng, $mapText->lat, $mapText->lng);
        } finally {
            $importedRoute?->delete();
            $dungeonRoute?->delete();
        }
    }

    /**
     * @param class-string<Arrow|Brushline|Path|Polygon>    $modelClass
     * @param Closure(DungeonRoute): (Arrow|Brushline|Path) $getImported
     */
    #[Test]
    #[DataProvider('getDungeonRoute_givenLineInTheAreaOfAnotherFloor_dataProvider')]
    public function getDungeonRoute_givenLineInTheAreaOfAnotherFloor_returnsLineOnItsOwnFloor(string $modelClass, Closure $getImported, int $expectedVertexCount): void
    {
        $dungeonRoute  = null;
        $importedRoute = null;

        try {
            // Arrange
            [$dungeonRoute, $latLng] = $this->createRouteWithMisleadingLocation();
            $endLatLng               = new LatLng($latLng->getLat() - self::MARGIN, $latLng->getLng(), $latLng->getFloor());
            $line                    = $modelClass::create([
                'dungeon_route_id' => $dungeonRoute->id,
                'floor_id'         => $latLng->getFloor()?->id,
                'polyline_id'      => -1,
            ]);
            $line->update(['polyline_id' => Polyline::create([
                'model_id'      => $line->id,
                'model_class'   => $modelClass,
                'color'         => '#FF0000',
                'weight'        => 2,
                'vertices_json' => json_encode([$latLng->toArray(), $endLatLng->toArray()]),
            ])->id]);

            // Act
            $importedRoute = $this->importStringToDungeonRoute($this->exportDungeonRouteToString($dungeonRoute));

            // Assert
            $imported = $getImported($importedRoute);
            $vertices = json_decode((string)$imported->polyline?->vertices_json, true);
            $this->assertSame($latLng->getFloor()?->id, $imported->floor_id);
            $this->assertCount($expectedVertexCount, $vertices);
            $this->assertIsAt($latLng, $vertices[0]['lat'], $vertices[0]['lng']);
            $this->assertIsAt($endLatLng, $vertices[1]['lat'], $vertices[1]['lng']);
        } finally {
            $importedRoute?->delete();
            $dungeonRoute?->delete();
        }
    }

    /**
     * @return array<string, array{0: class-string<Arrow|Brushline|Path|Polygon>, 1: Closure(DungeonRoute): (Arrow|Brushline|Path), 2: int}>
     */
    public static function getDungeonRoute_givenLineInTheAreaOfAnotherFloor_dataProvider(): array
    {
        return [
            // Every line without an arrow head comes back as a brushline
            'path'      => [Path::class, static fn(DungeonRoute $dungeonRoute): Brushline => $dungeonRoute->brushLines()->sole(), 2],
            'brushline' => [Brushline::class, static fn(DungeonRoute $dungeonRoute): Brushline => $dungeonRoute->brushLines()->sole(), 2],
            'arrow'     => [Arrow::class, static fn(DungeonRoute $dungeonRoute): Arrow => $dungeonRoute->arrows()->sole(), 2],
            // A polygon comes back as its outline: back to where it started, with the corner between its two lines twice
            'polygon' => [Polygon::class, static fn(DungeonRoute $dungeonRoute): Brushline => $dungeonRoute->brushLines()->sole(), 4],
        ];
    }

    #[Test]
    public function parseObjects_givenPullNotesInTheAreaOfAnotherFloor_returnsThemOnThePull(): void
    {
        $dungeonRoute = null;
        $enemy        = null;

        try {
            // Arrange
            [$dungeonRoute, $latLng] = $this->createRouteWithMisleadingLocation();
            $mappingVersion          = $dungeonRoute->getMappingVersionOrFail();
            $enemy                   = $mappingVersion->enemies()->whereNotNull('npc_id')->firstOrFail()->replicate();
            $enemy->fill([
                'floor_id'      => $latLng->getFloor()?->id,
                'enemy_pack_id' => null,
                'mdt_id'        => 9999,
                'lat'           => $latLng->getLat(),
                'lng'           => $latLng->getLng(),
            ])->save();
            KillZone::factory()->withEnemies($enemy)->withSpells(KnownSpell::Bloodlust->value)->create([
                'dungeon_route_id' => $dungeonRoute->id,
                'index'            => 1,
                'description'      => 'Pull this last',
                'floor_id'         => null,
                'lat'              => null,
                'lng'              => null,
            ]);
            $objects = $this->decode($this->exportDungeonRouteToString($dungeonRoute))['objects'] ?? [];

            $importStringObjects = new ImportStringObjects(collect(), collect(), $dungeonRoute->dungeon, $mappingVersion, collect([
                1 => [
                    'index'           => 1,
                    'killZoneEnemies' => [['enemy' => $enemy]],
                    'spells'          => [],
                ],
            ]), $objects);

            // Act
            $result = app(ObjectImporter::class)->parseObjects($importStringObjects, true);

            // Assert
            $this->assertCount(2, $objects);
            $enemyMdtCoordinates = Conversion::convertLatLngToMDTCoordinate(
                app(CoordinatesServiceInterface::class)->convertMapLocationToFacadeMapLocation($mappingVersion, $latLng),
            );
            foreach ($objects as $object) {
                $this->assertNotEquals(
                    array_values($enemyMdtCoordinates),
                    [(float)$object['d'][1], (float)$object['d'][0]],
                    'A note goes next to the enemy, not on top of it',
                );
            }
            $killZoneAttributes = $result->getKillZoneAttributes()->get(1);
            $this->assertSame('Pull this last', $killZoneAttributes['description'] ?? null);
            $this->assertSame([['spell_id' => KnownSpell::Bloodlust->value]], $killZoneAttributes['spells']);
            $this->assertCount(0, $result->getMapIcons());
        } finally {
            $dungeonRoute?->delete();
            $enemy?->delete();
        }
    }

    /**
     * MDT coordinates are rounded to 0.1, which is up to a few map units on a floor the facade draws small.
     */
    private function assertIsAt(LatLng $expected, float $lat, float $lng): void
    {
        $this->assertEqualsWithDelta($expected->getLat(), $lat, 0.5);
        $this->assertEqualsWithDelta($expected->getLng(), $lng, 0.5);
    }

    /**
     * @return array{0: DungeonRoute, 1: LatLng} A route on a facade, and a location on a floor that it shows inside the
     *                                           area of another floor, as is everything within MARGIN of it.
     */
    private function createRouteWithMisleadingLocation(): array
    {
        [$dungeon, $mappingVersion, $latLng] = $this->findDungeon(
            facadeEnabled: true,
            minEnemies: 1,
            resolve: fn(Dungeon $dungeon, MappingVersion $mappingVersion): ?LatLng => Conversion::hasMDTDungeonName($dungeon->key)
                ? $this->findMisleadingLocation($mappingVersion)
                : null,
        );

        return [
            DungeonRoute::factory()->create([
                'dungeon_id'         => $dungeon->id,
                'mapping_version_id' => $mappingVersion->id,
            ]),
            $latLng,
        ];
    }

    private function findMisleadingLocation(MappingVersion $mappingVersion): ?LatLng
    {
        foreach ($mappingVersion->floorUnions()->whereRelation('floor', 'facade', true)->with('targetFloor')->get() as $floorUnion) {
            /** @var Floor $floor */
            $floor = $floorUnion->targetFloor;

            // Only a floor with a single floor union is shown on the facade outside of its area
            if ($mappingVersion->getFloorUnionsForFloor($floor)->count() !== 1) {
                continue;
            }

            for ($lat = CoordinatesService::MAP_MAX_LAT + self::MARGIN; $lat <= -self::MARGIN; $lat += self::MARGIN) {
                for ($lng = self::MARGIN; $lng <= CoordinatesService::MAP_MAX_LNG - self::MARGIN; $lng += self::MARGIN) {
                    $latLng = new LatLng($lat, $lng, $floor);

                    if ($this->isMisleading($mappingVersion, $latLng)) {
                        return $latLng;
                    }
                }
            }
        }

        return null;
    }

    private function isMisleading(MappingVersion $mappingVersion, LatLng $latLng): bool
    {
        $coordinatesService = app(CoordinatesServiceInterface::class);

        foreach ([[0, 0], [-1, 0], [1, 0], [0, -1], [0, 1]] as [$latDirection, $lngDirection]) {
            $floor = $coordinatesService->convertFacadeMapLocationToMapLocation(
                $mappingVersion,
                $coordinatesService->convertMapLocationToFacadeMapLocation($mappingVersion, new LatLng(
                    $latLng->getLat() + $latDirection * self::MARGIN,
                    $latLng->getLng() + $lngDirection * self::MARGIN,
                    $latLng->getFloor(),
                )),
            )->getFloor();

            if ($floor === null || $floor->facade || $floor->id === $latLng->getFloor()?->id) {
                return false;
            }
        }

        return true;
    }
}
