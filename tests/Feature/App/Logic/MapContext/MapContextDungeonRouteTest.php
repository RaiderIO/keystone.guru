<?php

namespace Tests\Feature\App\Logic\MapContext;

use App\Logic\MapContext\Map\MapContextDungeonRoute;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteEnemyRaidMarker;
use App\Models\Enemy;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\RaidMarker;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\KillZonePath\KillZonePathServiceInterface;
use App\Service\MapContext\MapContextServiceInterface;
use App\Service\Npc\NpcWorthScoreServiceInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('MapContext')]
#[Group(Tier::FULL)]
final class MapContextDungeonRouteTest extends PublicTestCase
{
    use ProvidesDungeon;

    /**
     * Guards #4538: the mdt export endpoint is gated on a signature minted here at page render,
     * because a session-based gate cannot work - embeds are rendered in third party iframes and
     * receive no cookies at all (#4532). If these urls stop being minted, or stop validating, Copy
     * MDT breaks everywhere.
     */
    #[Test]
    public function toArray_givenDungeonRoute_emitsSignedMdtExportUrlsThatValidate(): void
    {
        // Arrange
        $dungeonRoute = $this->createDungeonRoute();

        try {
            // Act
            $mapContext = app(MapContextServiceInterface::class)
                ->createMapContextDungeonRoute($dungeonRoute, MapFacadeStyle::SplitFloors, false)
                ->toArray();

            // Assert
            foreach (['mdtExportUrl', 'mdtExportUrlUncached'] as $key) {
                $this->assertArrayHasKey($key, $mapContext);
                $this->assertStringContainsString($dungeonRoute->public_key, $mapContext[$key]);
                $this->assertTrue(
                    URL::hasValidSignature($this->requestFor($mapContext[$key]), absolute: false),
                    sprintf('%s did not carry a valid relative signature', $key),
                );
            }
        } finally {
            $dungeonRoute->delete();
        }
    }

    /**
     * The two urls differ only in useCache, which is part of the signed query string - that is what
     * stops a viewer from flipping the cheap cached export into the expensive uncached one the map
     * editor uses.
     */
    #[Test]
    public function toArray_givenDungeonRoute_emitsDistinctCachedAndUncachedMdtExportUrls(): void
    {
        // Arrange
        $dungeonRoute = $this->createDungeonRoute();

        try {
            // Act
            $mapContext = app(MapContextServiceInterface::class)
                ->createMapContextDungeonRoute($dungeonRoute, MapFacadeStyle::SplitFloors, false)
                ->toArray();

            // Assert
            $this->assertStringContainsString('useCache=1', $mapContext['mdtExportUrl']);
            $this->assertStringContainsString('useCache=0', $mapContext['mdtExportUrlUncached']);
            $this->assertNotSame($mapContext['mdtExportUrl'], $mapContext['mdtExportUrlUncached']);
        } finally {
            $dungeonRoute->delete();
        }
    }

    /**
     * The map hides the enemies of every other affix with these: without them, a route of an old season misses enemies.
     */
    #[Test]
    #[DataProvider('toArray_givenRouteOfAnOldAffix_emitsTeemingAndSeasonalIndex_DataProvider')]
    public function toArray_givenRouteOfAnOldAffix_emitsTeemingAndSeasonalIndex(bool $teeming, int $seasonalIndex): void
    {
        // Arrange
        $dungeonRoute = $this->createDungeonRoute();
        $dungeonRoute->update(['teeming' => $teeming, 'seasonal_index' => $seasonalIndex]);

        try {
            // Act
            $mapContext = app(MapContextServiceInterface::class)
                ->createMapContextDungeonRoute(self::freshModel($dungeonRoute), MapFacadeStyle::SplitFloors, false)
                ->toArray();

            // Assert
            $this->assertSame($teeming, $mapContext['teeming']);
            $this->assertSame($seasonalIndex, $mapContext['seasonalIndex']);
        } finally {
            $dungeonRoute->delete();
        }
    }

    /**
     * @return array<string, array{bool, int}>
     */
    public static function toArray_givenRouteOfAnOldAffix_emitsTeemingAndSeasonalIndex_DataProvider(): array
    {
        return [
            'teeming, first week'      => [true, 0],
            'not teeming, second week' => [false, 1],
        ];
    }

