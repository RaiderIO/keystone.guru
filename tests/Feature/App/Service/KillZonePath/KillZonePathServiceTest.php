<?php

namespace Tests\Feature\App\Service\KillZonePath;

use App\Logic\Structs\IngameXY;
use App\Logic\Structs\LatLng;
use App\Models\Dungeon;
use App\Models\DungeonFloorSwitchMarker;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonStart;
use App\Models\DungeonTransport;
use App\Models\Enemy;
use App\Models\Floor\Floor;
use App\Models\KillZone\KillZone;
use App\Models\Mapping\MappingVersion;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\KillZonePath\KillZonePathServiceInterface;
use App\Service\PathFinding\PathFindingServiceInterface;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('KillZonePath')]
final class KillZonePathServiceTest extends PublicTestCase
{
    use ProvidesDungeon;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['broadcasting.default' => 'null']);
    }

    /**
     * Creates a fresh, empty MappingVersion for a dungeon that has at least 2 non-facade floors.
     * Returns [dungeon, freshMappingVersion, floor1, floor2].
     * The caller is responsible for deleting the MappingVersion in finally.
     *
     * @return array{Dungeon, MappingVersion, Floor, Floor}
     */
    private function createFreshMappingVersionWithTwoFloors(): array
    {
        /** @var Dungeon|null $dungeon */
        $dungeon = Dungeon::whereNotNull('challenge_mode_id')
            ->get()
            ->first(static function (Dungeon $dungeon): bool {
                $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
                if ($mappingVersion === null || $mappingVersion->facade_enabled) {
                    return false;
                }

                return $dungeon->floors()->where('facade', false)->count() >= 2;
            });

        if ($dungeon === null) {
            $this->fail('No dungeon found with 2+ non-facade floors and a non-facade mapping version');
        }

        $existingMV = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($existingMV);

        // Create an isolated mapping version with no seeded DFSMs
        $freshMappingVersion = MappingVersion::create([
            'game_version_id'                 => $existingMV->game_version_id,
            'dungeon_id'                      => $dungeon->id,
            'version'                         => $existingMV->version + 1000,
            'enemy_forces_required'           => $existingMV->enemy_forces_required,
            'enemy_forces_required_teeming'   => $existingMV->enemy_forces_required_teeming,
            'enemy_forces_shrouded'           => $existingMV->enemy_forces_shrouded,
            'enemy_forces_shrouded_zul_gamux' => $existingMV->enemy_forces_shrouded_zul_gamux,
            'timer_max_seconds'               => $existingMV->timer_max_seconds,
            'facade_enabled'                  => false,
        ]);

        /** @var Floor[] $floors */
        $floors = $dungeon->floors()->where('facade', false)->take(2)->get();

        return [$dungeon, $freshMappingVersion, $floors[0], $floors[1]];
    }

    #[Test]
    public function findPathsToKillZones_givenTwoWayLinkedMarkers_returnsPathAcrossFloors(): void
    {
        // Arrange
        [$dungeon, $mappingVersion, $floor1, $floor2] = $this->createFreshMappingVersionWithTwoFloors();

        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        /** @var DungeonFloorSwitchMarker $markerA */
        $markerA = DungeonFloorSwitchMarker::create([
            'mapping_version_id'                    => $mappingVersion->id,
            'floor_id'                              => $floor1->id,
            'target_floor_id'                       => $floor2->id,
            'source_floor_id'                       => null,
            'linked_dungeon_floor_switch_marker_id' => null,
            'direction'                             => null,
            'hidden_in_facade'                      => false,
            'lat'                                   => -128.0,
            'lng'                                   => 128.0,
        ]);
        /** @var DungeonFloorSwitchMarker $markerB */
        $markerB = DungeonFloorSwitchMarker::create([
            'mapping_version_id'                    => $mappingVersion->id,
            'floor_id'                              => $floor2->id,
            'target_floor_id'                       => $floor1->id,
            'source_floor_id'                       => null,
            'linked_dungeon_floor_switch_marker_id' => $markerA->id,
            'direction'                             => null,
            'hidden_in_facade'                      => false,
            'lat'                                   => -192.0,
            'lng'                                   => 192.0,
        ]);
        $markerA->update(['linked_dungeon_floor_switch_marker_id' => $markerB->id]);

        $killZone1 = KillZone::factory()->create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $floor1->id,
            'lat'              => -100.0,
            'lng'              => 100.0,
            'index'            => 1,
        ]);
        $killZone2 = KillZone::factory()->create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $floor2->id,
            'lat'              => -200.0,
            'lng'              => 200.0,
            'index'            => 2,
        ]);

        try {
            // Act
            /** @var KillZonePathServiceInterface $service */
            $service = app(KillZonePathServiceInterface::class);
            $result  = $service->findPathsToKillZones($dungeonRoute);

            // Assert - path from floor1 kill zone to floor2 kill zone must exist
            $this->assertArrayHasKey($killZone2->id, $result);
            $this->assertNotEmpty(
                $result[$killZone2->id],
                'Expected a cross-floor path when both markers are linked (two-way)',
            );
        } finally {
            $killZone2->delete();
            $killZone1->delete();
            $markerB->delete();
            $markerA->delete();
            $dungeonRoute->delete();
            $mappingVersion->delete();
        }
    }

    #[Test]
    public function findPathsToKillZones_givenOneWayMarkerWithNullLinkedId_returnsEmptyPathForBlockedDirection(): void
    {
        // Arrange
        [$dungeon, $mappingVersion, $floor1, $floor2] = $this->createFreshMappingVersionWithTwoFloors();

        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        // markerA (floor1→floor2) has a link, so pathfinding can traverse forward.
        // markerB (floor2→floor1) has linked_dungeon_floor_switch_marker_id = null, making it
        // one-way: no cross-floor edge is added from markerB, so the backward direction is blocked.
        $markerA = DungeonFloorSwitchMarker::create([
            'mapping_version_id'                    => $mappingVersion->id,
            'floor_id'                              => $floor1->id,
            'target_floor_id'                       => $floor2->id,
            'source_floor_id'                       => null,
            'linked_dungeon_floor_switch_marker_id' => null,
            'direction'                             => null,
            'hidden_in_facade'                      => false,
            'lat'                                   => -128.0,
            'lng'                                   => 128.0,
        ]);
        $markerB = DungeonFloorSwitchMarker::create([
            'mapping_version_id'                    => $mappingVersion->id,
            'floor_id'                              => $floor2->id,
            'target_floor_id'                       => $floor1->id,
            'source_floor_id'                       => null,
            'linked_dungeon_floor_switch_marker_id' => null,
            'direction'                             => null,
            'hidden_in_facade'                      => false,
            'lat'                                   => -192.0,
            'lng'                                   => 192.0,
        ]);
        $markerA->update(['linked_dungeon_floor_switch_marker_id' => $markerB->id]);

        // Kill zones in reverse order: KZ1 on floor2, KZ2 on floor1 — attempting floor2→floor1
        $killZone1 = KillZone::factory()->create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $floor2->id,
            'lat'              => -200.0,
            'lng'              => 200.0,
            'index'            => 1,
        ]);
        $killZone2 = KillZone::factory()->create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $floor1->id,
            'lat'              => -100.0,
            'lng'              => 100.0,
            'index'            => 2,
        ]);
        // And back to floor2 again, the direction markerA does allow
        $killZone3 = KillZone::factory()->create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $floor2->id,
            'lat'              => -210.0,
            'lng'              => 210.0,
            'index'            => 3,
        ]);

        try {
            // Act
            /** @var KillZonePathServiceInterface $service */
            $service = app(KillZonePathServiceInterface::class);
            $result  = $service->findPathsToKillZones($dungeonRoute);

            // Assert - no cross-floor path when markerB has null linked_dungeon_floor_switch_marker_id
            $this->assertArrayHasKey($killZone2->id, $result);
            $this->assertEmpty(
                $result[$killZone2->id],
                'Expected no cross-floor path when the backward marker has null linked_dungeon_floor_switch_marker_id (one-way)',
            );
            $this->assertArrayHasKey($killZone3->id, $result);
            $this->assertNotEmpty(
                $result[$killZone3->id],
                'Expected a cross-floor path in the direction the linked marker allows',
            );
        } finally {
            $killZone3->delete();
            $killZone2->delete();
            $killZone1->delete();
            $markerB->delete();
            $markerA->delete();
            $dungeonRoute->delete();
            $mappingVersion->delete();
        }
    }

    /**
     * Guards #3917: a kill zone whose location was placed on a facade (combined multi-floor) view
     * has a facade floor_id, which CoordinatesService::calculateIngameLocationForMapLocation()
     * rejects - loadAndBuildGraph() must skip that kill zone instead of letting the exception
     * surface uncaught on save.
     */
    #[Test]
    public function findPathsToKillZones_givenKillZoneOnFacadeFloor_skipsKillZoneInsteadOfThrowing(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: true);
        /** @var Floor $facadeFloor */
        $facadeFloor = $dungeon->floors()->where('facade', true)->firstOrFail();
        /** @var Floor $realFloor */
        $realFloor = $dungeon->floors()->where('facade', false)->firstOrFail();

        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        // On the facade view, not a real floor - exactly how #3917's reported latlng was stored
        $facadeKillZone = KillZone::factory()->create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $facadeFloor->id,
            'lat'              => -100.0,
            'lng'              => 100.0,
            'index'            => 1,
        ]);
        $realKillZone = KillZone::factory()->create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $realFloor->id,
            'lat'              => -50.0,
            'lng'              => 50.0,
            'index'            => 2,
        ]);

        try {
            // Act
            /** @var KillZonePathServiceInterface $service */
            $service = app(KillZonePathServiceInterface::class);
            $result  = $service->findPathsToKillZones($dungeonRoute);

            // Assert - no InvalidArgumentException, the facade kill zone is excluded, and the
            // real-floor one is the only remaining entry (findPathsToKillZones() creates a key for
            // every non-skipped kill zone regardless of whether a path was found, so asserting the
            // count pins down that exactly one kill zone survived rather than merely that the key
            // exists)
            $this->assertCount(1, $result);
            $this->assertArrayHasKey($realKillZone->id, $result);
        } finally {
            $realKillZone->delete();
            $facadeKillZone->delete();
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function calculateForRoute_givenKillZoneWithoutLocation_namesTheKillZonesEachSegmentLiesBetween(): void
    {
        // Arrange
        [$dungeon, $mappingVersion, $dungeonStart] = $this->findDungeon(
            facadeEnabled: false,
            resolve: static fn(Dungeon $dungeon, MappingVersion $mappingVersion) => DungeonStart::query()
                ->where('mapping_version_id', $mappingVersion->id)
                ->orderBy('id')
                ->first(),
        );
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);
        $location  = ['dungeon_route_id' => $dungeonRoute->id, 'floor_id' => $dungeonStart->floor_id, 'lat' => -100.0];
        $killZone1 = KillZone::factory()->create([...$location, 'lng' => 100.0, 'index' => 1]);
        $killZone2 = KillZone::factory()->create([...$location, 'floor_id' => null, 'lat' => null, 'lng' => null, 'index' => 2]);
        $killZone3 = KillZone::factory()->create([...$location, 'lng' => 150.0, 'index' => 3]);

        try {
            // Act
            $result = app(KillZonePathServiceInterface::class)->calculateForRoute($dungeonRoute, false, false);

            // Assert
            $pairs = array_map(static fn(array $segment): array => [$segment['from_kill_zone_id'], $segment['to_kill_zone_id']], $result);
            $this->assertSame([[null, $killZone1->id], [$killZone1->id, $killZone3->id]], array_values(array_unique($pairs, SORT_REGULAR)));
        } finally {
            $killZone3->delete();
            $killZone2->delete();
            $killZone1->delete();
            $dungeonRoute->delete();
        }
    }

    /**
     * Guards #4585: a kill zone without its own floor_id resolves its floor from the enemies it
     * holds, which used to cost one `floors` lookup and one `enemies.npc` load per kill zone. The
     * route view, the map context and the MDT export all read the route through this accessor, so
     * the cost scaled with the number of pulls on the most-read page of the site.
     */
    #[Test]
    public function findPathsToKillZones_givenKillZonesWithoutFloorOnSeveralFloors_resolvesFloorsWithoutQueryPerKillZone(): void
    {
        // Arrange
        /** @var Collection<int, Collection<int, Enemy>> $enemiesPerFloor */
        [$dungeon, $mappingVersion, $enemiesPerFloor] = $this->findDungeon(
            facadeEnabled: false,
            minActiveFloors: 2,
            resolve: static function (Dungeon $dungeon, MappingVersion $mappingVersion) {
                $enemiesPerFloor = Enemy::where('mapping_version_id', $mappingVersion->id)
                    ->whereNotNull('npc_id')
                    ->get()
                    ->groupBy('floor_id')
                    // Two kill zones per floor is what makes a per-kill-zone lookup visible
                    ->filter(static fn(Collection $enemies): bool => $enemies->count() >= 2);

                return $enemiesPerFloor->count() >= 2 ? $enemiesPerFloor->take(2) : null;
            },
        );

        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        /** @var Collection<int, KillZone> $killZones */
        $killZones = collect();
        $index     = 1;
        foreach ($enemiesPerFloor as $enemies) {
            // Two kill zones on each of the two floors, each holding one enemy, and - crucially -
            // no floor_id of their own, so getDominantFloor() has to resolve it
            foreach ($enemies->take(2) as $enemy) {
                $killZones->push(
                    KillZone::factory()
                        ->withEnemies($enemy)
                        ->create([
                            'dungeon_route_id' => $dungeonRoute->id,
                            'floor_id'         => null,
                            'lat'              => null,
                            'lng'              => null,
                            'index'            => $index++,
                        ]),
                );
            }
        }

        /** @var array<int, string> $queries */
        $queries = [];
        DB::listen(static function (QueryExecuted $query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        try {
            // Act
            /** @var KillZonePathServiceInterface $service */
            $service = app(KillZonePathServiceInterface::class);
            $result  = $service->findPathsToKillZones($dungeonRoute);

            // Assert - all four kill zones took part, and their floors were resolved in
            // one query rather than one per kill zone
            $this->assertCount(4, $result);

            $floorQueries = array_values(array_filter(
                $queries,
                static fn(string $sql): bool => str_contains($sql, 'from `floors`'),
            ));
            $npcQueries = array_values(array_filter(
                $queries,
                static fn(string $sql): bool => str_contains($sql, 'from `npcs`'),
            ));

            // Three bulk eager loads: the floor switch markers' floors, the kill zone enemies'
            // floors, and the dungeon start map icon's floor
            $this->assertLessThanOrEqual(
                3,
                count($floorQueries),
                sprintf('Expected floors to be resolved in bulk, got: %s', implode(' | ', $floorQueries)),
            );
            $this->assertEmpty(
                array_filter($floorQueries, static fn(string $sql): bool => str_contains($sql, '`floors`.`id` = ?')),
                'A single-floor lookup means the dominant floor is resolved per kill zone again',
            );
            $this->assertSame([], $npcQueries, 'Where the enemies stand is all the path needs of them');
        } finally {
            foreach ($killZones as $killZone) {
                $killZone->killZoneEnemies()->delete();
                $killZone->delete();
            }
            $dungeonRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function calculateForRoute_givenThreePullsOnOneFloor_onlySearchesTheLegsBetweenConsecutivePulls(): void
    {
        // Arrange
        [$dungeon, $mappingVersion, $floor] = $this->createFreshMappingVersionWithTwoFloors();
        $dungeonRoute                       = null;

        try {
            $this->deletePathNodesOfTheMapping($mappingVersion);
            $dungeonRoute = DungeonRoute::factory()->create([
                'dungeon_id'         => $dungeon->id,
                'mapping_version_id' => $mappingVersion->id,
            ]);
            $killZones = [];
            foreach ([100.0, 120.0, 140.0] as $index => $lng) {
                $killZones[] = KillZone::factory()->create([
                    'dungeon_route_id' => $dungeonRoute->id,
                    'floor_id'         => $floor->id,
                    'lat'              => -100.0,
                    'lng'              => $lng,
                    'index'            => $index + 1,
                ]);
            }

            /** @var array<string, true> $searchedEdges */
            $searchedEdges      = [];
            $pathFindingService = $this->createStubPublic(PathFindingServiceInterface::class);
            $pathFindingService->method('findShortestPathSteps')->willReturnCallback(
                static function (array $nodes, array $edges) use (&$searchedEdges): array {
                    foreach ($edges as $edge) {
                        $searchedEdges[sprintf('%s-%s', $edge->fromNodeId, $edge->toNodeId)] = true;
                    }

                    return [];
                },
            );
            $this->app->instance(PathFindingServiceInterface::class, $pathFindingService);

            // Act
            app(KillZonePathServiceInterface::class)->calculateForRoute($dungeonRoute, false, false);

            // Assert
            [$first, $second, $third] = array_map(static fn(KillZone $killZone): string => sprintf('kz_%d', $killZone->id), $killZones);
            $this->assertEqualsCanonicalizing([
                sprintf('%s-%s', $first, $second),
                sprintf('%s-%s', $second, $first),
                sprintf('%s-%s', $second, $third),
                sprintf('%s-%s', $third, $second),
            ], array_keys($searchedEdges));
        } finally {
            $dungeonRoute?->killZones()->delete();
            $dungeonRoute?->delete();
            $mappingVersion->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function calculateForRoute_givenFacade_convertsThePointTwoSegmentsShareOnce(): void
    {
        // Arrange
        [$dungeon, $mappingVersion, $floor] = $this->createFreshMappingVersionWithTwoFloors();
        $dungeonRoute                       = null;

        try {
            $this->deletePathNodesOfTheMapping($mappingVersion);
            $dungeonRoute = DungeonRoute::factory()->create([
                'dungeon_id'         => $dungeon->id,
                'mapping_version_id' => $mappingVersion->id,
            ]);
            foreach ([100.0, 120.0, 140.0] as $index => $lng) {
                KillZone::factory()->create([
                    'dungeon_route_id' => $dungeonRoute->id,
                    'floor_id'         => $floor->id,
                    'lat'              => -100.0,
                    'lng'              => $lng,
                    'index'            => $index + 1,
                ]);
            }

            /** @var list<float> $convertedLngs */
            $convertedLngs      = [];
            $coordinatesService = $this->createStubPublic(CoordinatesServiceInterface::class);
            $coordinatesService->method('calculateIngameLocationForMapLocation')
                ->willReturnCallback(static fn(LatLng $latLng): IngameXY => new IngameXY($latLng->getLng(), $latLng->getLat(), $latLng->getFloor()));
            $coordinatesService->method('distanceIngameXY')
                ->willReturnCallback(static fn(IngameXY $a, IngameXY $b): float => abs($a->getX() - $b->getX()));
            $coordinatesService->method('convertMapLocationToFacadeMapLocation')
                ->willReturnCallback(static function (MappingVersion $mappingVersion, LatLng $latLng) use (&$convertedLngs, $floor): LatLng {
                    $convertedLngs[] = $latLng->getLng();

                    return new LatLng($latLng->getLat(), $latLng->getLng() + 1, $floor);
                });
            $this->app->instance(CoordinatesServiceInterface::class, $coordinatesService);

            // Act
            $result = app(KillZonePathServiceInterface::class)->calculateForRoute($dungeonRoute, true, false);

            // Assert
            $this->assertSame([[101.0, 121.0], [121.0, 141.0]], array_map(
                static fn(array $segment): array => array_column($segment['points'], 'lng'),
                $result,
            ));
            $this->assertSame([100.0, 120.0, 140.0], $convertedLngs);
        } finally {
            $dungeonRoute?->killZones()->delete();
            $dungeonRoute?->delete();
            $mappingVersion->delete();
        }
    }

    /**
     * A new mapping version starts as a copy of the dungeon's previous one: without these, only the pulls are on the path.
     */
    private function deletePathNodesOfTheMapping(MappingVersion $mappingVersion): void
    {
        DungeonStart::query()->where('mapping_version_id', $mappingVersion->id)->delete();
        DungeonFloorSwitchMarker::query()->where('mapping_version_id', $mappingVersion->id)->delete();
        DungeonTransport::query()->where('mapping_version_id', $mappingVersion->id)->delete();
    }
}
