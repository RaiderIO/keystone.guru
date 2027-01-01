<?php

namespace Tests\Feature\App\Models\DungeonRoute;

use App\Logic\Structs\LatLng;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemy;
use App\Models\KillZone\KillZone;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\KillZonePath\KillZonePathServiceInterface;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('DungeonRoute')]
#[Group('DungeonRouteMapContextKillZones')]
#[Group(Tier::FULL)]
final class DungeonRouteMapContextKillZonesTest extends PublicTestCase
{
    use ProvidesDungeon;

    #[Test]
    public function mapContextKillZones_givenFacade_returnsConvertedKillZonesAndLeavesTheRoutesOwnUntouched(): void
    {
        $route = null;

        try {
            // Arrange
            $route = DungeonRoute::factory()->create();
            $this->assertNotNull($route->mappingVersion);
            $route->mappingVersion->facade_enabled = true;
            $floor                                 = $route->dungeon->floors->firstOrFail();
            KillZone::create([
                'dungeon_route_id' => $route->id,
                'floor_id'         => $floor->id,
                'color'            => '#ff0000',
                'index'            => 1,
                'lat'              => -100.0,
                'lng'              => 100.0,
            ]);
            $route->load('killZones');

            $coordinatesService = $this->createStubPublic(CoordinatesServiceInterface::class);
            $coordinatesService->method('convertMapLocationToFacadeMapLocation')
                ->willReturn(new LatLng(-50.0, 50.0, $floor));

            // Act
            $killZones = $route->mapContextKillZones($coordinatesService, true);

            // Assert
            $this->assertEquals(-50.0, $killZones->firstOrFail()->lat);
            $this->assertEquals(50.0, $killZones->firstOrFail()->lng);
            $this->assertEquals(-100.0, $route->killZones->firstOrFail()->lat);
            $this->assertEquals(100.0, $route->killZones->firstOrFail()->lng);
        } finally {
            $route?->delete();
        }
    }

    #[Test]
    public function mapContextKillZones_givenFacadeDisabledMappingVersion_returnsUnconvertedKillZones(): void
    {
        $route = null;

        try {
            // Arrange
            $route = DungeonRoute::factory()->create();
            $this->assertNotNull($route->mappingVersion);
            $route->mappingVersion->facade_enabled = false;
            $floor                                 = $route->dungeon->floors->firstOrFail();
            KillZone::create([
                'dungeon_route_id' => $route->id,
                'floor_id'         => $floor->id,
                'color'            => '#ff0000',
                'index'            => 1,
                'lat'              => -100.0,
                'lng'              => 100.0,
            ]);
            $route->load('killZones');

            $coordinatesService = $this->createStubPublic(CoordinatesServiceInterface::class);
            $coordinatesService->method('convertMapLocationToFacadeMapLocation')
                ->willReturn(new LatLng(-50.0, 50.0, $floor));

            // Act
            $killZones = $route->mapContextKillZones($coordinatesService, true);

            // Assert
            $this->assertCount(1, $killZones);
            $this->assertEquals(-100.0, $killZones->firstOrFail()->lat);
            $this->assertEquals(100.0, $killZones->firstOrFail()->lng);
            $this->assertSame($floor->id, $killZones->firstOrFail()->floor_id);
        } finally {
            $route?->delete();
        }
    }

    #[Test]
    public function mapContextKillZones_givenKillZonePathsCalculatedFirst_runsNoKillZoneQuery(): void
    {
        $route = null;

        try {
            // Arrange
            $route = DungeonRoute::factory()->create();
            $this->assertNotNull($route->mappingVersion);
            foreach ([1, 2] as $index) {
                KillZone::create([
                    'dungeon_route_id' => $route->id,
                    'color'            => '#ff0000',
                    'index'            => $index,
                ]);
            }

            app(KillZonePathServiceInterface::class)->calculateForRoute($route, false, false);

            $killZoneQueries = 0;
            DB::listen(static function (QueryExecuted $query) use (&$killZoneQueries): void {
                if (str_contains($query->sql, 'from `kill_zones`')) {
                    $killZoneQueries++;
                }
            });

            // Act
            $killZones = $route->mapContextKillZones(app(CoordinatesServiceInterface::class), false);

            // Assert
            $this->assertSame(0, $killZoneQueries);
            $this->assertSame([1, 2], $killZones->pluck('index')->all());
        } finally {
            $route?->delete();
        }
    }

    #[Test]
    public function mapContextKillZones_givenKillZonePathsCalculatedFirst_returnsEnemyIdsWithoutReadingTheirNpcs(): void
    {
        $route    = null;
        $killZone = null;

        try {
            // Arrange
            [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: false, minEnemies: 2);
            $enemies                    = Enemy::query()->where('mapping_version_id', $mappingVersion->id)->orderBy('id')->limit(2)->get();
            $route                      = DungeonRoute::factory()->create(['dungeon_id' => $dungeon->id, 'mapping_version_id' => $mappingVersion->id]);
            $killZone                   = KillZone::factory()->withEnemies(...$enemies->all())->create([
                'dungeon_route_id' => $route->id,
                'floor_id'         => null,
                'lat'              => null,
                'lng'              => null,
                'index'            => 1,
            ]);

            $npcQueries = [];
            DB::listen(static function (QueryExecuted $query) use (&$npcQueries): void {
                if (str_contains($query->sql, 'from `npcs`')) {
                    $npcQueries[] = $query->sql;
                }
            });

            // Act
            app(KillZonePathServiceInterface::class)->calculateForRoute($route, false, false);
            $killZones = json_decode($route->mapContextKillZones(app(CoordinatesServiceInterface::class), false)->toJson(), true);

            // Assert
            $this->assertCount(1, $killZones);
            $this->assertEqualsCanonicalizing($enemies->pluck('id')->all(), $killZones[0]['enemies']);
            $this->assertSame([], $npcQueries);
        } finally {
            $killZone?->delete();
            $route?->delete();
        }
    }
}
