<?php

namespace Tests\Feature\App\Service\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAffixGroup;
use App\Models\Expansion;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Models\Season;
use App\Models\User;
use App\Service\Season\SeasonServiceInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\Tier\Tier;

#[Group('DungeonRouteSaveService')]
#[Group(Tier::FULL)]
final class DungeonRouteSaveServiceSaveTemporaryTest extends DungeonRouteSaveServiceTestCase
{
    use CreatesDungeon;

    /**
     * @return Stub&SeasonServiceInterface
     */
    private function noSeasonService(): Stub
    {
        $seasonService = $this->createStubPublic(SeasonServiceInterface::class);
        $seasonService->method('getCurrentSeason')->willReturn(null);
        $seasonService->method('getMostRecentSeasonForDungeon')->willReturn(null);

        return $seasonService;
    }

    #[Test]
    public function saveTemporary_givenValidDungeonId_returnsTrueAndSetsExpiresAt(): void
    {
        // Arrange
        $dungeon   = $this->getRetailDungeon();
        $service   = $this->buildService(seasonService: $this->noSeasonService());
        $route     = new DungeonRoute();
        $validated = ['dungeon_id' => $dungeon->id];

        try {
            // Act
            $result = $service->saveTemporary($route, $validated, null, GameVersion::getUserOrDefaultGameVersion(null));

            // Assert
            $this->assertTrue($result);
            $this->assertNotNull($route->expires_at);
            $this->assertTrue(
                $route->expires_at->isFuture(),
                sprintf('Expected expires_at to be in the future, got: %s', $route->expires_at),
            );
            $this->assertNotEmpty($route->public_key);
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
    }

    #[Test]
    public function saveTemporary_givenValidDungeonId_setsHardcodedFields(): void
    {
        // Arrange
        $dungeon   = $this->getRetailDungeon();
        $service   = $this->buildService(seasonService: $this->noSeasonService());
        $route     = new DungeonRoute();
        $validated = ['dungeon_id' => $dungeon->id];

        try {
            // Act
            $service->saveTemporary($route, $validated, null, GameVersion::getUserOrDefaultGameVersion(null));

            // Assert
            $this->assertEquals(1, $route->faction_id, 'Temporary routes must have faction_id = 1');
            $this->assertFalse((bool)$route->teeming, 'Temporary routes must have teeming = false');
            $this->assertEquals(0, $route->seasonal_index, 'Temporary routes must have seasonal_index = 0');
            $this->assertEmpty($route->pull_gradient, 'Temporary routes must have empty pull_gradient');
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
    }

    #[Test]
    public function saveTemporary_givenActiveSeason_ensuresAffixGroup(): void
    {
        // Arrange
        $dungeon = $this->getRetailDungeon();
        $season  = Season::with('affixGroups.affixes')->find(Season::SEASON_TWW_S3);
        $this->assertNotNull($season, 'Season TWW S3 must exist in the database');

        $seasonService = $this->createStubPublic(SeasonServiceInterface::class);
        $seasonService->method('getCurrentSeason')->willReturn($season);

        $service   = $this->buildService(seasonService: $seasonService);
        $route     = new DungeonRoute();
        $validated = ['dungeon_id' => $dungeon->id];

        try {
            // Act
            $result = $service->saveTemporary($route, $validated, null, GameVersion::getUserOrDefaultGameVersion(null));

            // Assert
            $this->assertTrue($result);
            $this->assertEquals($season->id, $route->season_id, 'Temporary route must adopt the active season');
            $this->assertGreaterThanOrEqual(
                1,
                DungeonRouteAffixGroup::where('dungeon_route_id', $route->id)->count(),
                'An active season must result in a default affix group being ensured',
            );
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
    }

    /**
     * @param array{0: int|null, 1: int|null, 2: int|null, 3: int} $expected Level min, level max, season id and number of affix groups.
     */
    #[Test]
    #[DataProvider('seasonMembershipDataProvider')]
    public function saveTemporary_givenKeyLevels_storesASeasonOnlyForADungeonOfASeason(bool $hasBeenInSeason, array $expected): void
    {
        // Arrange
        $dungeon       = $hasBeenInSeason ? $this->getRetailDungeon() : $this->createDungeon();
        $seasonService = $this->createStubPublic(SeasonServiceInterface::class);
        $seasonService->method('getCurrentSeason')->willReturn(Season::with('affixGroups.affixes')->findOrFail(Season::SEASON_TWW_S3));
        $route = new DungeonRoute();

        try {
            // Act
            $this->buildService(seasonService: $seasonService)->saveTemporary(
                $route,
                ['dungeon_id' => $dungeon->id, 'dungeon_route_level' => '5;12'],
                null,
                GameVersion::getUserOrDefaultGameVersion(null),
            );

            // Assert
            $saved = self::freshModel($route);
            $this->assertSame($expected, [
                $saved->level_min,
                $saved->level_max,
                $saved->season_id,
                DungeonRouteAffixGroup::where('dungeon_route_id', $route->id)->count(),
            ]);
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
    }

    /**
     * @return array<string, array{0: bool, 1: array{0: int|null, 1: int|null, 2: int|null, 3: int}}>
     */
    public static function seasonMembershipDataProvider(): array
    {
        return [
            'dungeon of a season'     => [true, [5, 12, Season::SEASON_TWW_S3, 1]],
            'dungeon outside seasons' => [false, [null, null, null, 0]],
        ];
    }

    #[Test]
    public function saveTemporary_givenUserOnChildGameVersionAndDungeonMappedForParent_pinsParentMappingVersion(): void
    {
        // Arrange - the dungeon also has a retail (default game version) mapping version to fall back to
        $dungeon                  = $this->createDungeon(['expansion_id' => Expansion::ALL[Expansion::EXPANSION_CLASSIC]]);
        $classicEraMappingVersion = MappingVersion::create([
            'game_version_id'                 => GameVersion::ALL[GameVersion::GAME_VERSION_CLASSIC_ERA],
            'dungeon_id'                      => $dungeon->id,
            'version'                         => 1,
            'enemy_forces_required'           => 100,
            'enemy_forces_required_teeming'   => null,
            'enemy_forces_shrouded'           => 0,
            'enemy_forces_shrouded_zul_gamux' => 0,
            'timer_max_seconds'               => 1800,
            'facade_enabled'                  => false,
        ]);
        $user    = User::factory()->create(['game_version_id' => GameVersion::ALL[GameVersion::GAME_VERSION_SOD]]);
        $service = $this->buildService(seasonService: $this->noSeasonService());
        $route   = new DungeonRoute();

        try {
            // Act
            $service->saveTemporary($route, ['dungeon_id' => $dungeon->id], $user, GameVersion::getUserOrDefaultGameVersion($user));

            // Assert
            $this->assertSame($classicEraMappingVersion->id, $route->mapping_version_id);
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
            $user->delete();
        }
    }

    #[Test]
    public function saveTemporary_givenUser_setsAuthorIdToUser(): void
    {
        // Arrange
        $dungeon = $this->getRetailDungeon();
        $user    = User::factory()->create();
        $service = $this->buildService(seasonService: $this->noSeasonService());
        $route   = new DungeonRoute();

        try {
            // Act
            $service->saveTemporary($route, ['dungeon_id' => $dungeon->id], $user, GameVersion::getUserOrDefaultGameVersion($user));

            // Assert
            $this->assertSame($user->id, $route->author_id);
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
            $user->delete();
        }
    }

    #[Test]
    public function saveTemporary_givenNoUser_setsAuthorIdToGuest(): void
    {
        // Arrange
        $dungeon = $this->getRetailDungeon();
        $service = $this->buildService(seasonService: $this->noSeasonService());
        $route   = new DungeonRoute();

        try {
            // Act
            $service->saveTemporary($route, ['dungeon_id' => $dungeon->id], null, GameVersion::getUserOrDefaultGameVersion(null));

            // Assert
            $this->assertSame(-1, $route->author_id);
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
        }
    }

    #[Test]
    public function saveTemporary_givenUserOnGameVersionWithoutSeasons_leavesSeasonIdNull(): void
    {
        // Arrange
        $dungeon = $this->getRetailDungeon();
        $season  = Season::find(Season::SEASON_TWW_S3);
        $this->assertNotNull($season, 'Season TWW S3 must exist in the database');

        $seasonService = $this->createStubPublic(SeasonServiceInterface::class);
        $seasonService->method('getCurrentSeason')->willReturn($season);
        $seasonService->method('getMostRecentSeasonForDungeon')->willReturn($season);

        $user    = User::factory()->create(['game_version_id' => GameVersion::ALL[GameVersion::GAME_VERSION_CLASSIC_ERA]]);
        $service = $this->buildService(seasonService: $seasonService);
        $route   = new DungeonRoute();

        try {
            // Act
            $service->saveTemporary($route, ['dungeon_id' => $dungeon->id], $user, GameVersion::getUserOrDefaultGameVersion($user));

            // Assert
            $this->assertNull($route->season_id);
        } finally {
            if ($route->exists) {
                $this->cleanupRoute($route);
            }
            $user->delete();
        }
    }
}
