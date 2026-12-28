<?php

namespace Tests\Feature\App\Service\KillZonePath;

use App\Logic\Structs\IngameXY;
use App\Logic\Structs\LatLng;
use App\Logic\WalkGraph\WalkGrid;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemy;
use App\Models\EnemyPack;
use App\Models\Floor\Floor;
use App\Models\KillZone\KillZone;
use App\Models\KillZone\KillZoneEnemy;
use App\Models\Mapping\MapObjectFaction;
use App\Models\Mapping\MappingVersion;
use App\Models\WalkGraph\WalkGraph;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\KillZonePath\KillZonePathServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\CreatesWalkGraphEdgeKeys;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;

#[Group('KillZonePath')]
final class KillZonePathServiceAggroTest extends PublicTestCase
{
    use CreatesDungeon;
    use CreatesWalkGraphEdgeKeys;

    private const int UI_MAP_ID = 9_995_845;

    private const float CELL_SIZE = 3.0;

    /** The corridor plus a loop that leaves it at x = 10 and rejoins it at x = 30, ten cells (30 yd) north of it */
    private const array CORRIDOR_WITH_BYPASS = [[[0, 0], [40, 0]], [[10, 0], [10, 10], [30, 10], [30, 0]]];

    private Floor $floor;

    private MappingVersion $mappingVersion;

    private int $baseCellX;

