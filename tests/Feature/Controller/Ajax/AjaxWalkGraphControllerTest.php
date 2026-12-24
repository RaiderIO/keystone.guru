<?php

namespace Tests\Feature\Controller\Ajax;

use App\Logic\WalkGraph\WalkGrid;
use App\Models\Floor\Floor;
use App\Models\Floor\FloorUnion;
use App\Models\Laratrust\Role;
use App\Models\Mapping\MappingVersion;
use App\Models\User;
use App\Models\WalkGraph\WalkGraph;
use Database\Factories\FloorFactory;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\CreatesWalkGraphEdgeKeys;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('WalkGraph')]
#[Group(Tier::FULL)]
final class AjaxWalkGraphControllerTest extends PublicTestCase
{
    use CreatesDungeon;
    use CreatesWalkGraphEdgeKeys;

    private const int UI_MAP_ID = 9_990_502;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->defaultHeaders = [
            'X-Requested-With' => 'XMLHttpRequest',
        ];

        WalkGraph::query()->where('ui_map_id', self::UI_MAP_ID)->delete();
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            WalkGraph::query()->where('ui_map_id', self::UI_MAP_ID)->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function show_givenAdminAndFloorWithGraph_returnsSegments(): void
    {
        // Arrange
        $user  = $this->createUser(Role::ROLE_ADMIN);
        $floor = $this->createFloor();
        WalkGraph::factory()->create([
            'ui_map_id' => self::UI_MAP_ID,
            'run_count' => 20,
            'edges'     => WalkGrid::encodeEdgeCounts([
                $this->edgeKey(10, 10, 11, 10) => 3,
                $this->edgeKey(11, 10, 12, 10) => 3,
            ]),
        ]);

        try {
            $this->be($user);

            // Act
            $response = $this->get(route('ajax.floor.walkgraph', ['floor' => $floor->id]));

            // Assert
            $response->assertOk();
            $response->assertJsonPath('run_count', 20);
            $response->assertJsonPath('max_run_count', 3);
            $response->assertJsonCount(1, 'segments');
            $response->assertJsonPath('segments.0.0', 3);
        } finally {
            $this->deleteUser($user);
        }
    }

    #[Test]
    public function show_givenAdminAndFloorWithoutGraph_returnsNoSegments(): void
    {
        // Arrange
        $user  = $this->createUser(Role::ROLE_ADMIN);
        $floor = $this->createFloor();

        try {
            $this->be($user);

            // Act
            $response = $this->get(route('ajax.floor.walkgraph', ['floor' => $floor->id]));

            // Assert
            $response->assertOk();
            $response->assertJsonPath('run_count', 0);
            $response->assertJsonCount(0, 'segments');
        } finally {
            $this->deleteUser($user);
        }
    }

    #[Test]
    public function show_givenGuestAndFloorWithGraph_returnsForbidden(): void
    {
        // Arrange
        $floor = $this->createFloor();
        WalkGraph::factory()->create([
            'ui_map_id' => self::UI_MAP_ID,
            'run_count' => 20,
            'edges'     => WalkGrid::encodeEdgeCounts([
                $this->edgeKey(10, 10, 11, 10) => 3,
                $this->edgeKey(11, 10, 12, 10) => 3,
            ]),
        ]);

        // Act
        $response = $this->get(route('ajax.floor.walkgraph', ['floor' => $floor->id]));

        // Assert
        $response->assertForbidden();
        $response->assertJsonMissingPath('segments');
    }

    #[Test]
    public function show_givenPlainUserAndFloorWithGraph_returnsForbidden(): void
    {
        // Arrange
        $user  = $this->createUser(Role::ROLE_USER);
        $floor = $this->createFloor();
        WalkGraph::factory()->create([
            'ui_map_id' => self::UI_MAP_ID,
            'run_count' => 20,
            'edges'     => WalkGrid::encodeEdgeCounts([
                $this->edgeKey(10, 10, 11, 10) => 3,
                $this->edgeKey(11, 10, 12, 10) => 3,
            ]),
        ]);

        try {
            $this->be($user);

            // Act
            $response = $this->get(route('ajax.floor.walkgraph', ['floor' => $floor->id]));

            // Assert
            $response->assertForbidden();
            $response->assertJsonMissingPath('segments');
        } finally {
            $this->deleteUser($user);
        }
    }

