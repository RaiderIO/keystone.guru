<?php

namespace Tests\Feature\Service\DungeonRoute\RoutePlanning;

use App\Logic\DungeonRoute\WalkedRoute\ReachableTarget;
use App\Logic\Structs\IngameXY;
use App\Models\Dungeon;
use App\Models\DungeonFloorSwitchMarker;
use App\Models\DungeonKey;
use App\Models\Enemy;
use App\Models\EnemyPack;
use App\Models\Floor\Floor;
use App\Models\Mapping\MapObjectFaction;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcType;
use App\Repositories\Interfaces\DungeonFloorSwitchMarkerRepositoryInterface;
use App\Repositories\Interfaces\DungeonStartRepositoryInterface;
use App\Repositories\Interfaces\EnemyPackRepositoryInterface;
use App\Repositories\Interfaces\EnemyRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcEnemyForcesRepositoryInterface;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\DungeonRoute\RoutePlanning\DatabaseRoutePlanningWorld;
use App\Service\WalkGraph\PackDistanceServiceInterface;
use App\Service\WalkGraph\PackReachabilityServiceInterface;
use App\Service\WalkGraph\WalkGraphServiceInterface;
use Database\Factories\FloorFactory;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\Fixtures\Traits\CreatesNpc;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Service')]
#[Group('DungeonRoute')]
#[Group('WalkedRoutePlanner')]
#[Group(Tier::FULL)]
final class DatabaseRoutePlanningWorldTest extends PublicTestCase
{
    use CreatesDungeon;
    use CreatesNpc;

    private int $nextMdtId = 1;

    #[Test]
    public function getGroups_givenLooseEnemiesWithinAggroRadiusOfEachOther_returnsThemAsOneGroup(): void
    {
        // Arrange
        [$mappingVersion, $floor] = $this->createMappingVersion();
        $npc                      = $this->createNpcInDatabase();
        $first                    = $this->createEnemy($mappingVersion, $floor, $npc, 0, 0);
        $second                   = $this->createEnemy($mappingVersion, $floor, $npc, 10, 0);
        $farAway                  = $this->createEnemy($mappingVersion, $floor, $npc, 100, 0);
        $enemyPack                = EnemyPack::create(['mapping_version_id' => $mappingVersion->id, 'floor_id' => $floor->id, 'teeming' => null, 'faction' => MapObjectFaction::Any->value, 'label' => 'Test pack']);
        $packed                   = $this->createEnemy($mappingVersion, $floor, $npc, 0, 100, $enemyPack->id);
        $packedNext               = $this->createEnemy($mappingVersion, $floor, $npc, 5, 100, $enemyPack->id);

        // Act
        $groups = $this->makeWorld($mappingVersion)->getGroups();

        // Assert
        $this->assertSame(
            [
                -$farAway->id  => [$farAway->id],
                -$first->id    => [$first->id, $second->id],
                $enemyPack->id => [$packed->id, $packedNext->id],
            ],
            array_map(static fn($group) => $group->getEnemyIds(), $groups),
        );
    }

    #[Test]
    public function getGroups_givenACritterWithoutForces_returnsNoGroupForIt(): void
    {
        // Arrange
        [$mappingVersion, $floor] = $this->createMappingVersion();
        $enemy                    = $this->createEnemy($mappingVersion, $floor, $this->createNpcInDatabase(), 0, 0);
        $critter                  = $this->createEnemy($mappingVersion, $floor, $this->createNpcInDatabase(['npc_type_id' => NpcType::CRITTER]), 100, 0, forces: null);

        // Act
        $groups = $this->makeWorld($mappingVersion)->getGroups();

        // Assert
        $this->assertSame([-$enemy->id], array_keys($groups));
        $this->assertNotContains(-$critter->id, array_keys($groups));
    }

    #[Test]
    public function getDungeonStarts_givenNoDungeonStart_returnsThePositionOfTheFirstGroup(): void
    {
        // Arrange
        [$mappingVersion, $floor] = $this->createMappingVersion();
        $enemy                    = $this->createEnemy($mappingVersion, $floor, $this->createNpcInDatabase(), 0, 0);
        $world                    = $this->makeWorld($mappingVersion);

        // Act
        $dungeonStarts = $world->getDungeonStarts();

        // Assert
        $this->assertEquals([$world->getGroups()[-$enemy->id]->position], $dungeonStarts);
    }

