<?php

namespace Tests\Feature\App\Service\KillZonePath;

use App\Logic\Structs\IngameXY;
use App\Logic\Structs\LatLng;
use App\Logic\Structs\PathStep;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonTransport;
use App\Models\Faction;
use App\Models\Floor\Floor;
use App\Models\KillZone\KillZone;
use App\Models\Mapping\MapObjectFaction;
use App\Models\Mapping\MappingVersion;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\KillZonePath\KillZonePathServiceInterface;
use Database\Factories\FloorFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Throwable;

#[Group('KillZonePath')]
final class KillZonePathServiceTransportTest extends PublicTestCase
{
    use CreatesDungeon;

    private Floor $floor;

    private MappingVersion $mappingVersion;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'broadcasting.default'                                       => 'null',
            'keystoneguru.character.default_movement_speed_yards_second' => 7,
            'keystoneguru.character.mounted_movement_speed_yards_second' => 14,
        ]);

        $dungeon = $this->createDungeon();
        /** @var Floor $floor */
        $floor                = $dungeon->floors()->firstOrFail();
        $this->floor          = $floor;
        $this->mappingVersion = $dungeon->mappingVersions()->firstOrFail();
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            DungeonTransport::query()->where('mapping_version_id', $this->mappingVersion->id)->delete();
        } finally {
            parent::tearDown();
        }
    }

    /**
     * Walking 300 yards straight takes 300 yards; walking to the transport, riding it at twice the walking speed and
     * walking to the pull takes 2 * $offsetYards + 150, so the transport is the way while $offsetYards is under 75.
     */
    #[Test]
    #[DataProvider('transportOffsetProvider')]
    public function findPathsToKillZones_givenTwoWayTransportPair_takesTheTransportOnlyWhenRidingItIsQuicker(
        float $offsetYards,
        bool  $expectTransport,
    ): void {
        // Arrange
        $dungeonRoute = $this->createDungeonRoute();

        try {
            $this->createTransportPair($this->floor, 0, $offsetYards, $this->floor, 300, $offsetYards);
            $this->createKillZone($dungeonRoute, $this->floor, 0, 0, 1);
            $killZone = $this->createKillZone($dungeonRoute, $this->floor, 300, 0, 2);

            // Act
            $result = app(KillZonePathServiceInterface::class)->findPathsToKillZones($dungeonRoute);

            // Assert
            $this->assertSame(
                $expectTransport ? [false, false, true, false] : [false, false],
                $this->getArrivedByTransport($result[$killZone->id]),
            );
        } finally {
            $dungeonRoute->delete();
        }
    }

    /**
     * @return array<string, array{float, bool}>
     */
    public static function transportOffsetProvider(): array
    {
        return [
            'transport 60 yards off the line: 270 yards' => [60, true],
            'transport 90 yards off the line: 330 yards' => [90, false],
        ];
    }

    #[Test]
    public function findPathsToKillZones_givenOneWayTransport_takesItInItsDirectionOnly(): void
    {
        // Arrange - the transport only goes from the far side back to the start
        $dungeonRoute = $this->createDungeonRoute();

        try {
            $start = $this->createTransport($this->floor, 0, 10);
            $this->createTransport($this->floor, 300, 10, $start->id);
            $this->createKillZone($dungeonRoute, $this->floor, 0, 0, 1);
            $farKillZone  = $this->createKillZone($dungeonRoute, $this->floor, 300, 0, 2);
            $backKillZone = $this->createKillZone($dungeonRoute, $this->floor, 0, 20, 3);

            // Act
            $result = app(KillZonePathServiceInterface::class)->findPathsToKillZones($dungeonRoute);

            // Assert
            $this->assertSame([false, false], $this->getArrivedByTransport($result[$farKillZone->id]));
            $this->assertSame([false, false, true, false], $this->getArrivedByTransport($result[$backKillZone->id]));
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function findPathsToKillZones_givenTransportBetweenFloors_returnsPathAcrossFloors(): void
    {
        // Arrange - no floor switch connects the floors, only the transport
        $otherFloor   = $this->createOtherFloor();
        $dungeonRoute = $this->createDungeonRoute();

        try {
            $this->createTransportPair($this->floor, 0, 10, $otherFloor, 0, 10);
            $this->createKillZone($dungeonRoute, $this->floor, 0, 0, 1);
            $killZone = $this->createKillZone($dungeonRoute, $otherFloor, 0, 0, 2);

            // Act
            $result = app(KillZonePathServiceInterface::class)->findPathsToKillZones($dungeonRoute);

            // Assert
            $this->assertSame([false, false, true, false], $this->getArrivedByTransport($result[$killZone->id]));
            $this->assertNotNull($result[$killZone->id][2]->latLng->getFloor());
            $this->assertSame($otherFloor->id, $result[$killZone->id][2]->latLng->getFloor()->id);
        } finally {
            $dungeonRoute->delete();
        }
    }

    /**
     * @param string           $routeFaction     The key of the route's faction
     * @param MapObjectFaction $transportFaction The faction of both ends of the transport
     */
    #[Test]
    #[DataProvider('factionProvider')]
    public function findPathsToKillZones_givenTransportFaction_takesOnlyTransportsTheRouteFactionCanUse(
        string           $routeFaction,
        MapObjectFaction $transportFaction,
        bool             $expectTransport,
    ): void {
        // Arrange
        $dungeonRoute = $this->createDungeonRoute($routeFaction);

        try {
            $this->createTransportPair($this->floor, 0, 10, $this->floor, 300, 10, $transportFaction);
            $this->createKillZone($dungeonRoute, $this->floor, 0, 0, 1);
            $killZone = $this->createKillZone($dungeonRoute, $this->floor, 300, 0, 2);

            // Act
            $result = app(KillZonePathServiceInterface::class)->findPathsToKillZones($dungeonRoute);

            // Assert
            $this->assertSame(
                $expectTransport ? [false, false, true, false] : [false, false],
                $this->getArrivedByTransport($result[$killZone->id]),
            );
        } finally {
            $dungeonRoute->delete();
        }
    }

    /**
     * @return array<string, array{string, MapObjectFaction, bool}>
     */
    public static function factionProvider(): array
    {
        return [
            'horde route, alliance transport'       => [Faction::FACTION_HORDE, MapObjectFaction::Alliance, false],
            'horde route, horde transport'          => [Faction::FACTION_HORDE, MapObjectFaction::Horde, true],
            'horde route, any faction transport'    => [Faction::FACTION_HORDE, MapObjectFaction::Any, true],
            'unspecified route, alliance transport' => [Faction::FACTION_UNSPECIFIED, MapObjectFaction::Alliance, true],
        ];
    }

    #[Test]
    public function findPathsToKillZones_givenCrossDungeonTransport_doesNotTakeIt(): void
    {
        // Arrange
        $dungeonRoute = $this->createDungeonRoute();

        try {
            [$transport] = $this->createTransportPair($this->floor, 0, 10, $this->floor, 300, 10);
            $transport->update(['target_dungeon_id' => $this->createDungeon()->id, 'link_key' => 'test']);
            $this->createKillZone($dungeonRoute, $this->floor, 0, 0, 1);
            $killZone = $this->createKillZone($dungeonRoute, $this->floor, 300, 0, 2);

            // Act
            $result = app(KillZonePathServiceInterface::class)->findPathsToKillZones($dungeonRoute);

            // Assert
            $this->assertSame([false, false], $this->getArrivedByTransport($result[$killZone->id]));
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function findPathsToKillZones_givenTransportOnFacadeFloor_leavesItOutInsteadOfThrowing(): void
    {
        // Arrange
        $facadeFloor  = $this->createOtherFloor(['facade' => true]);
        $dungeonRoute = $this->createDungeonRoute();

        try {
            $facadeTransport = $this->createTransport($facadeFloor, 0, 10);
            $transport       = $this->createTransport($this->floor, 300, 10, $facadeTransport->id);
            $facadeTransport->update(['linked_dungeon_transport_id' => $transport->id]);
            $this->createKillZone($dungeonRoute, $this->floor, 0, 0, 1);
            $killZone = $this->createKillZone($dungeonRoute, $this->floor, 300, 0, 2);

            // Act
            try {
                $result = app(KillZonePathServiceInterface::class)->findPathsToKillZones($dungeonRoute);
            } catch (Throwable $throwable) {
                $this->fail(sprintf('A transport on the facade floor took part in the path: %s', $throwable->getMessage()));
            }

            // Assert
            $this->assertSame([false, false], $this->getArrivedByTransport($result[$killZone->id]));
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function calculateForRoute_givenTransportWithoutPath_returnsStraightRideBetweenWalkedSegments(): void
    {
        // Arrange
        $dungeonRoute = $this->createDungeonRoute();

        try {
            $this->createTransportPair($this->floor, 0, 10, $this->floor, 300, 10);
            $from = $this->createKillZone($dungeonRoute, $this->floor, 0, 0, 1);
            $to   = $this->createKillZone($dungeonRoute, $this->floor, 300, 0, 2);

            // Act
            $result = app(KillZonePathServiceInterface::class)->calculateForRoute($dungeonRoute, false, false);

            // Assert - a walk to the transport, the ride, and a walk on from where it arrives
            $this->assertSame([false, true, false], array_column($result, 'transport'));
            $this->assertSame(array_fill(0, 3, $from->id), array_column($result, 'from_kill_zone_id'));
            $this->assertSame(array_fill(0, 3, $to->id), array_column($result, 'to_kill_zone_id'));
            $this->assertCount(2, $result[0]['points']);
            $this->assertCount(2, $result[2]['points']);
            $this->assertLatLngs([[0, 10]], [$result[0]['points'][1]]);
            $this->assertLatLngs([[300, 10]], [$result[2]['points'][0]]);
            $this->assertLatLngs([[0, 10], [300, 10]], $result[1]['points']);
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function calculateForRoute_givenTransportWithPath_returnsRideAlongThePath(): void
    {
        // Arrange
        $dungeonRoute = $this->createDungeonRoute();

        try {
            [$transport] = $this->createTransportPair($this->floor, 0, 10, $this->floor, 300, 10);
            $this->setPath($transport, [[100, 50], [200, 50]]);
            $this->createKillZone($dungeonRoute, $this->floor, 0, 0, 1);
            $this->createKillZone($dungeonRoute, $this->floor, 300, 0, 2);

            // Act
            $result = app(KillZonePathServiceInterface::class)->calculateForRoute($dungeonRoute, false, false);

            // Assert
            $this->assertCount(3, $result);
            $this->assertTrue($result[1]['transport']);
            $this->assertLatLngs([[0, 10], [100, 50], [200, 50], [300, 10]], $result[1]['points']);
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function calculateForRoute_givenPathHeldByArrivingEndOfTwoWayPair_returnsRideAlongThePathReversed(): void
    {
        // Arrange - the arriving end holds the pair's path, running away from itself
        $dungeonRoute = $this->createDungeonRoute();

        try {
            [, $otherTransport] = $this->createTransportPair($this->floor, 0, 10, $this->floor, 300, 10);
            $this->setPath($otherTransport, [[200, 50], [100, 50]]);
            $this->createKillZone($dungeonRoute, $this->floor, 0, 0, 1);
            $this->createKillZone($dungeonRoute, $this->floor, 300, 0, 2);

            // Act
            $result = app(KillZonePathServiceInterface::class)->calculateForRoute($dungeonRoute, false, false);

            // Assert
            $this->assertCount(3, $result);
            $this->assertTrue($result[1]['transport']);
            $this->assertLatLngs([[0, 10], [100, 50], [200, 50], [300, 10]], $result[1]['points']);
        } finally {
            $dungeonRoute->delete();
        }
    }

    /**
     * @param list<array{float|int, float|int}> $yardPoints the points, as yards east and north of the floor's centre
     */
    private function setPath(DungeonTransport $transport, array $yardPoints): void
    {
        $pathVertices = array_map(function (array $yardPoint): array {
            $latLng = $this->latLngAt($this->floor, $yardPoint[0], $yardPoint[1]);

            return ['lat' => $latLng->getLat(), 'lng' => $latLng->getLng(), 'floor_id' => $this->floor->id];
        }, $yardPoints);

        $transport->update(['path_vertices_json' => json_encode($pathVertices)]);
    }

    /**
     * @param list<array{float|int, float|int}> $expectedYardPoints yards east and north of the floor's centre
     */
    private function assertLatLngs(array $expectedYardPoints, mixed $actual): void
    {
        $this->assertIsArray($actual);
        $this->assertCount(count($expectedYardPoints), $actual);
        foreach ($expectedYardPoints as $index => $expectedYardPoint) {
            $expected = $this->latLngAt($this->floor, $expectedYardPoint[0], $expectedYardPoint[1]);
            $this->assertEqualsWithDelta($expected->getLat(), $actual[$index]['lat'], 0.0001, sprintf('lat of point %d', $index));
            $this->assertEqualsWithDelta($expected->getLng(), $actual[$index]['lng'], 0.0001, sprintf('lng of point %d', $index));
            $this->assertSame($this->floor->id, $actual[$index]['floor_id']);
        }
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createOtherFloor(array $attributes = []): Floor
    {
        return FloorFactory::new()->createOne(array_merge([
            'dungeon_id'   => $this->floor->dungeon_id,
            'index'        => 2,
            'name'         => 'Test Floor 2',
            'default'      => false,
            'ingame_min_x' => $this->floor->ingame_min_x,
            'ingame_max_x' => $this->floor->ingame_max_x,
            'ingame_min_y' => $this->floor->ingame_min_y,
            'ingame_max_y' => $this->floor->ingame_max_y,
        ], $attributes));
    }

    private function createDungeonRoute(string $factionKey = Faction::FACTION_UNSPECIFIED): DungeonRoute
    {
        return DungeonRoute::factory()->create([
            'dungeon_id'         => $this->floor->dungeon_id,
            'mapping_version_id' => $this->mappingVersion->id,
            'faction_id'         => Faction::ALL[$factionKey],
        ]);
    }

    private function createKillZone(DungeonRoute $dungeonRoute, Floor $floor, float $xYards, float $yYards, int $index): KillZone
    {
        $latLng = $this->latLngAt($floor, $xYards, $yYards);

        return KillZone::factory()->create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $floor->id,
            'lat'              => $latLng->getLat(),
            'lng'              => $latLng->getLng(),
            'index'            => $index,
        ]);
    }

    /**
     * @return array{DungeonTransport, DungeonTransport}
     */
    private function createTransportPair(
        Floor            $floor,
        float            $xYards,
        float            $yYards,
        Floor            $otherFloor,
        float            $otherXYards,
        float            $otherYYards,
        MapObjectFaction $faction = MapObjectFaction::Any,
    ): array {
        $transport      = $this->createTransport($floor, $xYards, $yYards, null, $faction);
        $otherTransport = $this->createTransport($otherFloor, $otherXYards, $otherYYards, $transport->id, $faction);
        $transport->update(['linked_dungeon_transport_id' => $otherTransport->id]);

        return [$transport, $otherTransport];
    }

    private function createTransport(
        Floor            $floor,
        float            $xYards,
        float            $yYards,
        ?int             $linkedDungeonTransportId = null,
        MapObjectFaction $faction = MapObjectFaction::Any,
    ): DungeonTransport {
        // A facade floor has no in-game coordinates of its own, so place its end where it would be on the zone floor
        $latLng = $this->latLngAt($floor->facade ? $this->floor : $floor, $xYards, $yYards);

        return DungeonTransport::factory()->create([
            'mapping_version_id'          => $this->mappingVersion->id,
            'floor_id'                    => $floor->id,
            'linked_dungeon_transport_id' => $linkedDungeonTransportId,
            'faction'                     => $faction,
            'lat'                         => $latLng->getLat(),
            'lng'                         => $latLng->getLng(),
        ]);
    }

    /**
     * @return LatLng The point $xYards east and $yYards north of the floor's centre
     */
    private function latLngAt(Floor $floor, float $xYards, float $yYards): LatLng
    {
        return app(CoordinatesServiceInterface::class)->calculateMapLocationForIngameLocation(new IngameXY(
            ($floor->ingame_min_x + $floor->ingame_max_x) / 2 + $xYards,
            ($floor->ingame_min_y + $floor->ingame_max_y) / 2 + $yYards,
            $floor,
        ));
    }

    /**
     * @param list<PathStep> $path
     *
     * @return list<bool>
     */
    private function getArrivedByTransport(array $path): array
    {
        return array_map(static fn(PathStep $pathStep): bool => $pathStep->arrivedByTransport, $path);
    }
}