    #[Test]
    public function area_givenGuestAndFloorWithGraph_returnsRings(): void
    {
        // Arrange
        $floor = $this->createFloor();
        WalkGraph::factory()->create([
            'ui_map_id' => self::UI_MAP_ID,
            'run_count' => 20,
            'edges'     => WalkGrid::encodeEdgeCounts([
                $this->edgeKey(10, 10, 11, 10) => 3,
                $this->edgeKey(11, 10, 12, 10) => 3,
            ]),
        ]);

        // Act
        $response = $this->get(route('ajax.floor.walkgraph.area', ['floor' => $floor->id]));

        // Assert
        $response->assertOk();
        $response->assertJsonPath('run_count', 20);
        $response->assertJsonCount(1, 'rings');
    }

    #[Test]
    public function area_givenUserAndFloorWithGraph_returnsRings(): void
    {
        // Arrange
        $user  = $this->createUser(Role::ROLE_USER);
        $floor = $this->createFloor();
        WalkGraph::factory()->create([
            'ui_map_id' => self::UI_MAP_ID,
            'run_count' => 20,
            'edges'     => WalkGrid::encodeEdgeCounts([
                $this->edgeKey(10, 10, 11, 10) => 3,
                $this->edgeKey(11, 10, 12, 10) => 3,
            ]),
        ]);

        try {
            $this->be($user);

            // Act
            $response = $this->get(route('ajax.floor.walkgraph.area', ['floor' => $floor->id]));

            // Assert
            $response->assertOk();
            $response->assertJsonStructure(['run_count', 'min_runs', 'rings']);
            $response->assertJsonMissingPath('segments');
            $response->assertJsonPath('run_count', 20);
            $response->assertJsonCount(1, 'rings');
        } finally {
            $this->deleteUser($user);
        }
    }

    #[Test]
    public function area_givenUserAndFacadeFloorOverAGraphedFloor_returnsRingsInFacadeCoordinates(): void
    {
        // Arrange - the floor union shrinks the whole floor into an 80 wide square around its centre on the facade
        $user                                   = $this->createUser(Role::ROLE_USER);
        [$mappingVersion, $facadeFloor, $floor] = $this->createFacade();
        $this->createGraph();

        try {
            $this->be($user);
            $floorRings = $this->get(route('ajax.floor.walkgraph.area', ['floor' => $floor->id]))->json('rings');

            // Act
            $response = $this->get(route('ajax.floor.walkgraph.area', [
                'floor'              => $facadeFloor->id,
                'mapping_version_id' => $mappingVersion->id,
            ]));

            // Assert
            $response->assertOk();
            $response->assertJsonPath('run_count', 20);
            $response->assertJsonCount(1, 'rings');
            $this->assertNotEquals($floorRings, $response->json('rings'));
            $this->assertRingIsAroundTheFloorUnion($response->json('rings.0'));
        } finally {
            $this->deleteUser($user);
        }
    }

    #[Test]
    public function area_givenUserAndFacadeFloorWithoutMappingVersion_usesTheDungeonsCurrentMappingVersion(): void
    {
        // Arrange
        $user            = $this->createUser(Role::ROLE_USER);
        [, $facadeFloor] = $this->createFacade();
        $this->createGraph();

        try {
            $this->be($user);

            // Act
            $response = $this->get(route('ajax.floor.walkgraph.area', ['floor' => $facadeFloor->id]));

            // Assert
            $response->assertOk();
            $response->assertJsonCount(1, 'rings');
            $this->assertRingIsAroundTheFloorUnion($response->json('rings.0'));
        } finally {
            $this->deleteUser($user);
        }
    }

    #[Test]
    public function area_givenUserAndFacadeFloorWithoutGraphedFloors_returnsNoRings(): void
    {
        // Arrange
        $user                           = $this->createUser(Role::ROLE_USER);
        [$mappingVersion, $facadeFloor] = $this->createFacade();

        try {
            $this->be($user);

            // Act
            $response = $this->get(route('ajax.floor.walkgraph.area', [
                'floor'              => $facadeFloor->id,
                'mapping_version_id' => $mappingVersion->id,
            ]));

            // Assert
            $response->assertOk();
            $response->assertJsonPath('run_count', 0);
            $response->assertJsonCount(0, 'rings');
        } finally {
            $this->deleteUser($user);
        }
    }