    #[Test]
    public function toArray_givenEnemyWithRaidMarker_emitsRaidMarkerKey(): void
    {
        // Arrange
        $dungeonRoute = $this->createDungeonRoute();
        /** @var Enemy $enemy */
        $enemy = Enemy::query()
            ->where('mapping_version_id', $dungeonRoute->mapping_version_id)
            ->orderBy('id')
            ->firstOrFail();
        DungeonRouteEnemyRaidMarker::create([
            'dungeon_route_id' => $dungeonRoute->id,
            'raid_marker_id'   => RaidMarker::ALL[RaidMarker::RAID_MARKER_SKULL],
            'npc_id'           => $enemy->getMdtNpcId(),
            'mdt_id'           => $enemy->mdt_id,
            'enemy_id'         => $enemy->id,
        ]);

        try {
            // Act
            $mapContext = app(MapContextServiceInterface::class)
                ->createMapContextDungeonRoute(self::freshModel($dungeonRoute), MapFacadeStyle::SplitFloors, false)
                ->toArray();

            // Assert
            /** @var Collection<int, array<string, mixed>> $enemyRaidMarkers */
            $enemyRaidMarkers = $mapContext['enemyRaidMarkers'];
            $this->assertSame([
                [
                    'enemy_id'        => $enemy->id,
                    'raid_marker_key' => RaidMarker::RAID_MARKER_SKULL,
                ],
            ], $enemyRaidMarkers->toArray());
        } finally {
            DungeonRouteEnemyRaidMarker::query()->where('dungeon_route_id', $dungeonRoute->id)->delete();
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function toArray_givenUnsanitisedDescription_emitsSanitisedDescription(): void
    {
        // Arrange
        $dungeonRoute = $this->createDungeonRoute();
        $dungeonRoute->update(['description' => 'Pull left<img src=x onerror="alert(1)"><b onclick="alert(1)">now</b>']);

        try {
            // Act
            $mapContext = app(MapContextServiceInterface::class)
                ->createMapContextDungeonRoute(self::freshModel($dungeonRoute), MapFacadeStyle::SplitFloors, false)
                ->toArray();

            // Assert
            $this->assertSame('Pull left<b>now</b>', $mapContext['description']);
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    #[DataProvider('toArray_givenFacadeStyle_returnsKillZonePathsOnlyFacadeConvertedWhenFacadeEnabled_dataProvider')]
    public function toArray_givenFacadeStyle_returnsKillZonePathsOnlyFacadeConvertedWhenFacadeEnabled(bool $facadeEnabled): void
    {
        // Arrange
        $dungeonRoute = $this->createDungeonRoute();
        $this->assertNotNull($dungeonRoute->mappingVersion);
        $dungeonRoute->mappingVersion->facade_enabled = $facadeEnabled;

        try {
            $killZonePathService = $this->createMockPublic(KillZonePathServiceInterface::class);
            $killZonePathService->expects($this->once())
                ->method('calculateForRoute')
                ->with($dungeonRoute, $facadeEnabled, false)
                ->willReturn([]);

            $mapContext = new MapContextDungeonRoute(
                app(CacheServiceInterface::class),
                app(CoordinatesServiceInterface::class),
                $killZonePathService,
                $dungeonRoute,
                MapFacadeStyle::Facade,
                false,
            );

            // Act
            $result = $mapContext->toArray();

            // Assert
            $this->assertSame([], $result['killZonePaths']);
        } finally {
            $dungeonRoute->delete();
        }
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function toArray_givenFacadeStyle_returnsKillZonePathsOnlyFacadeConvertedWhenFacadeEnabled_dataProvider(): array
    {
        return [
            'facade disabled mapping version' => [false],
            'facade enabled mapping version'  => [true],
        ];
    }

    #[Test]
    #[DataProvider('toArray_givenFollowKillZonePathWalkGraph_dataProvider')]
    public function toArray_givenFollowKillZonePathWalkGraph_passesItToTheKillZonePathService(bool $followKillZonePathWalkGraph): void
    {
        // Arrange
        $dungeonRoute = $this->createDungeonRoute();

        try {
            $killZonePathService = $this->createMockPublic(KillZonePathServiceInterface::class);
            $killZonePathService->expects($this->once())
                ->method('calculateForRoute')
                ->with($dungeonRoute, $this->anything(), $followKillZonePathWalkGraph)
                ->willReturn([]);

            $mapContext = new MapContextDungeonRoute(
                app(CacheServiceInterface::class),
                app(CoordinatesServiceInterface::class),
                $killZonePathService,
                $dungeonRoute,
                MapFacadeStyle::SplitFloors,
                $followKillZonePathWalkGraph,
            );

            // Act
            $result = $mapContext->toArray();

            // Assert
            $this->assertSame([], $result['killZonePaths']);
        } finally {
            $dungeonRoute->delete();
        }
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function toArray_givenFollowKillZonePathWalkGraph_dataProvider(): array
    {
        return [
            'straight' => [false],
            'walked'   => [true],
        ];
    }

    #[Test]
    public function toArray_givenWorthScoresOfTheDungeon_emitsThemForTheEnemyTooltip(): void
    {
        // Arrange
        // A route on an older mapping version, so the scores must follow the route's version and not the current one
        $dungeon             = Dungeon::query()->where('active', true)->has('mappingVersions', '>', 1)->firstOrFail();
        $olderMappingVersion = $dungeon->mappingVersions()
            ->whereKeyNot($dungeon->getCurrentMappingVersionOrDefault(null)?->id)
            ->firstOrFail();
        $dungeonRoute = DungeonRoute::factory()->create([
            'expires_at'         => null,
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $olderMappingVersion->id,
        ]);
        $npcWorthScores = [
            123 => [['key_level_min' => 7, 'key_level_max' => 11, 'run_count' => 10, 'score' => 1.2, 'kill_rate' => 0.8, 'wipe_rate' => null]],
        ];
        $npcWorthScoreService = $this->createMock(NpcWorthScoreServiceInterface::class);
        $npcWorthScoreService->expects($this->once())
            ->method('getMapContextScores')
            ->with(
                $this->callback(static fn($dungeon) => $dungeon->id === $dungeonRoute->dungeon_id),
                $this->callback(static fn($mappingVersion) => $mappingVersion->id === $dungeonRoute->mapping_version_id),
            )
            ->willReturn($npcWorthScores);
        $this->app->instance(NpcWorthScoreServiceInterface::class, $npcWorthScoreService);

        try {
            // Act
            $mapContext = app(MapContextServiceInterface::class)
                ->createMapContextDungeonRoute($dungeonRoute, MapFacadeStyle::SplitFloors, false)
                ->toArray();

            // Assert
            $this->assertSame($npcWorthScores, $mapContext['npcWorthScores'] ?? null);
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function toArray_givenNoWorthScores_leavesTheKeyOut(): void
    {
        // Arrange
        $dungeonRoute         = $this->createDungeonRoute();
        $npcWorthScoreService = $this->createStub(NpcWorthScoreServiceInterface::class);
        $npcWorthScoreService->method('getMapContextScores')->willReturn([]);
        $this->app->instance(NpcWorthScoreServiceInterface::class, $npcWorthScoreService);

        try {
            // Act
            $mapContext = app(MapContextServiceInterface::class)
                ->createMapContextDungeonRoute($dungeonRoute, MapFacadeStyle::SplitFloors, false)
                ->toArray();

            // Assert
            $this->assertArrayHasKey('visibleFloors', $mapContext);
            $this->assertArrayNotHasKey('npcWorthScores', $mapContext);
        } finally {
            $dungeonRoute->delete();
        }
    }

    private function createDungeonRoute(): DungeonRoute
    {
        [$dungeon, $mappingVersion] = $this->findDungeon(challengeMode: true);

        return DungeonRoute::factory()->create([
            'expires_at'         => null,
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);
    }

    /**
     * The map context mints relative urls, which hasValidSignature() can only check against a
     * Request - so rebuild one the way the framework would for that path.
     */
    private function requestFor(string $relativeUrl): Request
    {
        return Request::create($relativeUrl);
    }
}