    private int $baseCellY;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'broadcasting.default'                           => 'null',
            'keystoneguru.walk_graph.min_runs'               => 1,
            'keystoneguru.walk_graph.snap_radius'            => 15.0,
            'keystoneguru.walk_graph.max_walk_distance'      => 600.0,
            'keystoneguru.walk_graph.max_detour_ratio'       => 2.0,
            'keystoneguru.walk_graph.aggro.radius'           => 7.5,
            'keystoneguru.walk_graph.aggro.max_detour_ratio' => 2.5,
            'keystoneguru.walk_graph.aggro.min_detour'       => 10.0,
        ]);
        WalkGraph::query()->where('ui_map_id', self::UI_MAP_ID)->delete();

        $dungeon = $this->createDungeon();
        /** @var Floor $floor */
        $floor = $dungeon->floors()->firstOrFail();
        $floor->update(['ui_map_id' => self::UI_MAP_ID]);

        $this->floor          = $floor;
        $this->mappingVersion = $dungeon->mappingVersions()->firstOrFail();
        $this->baseCellX      = WalkGrid::cellCoordinate(($floor->ingame_min_x + $floor->ingame_max_x) / 2, self::CELL_SIZE);
        $this->baseCellY      = WalkGrid::cellCoordinate(($floor->ingame_min_y + $floor->ingame_max_y) / 2, self::CELL_SIZE);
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
    public function calculateForRoute_givenAvoidingAggroAndPackInTheWay_returnsSegmentAroundIt(): void
    {
        // Arrange
        $this->createWalkGraph(self::CORRIDOR_WITH_BYPASS);
        $first = $this->createPackAtCell(0, 0);
        $this->createPackAtCell(20, 0);
        $last         = $this->createPackAtCell(40, 0);
        $dungeonRoute = $this->createDungeonRoute();

        try {
            $this->createKillZone($dungeonRoute, 1, 0, 0, [$first]);
            $this->createKillZone($dungeonRoute, 2, 40, 0, [$last]);

            // Act
            $result = app(KillZonePathServiceInterface::class)->calculateForRoute($dungeonRoute, false, true, true);

            // Assert
            $this->assertSame([[
                $this->cellPoint(0, 0),
                $this->cellPoint(10, 0),
                $this->cellPoint(10, 10),
                $this->cellPoint(30, 10),
                $this->cellPoint(30, 0),
                $this->cellPoint(40, 0),
            ]], $this->roundPoints($result));
        } finally {
            $this->deleteDungeonRoute($dungeonRoute);
        }
    }

    #[Test]
    public function calculateForRoute_givenNotAvoidingAggro_returnsTheDirectWalk(): void
    {
        // Arrange
        $this->createWalkGraph(self::CORRIDOR_WITH_BYPASS);
        $first = $this->createPackAtCell(0, 0);
        $this->createPackAtCell(20, 0);
        $last         = $this->createPackAtCell(40, 0);
        $dungeonRoute = $this->createDungeonRoute();

        try {
            $this->createKillZone($dungeonRoute, 1, 0, 0, [$first]);
            $this->createKillZone($dungeonRoute, 2, 40, 0, [$last]);

            // Act
            $result = app(KillZonePathServiceInterface::class)->calculateForRoute($dungeonRoute, false, true, false);

            // Assert
            $this->assertSame([[$this->cellPoint(0, 0), $this->cellPoint(40, 0)]], $this->roundPoints($result));
        } finally {
            $this->deleteDungeonRoute($dungeonRoute);
        }
    }

    #[Test]
    public function calculateForRoute_givenPackInTheWayKilledInTheNextPull_returnsTheDirectWalk(): void
    {
        // Arrange - the middle pack is pulled together with the last one, so nothing stands between the pulls
        $this->createWalkGraph(self::CORRIDOR_WITH_BYPASS);
        $first        = $this->createPackAtCell(0, 0);
        $middle       = $this->createPackAtCell(20, 0);
        $last         = $this->createPackAtCell(40, 0);
        $dungeonRoute = $this->createDungeonRoute();

        try {
            $this->createKillZone($dungeonRoute, 1, 0, 0, [$first]);
            $this->createKillZone($dungeonRoute, 2, 40, 0, [$middle, $last]);

            // Act
            $result = app(KillZonePathServiceInterface::class)->calculateForRoute($dungeonRoute, false, true, true);

            // Assert
            $this->assertSame([[$this->cellPoint(0, 0), $this->cellPoint(40, 0)]], $this->roundPoints($result));
        } finally {
            $this->deleteDungeonRoute($dungeonRoute);
        }
    }

    #[Test]
    public function calculateForRoute_givenNoWayAroundThePackInTheWay_returnsTheDirectWalk(): void
    {
        // Arrange - a corridor round a corner, with a pack standing in the corner
        $this->createWalkGraph([[[0, 0], [20, 0], [20, 20]]]);
        $first = $this->createPackAtCell(0, 0);
        $this->createPackAtCell(20, 0);
        $last         = $this->createPackAtCell(20, 20);
        $dungeonRoute = $this->createDungeonRoute();

        try {
            $this->createKillZone($dungeonRoute, 1, 0, 0, [$first]);
            $this->createKillZone($dungeonRoute, 2, 20, 20, [$last]);

            // Act
            $result = app(KillZonePathServiceInterface::class)->calculateForRoute($dungeonRoute, false, true, true);

            // Assert
            $this->assertSame([[
                $this->cellPoint(0, 0),
                $this->cellPoint(20, 0),
                $this->cellPoint(20, 20),
            ]], $this->roundPoints($result));
        } finally {
            $this->deleteDungeonRoute($dungeonRoute);
        }
    }

    /**
     * @param list<list<array{int, int}>> $corridors cell offsets each corridor runs straight between
     */
    private function createWalkGraph(array $corridors): void
    {
        $edgeCounts = [];
        foreach ($corridors as $corners) {
            $cells = [];
            for ($i = 1; $i < count($corners); $i++) {
                [$fromX, $fromY] = $corners[$i - 1];
                [$toX, $toY]     = $corners[$i];
                $steps           = max(abs($toX - $fromX), abs($toY - $fromY));
                for ($step = $i === 1 ? 0 : 1; $step <= $steps; $step++) {
                    $cells[] = [$fromX + intdiv(($toX - $fromX) * $step, $steps), $fromY + intdiv(($toY - $fromY) * $step, $steps)];
                }
            }

            for ($i = 1; $i < count($cells); $i++) {
                $edgeCounts[$this->edgeKey(
                    $this->baseCellX + $cells[$i - 1][0],
                    $this->baseCellY + $cells[$i - 1][1],
                    $this->baseCellX + $cells[$i][0],
                    $this->baseCellY + $cells[$i][1],
                )] = 1;
            }
        }

        WalkGraph::factory()->create([
            'ui_map_id' => self::UI_MAP_ID,
            'cell_size' => self::CELL_SIZE,
            'run_count' => 1,
            'edges'     => WalkGrid::encodeEdgeCounts($edgeCounts),
        ]);
    }

    private function createPackAtCell(int $cellX, int $cellY): Enemy
    {
        $enemyPack = EnemyPack::create([
            'mapping_version_id' => $this->mappingVersion->id,
            'floor_id'           => $this->floor->id,
            'group'              => 1,
            'label'              => 'Kill zone path aggro test pack',
            'teeming'            => null,
            'faction'            => 'any',
            'vertices_json'      => '[]',
        ]);

        $latLng = $this->cellLatLng($cellX, $cellY);

        return Enemy::create([
            'mapping_version_id' => $this->mappingVersion->id,
            'enemy_pack_id'      => $enemyPack->id,
            'floor_id'           => $this->floor->id,
            'npc_id'             => 0,
            'teeming'            => null,
            'faction'            => MapObjectFaction::Any,
            'required'           => true,
            'lat'                => $latLng->getLat(),
            'lng'                => $latLng->getLng(),
        ]);
    }

    private function createDungeonRoute(): DungeonRoute
    {
        return DungeonRoute::factory()->create([
            'dungeon_id'         => $this->floor->dungeon_id,
            'mapping_version_id' => $this->mappingVersion->id,
            'teeming'            => false,
        ]);
    }

    /**
     * @param list<Enemy> $enemies
     */
    private function createKillZone(DungeonRoute $dungeonRoute, int $index, int $cellX, int $cellY, array $enemies): void
    {
        $latLng   = $this->cellLatLng($cellX, $cellY);
        $killZone = KillZone::factory()->create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $this->floor->id,
            'lat'              => $latLng->getLat(),
            'lng'              => $latLng->getLng(),
            'index'            => $index,
        ]);

        foreach ($enemies as $enemy) {
            KillZoneEnemy::create([
                'kill_zone_id' => $killZone->id,
                'enemy_id'     => $enemy->id,
                'npc_id'       => $enemy->npc_id,
                'mdt_id'       => $enemy->mdt_id,
            ]);
        }
    }

    private function deleteDungeonRoute(DungeonRoute $dungeonRoute): void
    {
        KillZoneEnemy::query()->whereIn('kill_zone_id', $dungeonRoute->killZones()->pluck('id'))->delete();
        $dungeonRoute->killZones()->delete();
        $dungeonRoute->delete();
    }

    private function cellLatLng(int $cellX, int $cellY): LatLng
    {
        return app(CoordinatesServiceInterface::class)->calculateMapLocationForIngameLocation(new IngameXY(
            ($this->baseCellX + $cellX + 0.5) * self::CELL_SIZE,
            ($this->baseCellY + $cellY + 0.5) * self::CELL_SIZE,
            $this->floor,
        ));
    }

    /**
     * @return array{lat: float, lng: float, floor_id: int}
     */
    private function cellPoint(int $cellX, int $cellY): array
    {
        $latLng = $this->cellLatLng($cellX, $cellY);

        return ['lat' => round($latLng->getLat(), 4), 'lng' => round($latLng->getLng(), 4), 'floor_id' => $this->floor->id];
    }

    /**
     * @param list<array{points: list<array{lat: float, lng: float, floor_id: int|null}>, transport: bool, from_kill_zone_id: int|null, to_kill_zone_id: int}> $segments
     *
     * @return list<list<array{lat: float, lng: float, floor_id: int|null}>>
     */
    private function roundPoints(array $segments): array
    {
        $result = [];
        foreach ($segments as $segment) {
            $this->assertFalse($segment['transport']);
            $result[] = array_map(static fn(array $point): array => [
                'lat'      => round($point['lat'], 4),
                'lng'      => round($point['lng'], 4),
                'floor_id' => $point['floor_id'],
            ], $segment['points']);
        }

        return $result;
    }
}