    #[Test]
    public function area_givenMappingVersionOfAnotherDungeon_returnsUnprocessable(): void
    {
        // Arrange
        $user            = $this->createUser(Role::ROLE_USER);
        [, $facadeFloor] = $this->createFacade();
        /** @var MappingVersion $otherMappingVersion */
        $otherMappingVersion = $this->createDungeon()->mappingVersions()->firstOrFail();

        try {
            $this->be($user);

            // Act
            $response = $this->getJson(route('ajax.floor.walkgraph.area', [
                'floor'              => $facadeFloor->id,
                'mapping_version_id' => $otherMappingVersion->id,
            ]));

            // Assert
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors(['mapping_version_id']);
        } finally {
            $this->deleteUser($user);
        }
    }

    #[Test]
    public function show_givenAdminAndFacadeFloorOnAGraphedUiMap_returnsNoSegments(): void
    {
        // Arrange - the facade floor itself sits on the graphed ui map, so only its being a facade keeps it empty
        $user            = $this->createUser(Role::ROLE_ADMIN);
        [, $facadeFloor] = $this->createFacade();
        $facadeFloor->update([
            'ui_map_id'    => self::UI_MAP_ID,
            'ingame_min_x' => 0,
            'ingame_max_x' => 300,
            'ingame_min_y' => 0,
            'ingame_max_y' => 300,
        ]);
        $this->createGraph();

        try {
            $this->be($user);

            // Act
            $response = $this->get(route('ajax.floor.walkgraph', ['floor' => $facadeFloor->id]));

            // Assert
            $response->assertOk();
            $response->assertJsonPath('run_count', 0);
            $response->assertJsonCount(0, 'segments');
        } finally {
            $this->deleteUser($user);
        }
    }

    /**
     * A facade-enabled dungeon whose floor sits on the facade through one floor union, 80 wide around lat -100,
     * lng 150.
     *
     * @return array{MappingVersion, Floor, Floor} the mapping version, the facade floor and the floor below it
     */
    private function createFacade(): array
    {
        $dungeon = $this->createDungeon(mappingVersionAttributes: ['facade_enabled' => true]);
        /** @var Floor $floor */
        $floor = $dungeon->floors()->firstOrFail();
        $floor->update([
            'ui_map_id'    => self::UI_MAP_ID,
            'ingame_min_x' => 0,
            'ingame_max_x' => 300,
            'ingame_min_y' => 0,
            'ingame_max_y' => 300,
        ]);

        $facadeFloor = FloorFactory::new()->createOne([
            'dungeon_id'   => $dungeon->id,
            'index'        => 99,
            'name'         => 'Test Facade Floor',
            'facade'       => true,
            'ui_map_id'    => null,
            'ingame_min_x' => 0,
            'ingame_max_x' => 0,
            'ingame_min_y' => 0,
            'ingame_max_y' => 0,
        ]);

        /** @var MappingVersion $mappingVersion */
        $mappingVersion = $dungeon->mappingVersions()->firstOrFail();
        FloorUnion::create([
            'mapping_version_id' => $mappingVersion->id,
            'floor_id'           => $facadeFloor->id,
            'target_floor_id'    => $floor->id,
            'lat'                => -100,
            'lng'                => 150,
            'size'               => 80,
            'rotation'           => 0,
        ]);

        return [$mappingVersion, $facadeFloor, $floor];
    }

    private function createGraph(): void
    {
        WalkGraph::factory()->create([
            'ui_map_id' => self::UI_MAP_ID,
            'run_count' => 20,
            'edges'     => WalkGrid::encodeEdgeCounts([
                $this->edgeKey(10, 10, 11, 10) => 3,
                $this->edgeKey(11, 10, 12, 10) => 3,
            ]),
        ]);
    }

    /**
     * @param list<array{float, float}> $ring [lat, lng]
     */
    private function assertRingIsAroundTheFloorUnion(array $ring): void
    {
        foreach ($ring as [$lat, $lng]) {
            $this->assertEqualsWithDelta(-100, $lat, 60);
            $this->assertEqualsWithDelta(150, $lng, 60);
        }
    }

    private function createFloor(): Floor
    {
        /** @var Floor $floor */
        $floor = $this->createDungeon()->floors()->firstOrFail();
        $floor->update([
            'ui_map_id'    => self::UI_MAP_ID,
            'ingame_min_x' => 0,
            'ingame_max_x' => 300,
            'ingame_min_y' => 0,
            'ingame_max_y' => 300,
        ]);

        return $floor;
    }

    private function createUser(string $roleName): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::query()->where('name', $roleName)->firstOrFail());

        return $user;
    }

    private function deleteUser(User $user): void
    {
        $user->delete();
    }
}