    #[Test]
    public function getReachableGroups_givenALooseEnemy_asksTheReachabilityServiceAboutItAsAPackOfItsOwn(): void
    {
        // Arrange
        [$mappingVersion, $floor] = $this->createMappingVersion();
        $enemy                    = $this->createEnemy($mappingVersion, $floor, $this->createNpcInDatabase(), 0, 0);
        /** @var array{Collection<int, EnemyPack>, Collection<int, Enemy>}|null $arguments */
        $arguments               = null;
        $packReachabilityService = $this->createStub(PackReachabilityServiceInterface::class);
        $packReachabilityService->method('getReachablePacksFrom')->willReturnCallback(
            static function (IngameXY $from, Collection $enemyPacks, Collection $standingEnemies) use (&$arguments, $enemy): array {
                $arguments = [$enemyPacks, $standingEnemies];

                return [['enemy_pack_id' => -$enemy->id, 'distance' => 12.5, 'unverified' => true, 'detour_ratio' => null]];
            },
        );
        $world = $this->makeWorld($mappingVersion, $packReachabilityService);

        // Act
        $reachability = $world->getReachableGroups($world->getDungeonStarts()[0], [$enemy->id => true]);

        // Assert
        $this->assertNotNull($arguments);
        [$enemyPacks, $standingEnemies] = $arguments;
        $this->assertSame([-$enemy->id], $enemyPacks->pluck('id')->all(), 'The loose enemy is a pack the party can walk to');
        $this->assertSame([[$enemy->id, -$enemy->id]], $standingEnemies->map(static fn(Enemy $standing) => [$standing->id, $standing->enemy_pack_id])->all(), 'It blocks as that pack, not as an enemy that is in its own way');
        $this->assertEquals([-$enemy->id => new ReachableTarget(12.5, false)], $reachability->groups);
    }

    #[Test]
    public function getWalk_givenFloorSwitchMarkersThatAreNotLinked_returnsAWalkThroughTheMarkers(): void
    {
        // Arrange
        [$mappingVersion, $floor] = $this->createMappingVersion();
        /** @var Floor $otherFloor */
        $otherFloor = FloorFactory::new()->create(['dungeon_id' => $floor->dungeon_id, 'index' => 2, 'name' => 'Test Floor 2', 'default' => false]);
        $enemy      = $this->createEnemy($mappingVersion, $floor, $this->createNpcInDatabase(), 0, 0);
        $otherEnemy = $this->createEnemy($mappingVersion, $otherFloor, $this->createNpcInDatabase(), 0, 0);
        $marker     = $this->createMarker($mappingVersion, $floor, $otherFloor, 50, 0);
        $this->createMarker($mappingVersion, $otherFloor, $floor, 50, 0);
        $world  = $this->makeWorld($mappingVersion);
        $groups = $world->getGroups();

        // Act
        $walk = $world->getWalk($groups[-$enemy->id]->position, $groups[-$otherEnemy->id]->position);

        // Assert
        $this->assertCount(1, $walk->floorSwitches);
        $this->assertSame(sprintf('marker:%d', $marker->id), $walk->floorSwitches[0]->departure->key);
        $this->assertSame($otherFloor->id, $walk->floorSwitches[0]->arrival->floorId);
    }

