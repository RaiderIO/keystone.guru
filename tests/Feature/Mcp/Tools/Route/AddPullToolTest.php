<?php

namespace Tests\Feature\Mcp\Tools\Route;

use App\Logic\Structs\IngameXY;
use App\Logic\Structs\LatLng;
use App\Mcp\Servers\KeystoneGuruServer;
use App\Mcp\Tools\Route\AddPullTool;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemies\EnemySeasonalType;
use App\Models\Enemy;
use App\Models\EnemyPack;
use App\Models\Faction;
use App\Models\KillZone\KillZone;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcClassification;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\WalkGraph\PackReachabilityServiceInterface;
use Illuminate\Support\Collection;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Mcp\McpTestCase;

#[Group('Mcp')]
#[Group('McpAddPull')]
final class AddPullToolTest extends McpTestCase
{
    private const int AWAKENED_NPC_ID = 161124;

    #[Test]
    public function handle_givenPackAndEnemy_addsPullWithEveryPackEnemyAtTheEnd(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute               = $this->createDungeonRoute($user, $dungeon, $mappingVersion);
        [$firstPack, $secondPack]   = $this->getPacksWithEnemies($mappingVersion, 2);
        $this->createPull($dungeonRoute, 1, $firstPack->enemies->pluck('id')->all());
        $looseEnemy = $mappingVersion->enemies()->where(self::alwaysPullable(...))->whereNull('enemy_pack_id')->first()
            ?? $mappingVersion->enemies()->where(self::alwaysPullable(...))->whereNotIn('enemy_pack_id', [$firstPack->id, $secondPack->id])->firstOrFail();
        // A total no pull adds up to, so that only a recalculation makes it right
        DungeonRoute::query()->whereKey($dungeonRoute->id)->update(['enemy_forces' => 99999]);

        // Act
        $response = KeystoneGuruServer::tool(AddPullTool::class, [
            'route'     => $dungeonRoute->public_key,
            'pack_ids'  => [$secondPack->id],
            'enemy_ids' => [$looseEnemy->id],
            'color'     => '#123456',
        ]);

        // Assert
        $response->assertHasNoErrors();
        $expectedEnemyIds = $secondPack->enemies->pluck('id')->push($looseEnemy->id)->sort()->values()->all();

        /** @var KillZone $killZone */
        $killZone = $dungeonRoute->killZones()->where('index', 2)->firstOrFail();
        $this->assertSame('#123456', $killZone->color);
        $this->assertEqualsCanonicalizing($expectedEnemyIds, $killZone->killZoneEnemies()->pluck('enemy_id')->map(static fn($id) => (int)$id)->all());

        $pull = $this->structuredContent($response)['pull'];
        $this->assertSame($killZone->id, $pull['id']);
        $this->assertSame(2, $pull['index']);
        $this->assertSame($expectedEnemyIds, $pull['enemy_ids']);

        $this->assertDatabaseHas('dungeon_routes', ['id' => $dungeonRoute->id, 'enemy_forces' => $dungeonRoute->getEnemyForces()]);
    }

    /**
     * @param array<int, array{int, string}> $pulls The index and color of each pull, in the order they were added.
     */
    #[Test]
    #[DataProvider('lastPullColorProvider')]
    public function handle_givenNoColor_contrastsWithTheLastPull(array $pulls, bool $expectedDark): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute               = $this->createDungeonRoute($user, $dungeon, $mappingVersion);
        [$pack]                     = $this->getPacksWithEnemies($mappingVersion, 1);
        foreach ($pulls as [$index, $color]) {
            $this->createPull($dungeonRoute, $index, [], $color);
        }

        // Act
        $response = KeystoneGuruServer::tool(AddPullTool::class, [
            'route'    => $dungeonRoute->public_key,
            'pack_ids' => [$pack->id],
        ]);