    #[Test]
    public function getGroups_givenEnemiesStandingAloneBesideTheWalkGraph_returnsPositionsTheWalkGraphSnapsTo(): void
    {
        // Arrange
        $dungeon        = Dungeon::query()->where('key', DungeonKey::DEN_OF_NALORAKK->value)->firstOrFail();
        $mappingVersion = $dungeon->getCurrentMappingVersionOrDefault(null);
        $this->assertNotNull($mappingVersion);
        $coordinatesService = app(CoordinatesServiceInterface::class);
        $walkGraphService   = app(WalkGraphServiceInterface::class);
        $snapRadius         = (float)config('keystoneguru.walk_graph.snap_radius');
        $enemiesById        = Enemy::query()->with('floor')->where('mapping_version_id', $mappingVersion->id)->get()->keyBy('id');

        // Act
        $groups = $this->makeWorld($mappingVersion)->getGroups();

        // Assert
        $besideTheWalkGraph = 0;
        foreach ($groups as $group) {
            $enemy = $enemiesById->get($group->enemies[0]->id);
            $this->assertNotNull($enemy);
            $centroid      = $coordinatesService->calculateIngameLocationForMapLocation($enemy->getLatLng());
            $walkGridGraph = $walkGraphService->getGridGraphForUiMapId((int)$centroid->getFloor()?->ui_map_id);
            $this->assertNotNull($walkGridGraph, 'Every floor of the dungeon has a walk graph');
            if (count($group->enemies) !== 1 || $walkGridGraph->snap($centroid->getX(), $centroid->getY(), $snapRadius) !== null ||
                $walkGridGraph->snap($centroid->getX(), $centroid->getY(), 2 * (float)config('keystoneguru.walk_graph.aggro.radius')) === null) {
                continue;
            }

            $besideTheWalkGraph++;
            $this->assertNotNull(
                $walkGridGraph->snap($group->position->x, $group->position->y, $snapRadius),
                sprintf('Group %d stands beside the walk graph, but its position does not snap to it', $group->id),
            );
        }

        $this->assertGreaterThan(0, $besideTheWalkGraph, 'The dungeon has enemies standing alone beside its walk graph');
    }

    /**
     * @return array{MappingVersion, Floor}
     */
    private function createMappingVersion(): array
    {
        $dungeon = $this->createDungeon();

        return [$dungeon->mappingVersions()->sole(), $dungeon->floors()->sole()];
    }

    private function createEnemy(
        MappingVersion $mappingVersion,
        Floor          $floor,
        Npc            $npc,
        float          $offsetX,
        float          $offsetY,
        ?int           $enemyPackId = null,
        ?int           $forces = 1,
    ): Enemy {
        $latLng = app(CoordinatesServiceInterface::class)->calculateMapLocationForIngameLocation(new IngameXY(
            ($floor->ingame_min_x + $floor->ingame_max_x) / 2 + $offsetX,
            ($floor->ingame_min_y + $floor->ingame_max_y) / 2 + $offsetY,
            $floor,
        ));

        return Enemy::factory()->create([
            'mapping_version_id'            => $mappingVersion->id,
            'floor_id'                      => $floor->id,
            'npc_id'                        => $npc->id,
            'mdt_id'                        => $this->nextMdtId++,
            'enemy_pack_id'                 => $enemyPackId,
            'enemy_forces_override'         => $forces,
            'enemy_forces_override_teeming' => null,
            'dungeon_difficulty'            => null,
            'lat'                           => $latLng->getLat(),
            'lng'                           => $latLng->getLng(),
        ]);
    }

    private function createMarker(MappingVersion $mappingVersion, Floor $floor, Floor $targetFloor, float $offsetX, float $offsetY): DungeonFloorSwitchMarker
    {
        $latLng = app(CoordinatesServiceInterface::class)->calculateMapLocationForIngameLocation(new IngameXY(
            ($floor->ingame_min_x + $floor->ingame_max_x) / 2 + $offsetX,
            ($floor->ingame_min_y + $floor->ingame_max_y) / 2 + $offsetY,
            $floor,
        ));

        return DungeonFloorSwitchMarker::create([
            'mapping_version_id' => $mappingVersion->id,
            'floor_id'           => $floor->id,
            'target_floor_id'    => $targetFloor->id,
            'lat'                => $latLng->getLat(),
            'lng'                => $latLng->getLng(),
        ]);
    }

    private function makeWorld(MappingVersion $mappingVersion, ?PackReachabilityServiceInterface $packReachabilityService = null): DatabaseRoutePlanningWorld
    {
        return new DatabaseRoutePlanningWorld(
            app(CoordinatesServiceInterface::class),
            app(PackDistanceServiceInterface::class),
            $packReachabilityService ?? app(PackReachabilityServiceInterface::class),
            app(WalkGraphServiceInterface::class),
            app(EnemyRepositoryInterface::class),
            app(EnemyPackRepositoryInterface::class),
            app(NpcEnemyForcesRepositoryInterface::class),
            app(DungeonStartRepositoryInterface::class),
            app(DungeonFloorSwitchMarkerRepositoryInterface::class),
            $mappingVersion,
        );
    }
}