        // Assert
        $response->assertHasNoErrors();
        $killZone = KillZone::query()->whereKey($this->structuredContent($response)['pull']['id'])->firstOrFail();
        $this->assertSame($expectedDark, isHexColorDark($killZone->color), sprintf('The new pull is %s', $killZone->color));
    }

    /**
     * @return array<string, array{array<int, array{int, string}>, bool}>
     */
    public static function lastPullColorProvider(): array
    {
        return [
            'dark last pull'                        => [[[1, '#ffffff'], [2, '#000000']], false],
            'light last pull'                       => [[[1, '#000000'], [2, '#ffffff']], true],
            'dark last pull that shares its index'  => [[[1, '#ffffff'], [2, '#ffffff'], [2, '#000000']], false],
            'light last pull that shares its index' => [[[1, '#000000'], [2, '#000000'], [2, '#ffffff']], true],
        ];
    }

    #[Test]
    public function handle_givenPlainUser_returnsThePacksReachableWithEveryPulledEnemyKilled(): void
    {
        // Arrange
        // The tool hands over the packs on the pull's floor, so a pack whose enemies sit on another floor than the pack is left out
        [$dungeon, $mappingVersion] = $this->findPackDungeon(resolve: fn(Dungeon $dungeon, MappingVersion $mappingVersion) => $this->queryPacksWithEnemies($mappingVersion, 3)
            ->every(static fn(EnemyPack $enemyPack) => $enemyPack->enemies->every(static fn(Enemy $enemy) => $enemy->floor_id === $enemyPack->floor_id)) ?: null);
        $user                                 = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute                         = $this->createDungeonRoute($user, $dungeon, $mappingVersion);
        [$firstPack, $secondPack, $thirdPack] = $this->getPacksWithEnemies($mappingVersion, 3);
        $this->createPull($dungeonRoute, 1, $firstPack->enemies->pluck('id')->all());

        $coordinatesService = app(CoordinatesServiceInterface::class);
        $secondPack->enemies->load('floor');
        $expectedFloorId = $secondPack->enemies->countBy('floor_id')->sortDesc()->keys()->firstOrFail();
        $floorEnemies    = $secondPack->enemies->where('floor_id', $expectedFloorId);
        $expectedXYs     = $floorEnemies->map(static fn(Enemy $enemy) => $coordinatesService->calculateIngameLocationForMapLocation(
            new LatLng($enemy->lat, $enemy->lng, $enemy->floor),
        ));

        $captured = [];
        $this->mock(PackReachabilityServiceInterface::class, static function (MockInterface $mock) use (&$captured, $thirdPack) {
            $mock->shouldReceive('getReachablePacksFrom')->once()->andReturnUsing(
                static function (IngameXY $from, Collection $enemyPacks, Collection $standingEnemies) use (&$captured, $thirdPack) {
                    $captured = ['from' => $from, 'enemyPacks' => $enemyPacks, 'standingEnemies' => $standingEnemies];

                    return [
                        ['enemy_pack_id' => $thirdPack->id, 'distance' => 33.5, 'unverified' => true, 'detour_ratio' => null],
                        ['enemy_pack_id' => $thirdPack->id + 1, 'distance' => 80.5, 'unverified' => false, 'detour_ratio' => 1.8],
                    ];
                },
            );
        });

        // Act
        $response = KeystoneGuruServer::tool(AddPullTool::class, [
            'route'    => $dungeonRoute->public_key,
            'pack_ids' => [$secondPack->id],
        ]);

        // Assert
        $response->assertHasNoErrors();
        $content = $this->structuredContent($response);
        $this->assertTrue($content['aggro_aware'] ?? false);
        $this->assertSame([
            ['id' => $thirdPack->id, 'distance' => 33.5, 'unverified' => true],
            ['id' => $thirdPack->id + 1, 'distance' => 80.5, 'detour_ratio' => 1.8],
        ], $content['reachable_packs']);

        /** @var array{from: IngameXY, enemyPacks: Collection<int, EnemyPack>, standingEnemies: Collection<int, Enemy>} $captured */
        $this->assertNotNull($captured['from']->getFloor());
        $this->assertSame($expectedFloorId, $captured['from']->getFloor()->id);
        $this->assertEqualsWithDelta($expectedXYs->avg(static fn(IngameXY $xy) => $xy->getX()), $captured['from']->getX(), 0.01);
        $this->assertEqualsWithDelta($expectedXYs->avg(static fn(IngameXY $xy) => $xy->getY()), $captured['from']->getY(), 0.01);

        $standingEnemyIds = $captured['standingEnemies']->pluck('id')->all();
        $this->assertContains($thirdPack->enemies->firstOrFail()->id, $standingEnemyIds);
        foreach ($firstPack->enemies->merge($secondPack->enemies) as $pulledEnemy) {
            $this->assertNotContains($pulledEnemy->id, $standingEnemyIds);
        }

        /** @var EnemyPack|null $secondPackOutput */
        $secondPackOutput = $captured['enemyPacks']->firstWhere('id', $secondPack->id);
        $this->assertNotNull($secondPackOutput);
        $this->assertTrue($secondPackOutput->enemies->isEmpty());
    }

    #[Test]
    #[DataProvider('enemyFactionProvider')]
    public function handle_givenFactionOnlyEnemy_blocksReachabilityOnlyWithTheRoutesFaction(string $enemyFaction, bool $expectedStanding): void
    {
        // Arrange - a Horde route
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute               = $this->createDungeonRoute($user, $dungeon, $mappingVersion);
        $dungeonRoute->update(['faction_id' => Faction::ALL[Faction::FACTION_HORDE]]);
        [$pulledPack, $standingPack] = $this->getPacksWithEnemies($mappingVersion, 2);
        /** @var Enemy $factionEnemy */
        $factionEnemy    = $standingPack->enemies->firstOrFail();
        $originalFaction = $factionEnemy->faction;
        Enemy::query()->whereKey($factionEnemy->id)->update(['faction' => $enemyFaction]);

        $standingEnemyIds = null;
        $this->mock(PackReachabilityServiceInterface::class, static function (MockInterface $mock) use (&$standingEnemyIds) {
            $mock->shouldReceive('getReachablePacksFrom')->once()->andReturnUsing(
                static function (IngameXY $from, Collection $enemyPacks, Collection $standingEnemies) use (&$standingEnemyIds) {
                    $standingEnemyIds = $standingEnemies->pluck('id')->all();

                    return [];
                },
            );
        });

        try {
            // Act
            $response = KeystoneGuruServer::tool(AddPullTool::class, [
                'route'    => $dungeonRoute->public_key,
                'pack_ids' => [$pulledPack->id],
            ]);

            // Assert
            $response->assertHasNoErrors();
            $this->assertIsArray($standingEnemyIds);
            $this->assertSame($expectedStanding, in_array($factionEnemy->id, $standingEnemyIds, true));
        } finally {
            Enemy::query()->whereKey($factionEnemy->id)->update(['faction' => $originalFaction]);
        }
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function enemyFactionProvider(): array
    {
        return [
            'own faction'   => [Faction::FACTION_HORDE, true],
            'other faction' => [Faction::FACTION_ALLIANCE, false],
        ];
    }

    #[Test]
    public function handle_givenSomeoneElsesRoute_returnsRouteNotFoundAndAddsNothing(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $owner                      = $this->createUser();
        $dungeonRoute               = $this->createDungeonRoute($owner, $dungeon, $mappingVersion);
        [$pack]                     = $this->getPacksWithEnemies($mappingVersion, 1);
        $this->actingAsMcpUser($this->createUser());

        // Act
        $response = KeystoneGuruServer::tool(AddPullTool::class, [
            'route'    => $dungeonRoute->public_key,
            'pack_ids' => [$pack->id],
        ]);

        // Assert
        $response->assertHasErrors([__('mcp.error.route_not_found', ['route' => $dungeonRoute->public_key])]);
        $this->assertSame(0, $dungeonRoute->killZones()->count());
    }

    #[Test]
    public function handle_givenPackOfAnotherMapping_returnsUnknownPackIds(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute               = $this->createDungeonRoute($user, $dungeon, $mappingVersion);
        $foreignEnemy               = Enemy::query()
            ->where('mapping_version_id', '<>', $mappingVersion->id)
            ->whereNotNull('enemy_pack_id')
            ->firstOrFail();

        // Act
        $response = KeystoneGuruServer::tool(AddPullTool::class, [
            'route'    => $dungeonRoute->public_key,
            'pack_ids' => [$foreignEnemy->enemy_pack_id],
        ]);

        // Assert
        $response->assertHasErrors([__('mcp.error.unknown_pack_ids', ['ids' => $foreignEnemy->enemy_pack_id])]);
        $this->assertSame(0, $dungeonRoute->killZones()->count());
    }

    #[Test]
    public function handle_givenEnemyOfAnotherMapping_returnsUnknownEnemyIds(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute               = $this->createDungeonRoute($user, $dungeon, $mappingVersion);
        $foreignEnemy               = Enemy::query()->where('mapping_version_id', '<>', $mappingVersion->id)->firstOrFail();

        // Act
        $response = KeystoneGuruServer::tool(AddPullTool::class, [
            'route'     => $dungeonRoute->public_key,
            'enemy_ids' => [$foreignEnemy->id],
        ]);

        // Assert
        $response->assertHasErrors([__('mcp.error.unknown_enemy_ids', ['ids' => $foreignEnemy->id])]);
        $this->assertSame(0, $dungeonRoute->killZones()->count());
    }

    #[Test]
    public function handle_givenMdtPlaceholderEnemy_returnsUnknownEnemyIds(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute               = $this->createDungeonRoute($user, $dungeon, $mappingVersion);
        [$pack]                     = $this->getPacksWithEnemies($mappingVersion, 1);
        /** @var Enemy $placeholder */
        $placeholder          = $pack->enemies->firstOrFail();
        $originalSeasonalType = $placeholder->seasonal_type;
        $placeholder->update(['seasonal_type' => EnemySeasonalType::MdtPlaceholder]);

        try {
            // Act
            $response = KeystoneGuruServer::tool(AddPullTool::class, [
                'route'     => $dungeonRoute->public_key,
                'enemy_ids' => [$placeholder->id],
            ]);

            // Assert
            $response->assertHasErrors([__('mcp.error.unknown_enemy_ids', ['ids' => $placeholder->id])]);
            $this->assertSame(0, $dungeonRoute->killZones()->count());
        } finally {
            Enemy::query()->whereKey($placeholder->id)->update(['seasonal_type' => $originalSeasonalType]);
        }
    }

    #[Test]
    public function handle_givenPackWithMdtPlaceholder_pullsOnlyThePullableEnemies(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute               = $this->createDungeonRoute($user, $dungeon, $mappingVersion);
        [$pack]                     = $this->getPacksWithEnemies($mappingVersion, 1, 2);
        /** @var Enemy $placeholder */
        $placeholder          = $pack->enemies->firstOrFail();
        $originalSeasonalType = $placeholder->seasonal_type;
        $placeholder->update(['seasonal_type' => EnemySeasonalType::MdtPlaceholder]);

        try {
            // Act
            $response = KeystoneGuruServer::tool(AddPullTool::class, [
                'route'    => $dungeonRoute->public_key,
                'pack_ids' => [$pack->id],
            ]);

            // Assert
            $response->assertHasNoErrors();
            $pulledEnemyIds = $this->structuredContent($response)['pull']['enemy_ids'];
            $this->assertSame($pack->enemies->where('id', '<>', $placeholder->id)->pluck('id')->sort()->values()->all(), $pulledEnemyIds);
        } finally {
            Enemy::query()->whereKey($placeholder->id)->update(['seasonal_type' => $originalSeasonalType]);
        }
    }

    #[Test]
    public function handle_givenPackOfOnlyMdtPlaceholders_returnsUnknownPackIds(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute               = $this->createDungeonRoute($user, $dungeon, $mappingVersion);
        [$pack]                     = $this->getPacksWithEnemies($mappingVersion, 1);
        $originalSeasonalTypes      = $pack->enemies->pluck('seasonal_type', 'id')->all();
        Enemy::query()->whereIn('id', array_keys($originalSeasonalTypes))->update(['seasonal_type' => EnemySeasonalType::MdtPlaceholder]);

        try {
            // Act
            $response = KeystoneGuruServer::tool(AddPullTool::class, [
                'route'    => $dungeonRoute->public_key,
                'pack_ids' => [$pack->id],
            ]);

            // Assert
            $response->assertHasErrors([__('mcp.error.unknown_pack_ids', ['ids' => $pack->id])]);
            $this->assertSame(0, $dungeonRoute->killZones()->count());
        } finally {
            foreach ($originalSeasonalTypes as $enemyId => $seasonalType) {
                Enemy::query()->whereKey($enemyId)->update(['seasonal_type' => $seasonalType]);
            }
        }
    }

    #[Test]
    public function handle_givenSeasonalEnemyWithoutItsAffix_returnsUnknownEnemyIds(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute               = $this->createDungeonRoute($user, $dungeon, $mappingVersion);
        [$pack]                     = $this->getPacksWithEnemies($mappingVersion, 1);
        /** @var Enemy $encryptedEnemy */
        $encryptedEnemy       = $pack->enemies->firstOrFail();
        $originalSeasonalType = $encryptedEnemy->seasonal_type;
        $encryptedEnemy->update(['seasonal_type' => EnemySeasonalType::Encrypted]);

        try {
            // Act
            $response = KeystoneGuruServer::tool(AddPullTool::class, [
                'route'     => $dungeonRoute->public_key,
                'enemy_ids' => [$encryptedEnemy->id],
            ]);

            // Assert
            $response->assertHasErrors([__('mcp.error.unknown_enemy_ids', ['ids' => $encryptedEnemy->id])]);
            $this->assertSame(0, $dungeonRoute->killZones()->count());
        } finally {
            Enemy::query()->whereKey($encryptedEnemy->id)->update(['seasonal_type' => $originalSeasonalType]);
        }
    }

    #[Test]
    #[DataProvider('awakenedEnemyPulledProvider')]
    public function handle_givenAwakenedEnemyInTheLastBossPack_refusesItAsUnknownOnlyWhileUnpulled(bool $isPulled): void
    {
        // Arrange
        [$dungeon, $mappingVersion]       = $this->findPackDungeon();
        $user                             = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute                     = $this->createDungeonRoute($user, $dungeon, $mappingVersion);
        [$pack]                           = $this->getPacksWithEnemies($mappingVersion, 1, 2);
        [$awakenedEnemy, $finalBossEnemy] = [self::itemAt($pack->enemies, 0), self::itemAt($pack->enemies, 1)];
        $this->assertNotNull(Npc::find(self::AWAKENED_NPC_ID), 'The awakened NPC is not seeded');
        $finalBossNpcId = Npc::query()
            ->where('classification_id', NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_FINAL_BOSS])
            ->value('id');
        $originalNpcIds = [$awakenedEnemy->id => $awakenedEnemy->npc_id, $finalBossEnemy->id => $finalBossEnemy->npc_id];
        Enemy::query()->whereKey($awakenedEnemy->id)->update(['npc_id' => self::AWAKENED_NPC_ID]);
        Enemy::query()->whereKey($finalBossEnemy->id)->update(['npc_id' => $finalBossNpcId]);

        try {
            if ($isPulled) {
                $this->createPull($dungeonRoute, 1, [$awakenedEnemy->id]);
            }

            // Act
            $response = KeystoneGuruServer::tool(AddPullTool::class, [
                'route'     => $dungeonRoute->public_key,
                'enemy_ids' => [$awakenedEnemy->id],
            ]);

            // Assert
            $response->assertHasErrors([$isPulled
                ? sprintf('%d => 1', $awakenedEnemy->id)
                : __('mcp.error.unknown_enemy_ids', ['ids' => $awakenedEnemy->id])]);
            $this->assertSame($isPulled ? 1 : 0, $dungeonRoute->killZones()->count());
        } finally {
            foreach ($originalNpcIds as $enemyId => $npcId) {
                Enemy::query()->whereKey($enemyId)->update(['npc_id' => $npcId]);
            }
        }
    }

    /** @return array<string, array{0: bool}> */
    public static function awakenedEnemyPulledProvider(): array
    {
        return [
            'unpulled' => [false],
            'pulled'   => [true],
        ];
    }

    #[Test]
    #[DataProvider('previousPullColorProvider')]
    public function handle_givenNoColor_picksAColorOfTheOtherShadeThanThePreviousPull(string $previousPullColor, bool $expectedDark): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute               = $this->createDungeonRoute($user, $dungeon, $mappingVersion);
        [$firstPack, $secondPack]   = $this->getPacksWithEnemies($mappingVersion, 2);
        $this->createPull($dungeonRoute, 1, $firstPack->enemies->pluck('id')->all(), $previousPullColor);

        // Act
        $response = KeystoneGuruServer::tool(AddPullTool::class, [
            'route'    => $dungeonRoute->public_key,
            'pack_ids' => [$secondPack->id],
        ]);

        // Assert
        $response->assertHasNoErrors();
        $color = $this->structuredContent($response)['pull']['color'];
        $this->assertSame($expectedDark, isHexColorDark($color), sprintf('%s after %s', $color, $previousPullColor));
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public static function previousPullColorProvider(): array
    {
        return [
            'after a dark pull'  => ['#000000', false],
            'after a light pull' => ['#ffffff', true],
        ];
    }

    #[Test]
    public function handle_givenEnemyAlreadyInAnotherPull_refusesThePull(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute               = $this->createDungeonRoute($user, $dungeon, $mappingVersion);
        [$pack]                     = $this->getPacksWithEnemies($mappingVersion, 1);
        $pulledEnemy                = $pack->enemies->firstOrFail();
        $this->createPull($dungeonRoute, 1, [$pulledEnemy->id]);

        // Act
        $response = KeystoneGuruServer::tool(AddPullTool::class, [
            'route'    => $dungeonRoute->public_key,
            'pack_ids' => [$pack->id],
        ]);

        // Assert
        $response->assertHasErrors([sprintf('%d => 1', $pulledEnemy->id)]);
        $this->assertSame(1, $dungeonRoute->killZones()->count());
    }

    #[Test]
    public function handle_givenRateLimitReached_refusesThePull(): void
    {
        // Arrange
        config(['keystoneguru.api.mcp.edit_pull_per_hour' => 1]);
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute               = $this->createDungeonRoute($user, $dungeon, $mappingVersion);
        [$firstPack, $secondPack]   = $this->getPacksWithEnemies($mappingVersion, 2);
        KeystoneGuruServer::tool(AddPullTool::class, ['route' => $dungeonRoute->public_key, 'pack_ids' => [$firstPack->id]])
            ->assertHasNoErrors();

        // Act
        $response = KeystoneGuruServer::tool(AddPullTool::class, ['route' => $dungeonRoute->public_key, 'pack_ids' => [$secondPack->id]]);

        // Assert
        $response->assertHasErrors(['Too many requests']);
        $this->assertSame(1, $dungeonRoute->killZones()->count());
    }
}
