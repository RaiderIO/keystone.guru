<?php

namespace Tests\Feature\App\Model\Dungeon;

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Models\User;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Dungeon')]
#[Group('GetCurrentMappingVersion')]
#[Group(Tier::FULL)]
final class GetCurrentMappingVersionTest extends PublicTestCase
{
    use CreatesDungeon;

    #[Test]
    public function getCurrentMappingVersion_givenUserWhileAnotherUserIsLoggedIn_returnsThePassedUsersMappingVersion(): void
    {
        // Arrange
        $classicEra   = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $retail       = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();
        $user         = null;
        $loggedInUser = null;
        unset($_COOKIE['game_version']);

        try {
            $dungeon               = $this->createDungeon();
            $classicMappingVersion = $this->createMappingVersion($dungeon, $classicEra);
            $user                  = User::factory()->create(['game_version_id' => $classicEra->id]);
            $loggedInUser          = User::factory()->create(['game_version_id' => $retail->id]);
            $this->actingAs($loggedInUser);

            // Act
            $result = $dungeon->getCurrentMappingVersion(null, $user);

            // Assert
            $this->assertSame($classicMappingVersion->id, $result?->id);
        } finally {
            $user?->delete();
            $loggedInUser?->delete();
        }
    }

    #[Test]
    public function getCurrentMappingVersion_givenNullWhileUserIsLoggedIn_returnsTheDefaultGameVersionMappingVersion(): void
    {
        // Arrange
        $classicEra   = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $loggedInUser = null;
        unset($_COOKIE['game_version']);

        try {
            $dungeon               = $this->createDungeon();
            $defaultMappingVersion = $dungeon->mappingVersions()->sole();
            $this->createMappingVersion($dungeon, $classicEra);
            $loggedInUser = User::factory()->create(['game_version_id' => $classicEra->id]);
            $this->actingAs($loggedInUser);

            // Act
            $result = $dungeon->getCurrentMappingVersion(null, null);

            // Assert
            $this->assertSame($defaultMappingVersion->id, $result?->id);
        } finally {
            $loggedInUser?->delete();
        }
    }

    #[Test]
    public function getCurrentMappingVersion_givenUserOnGameVersionWithoutMapping_returnsTheDefaultGameVersionMappingVersion(): void
    {
        // Arrange
        $classicEra = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $mop        = GameVersion::query()->where('key', GameVersion::GAME_VERSION_MOP)->firstOrFail();
        $user       = null;
        unset($_COOKIE['game_version']);

        try {
            $dungeon               = $this->createDungeon();
            $defaultMappingVersion = $dungeon->mappingVersions()->sole();
            // Newer than the default game version's, so falling through to the most recent one would return it instead
            $this->createMappingVersion($dungeon, $mop);
            $user = User::factory()->create(['game_version_id' => $classicEra->id]);

            // Act
            $result = $dungeon->getCurrentMappingVersion(null, $user);

            // Assert
            $this->assertSame($defaultMappingVersion->id, $result?->id);
        } finally {
            $user?->delete();
        }
    }

    #[Test]
    public function getCurrentMappingVersion_givenGameVersionWithoutMapping_returnsThePassedUsersMappingVersion(): void
    {
        // Arrange
        $classicEra   = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $mop          = GameVersion::query()->where('key', GameVersion::GAME_VERSION_MOP)->firstOrFail();
        $retail       = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();
        $user         = null;
        $loggedInUser = null;
        unset($_COOKIE['game_version']);

        try {
            $dungeon               = $this->createDungeon();
            $classicMappingVersion = $this->createMappingVersion($dungeon, $classicEra);
            $user                  = User::factory()->create(['game_version_id' => $classicEra->id]);
            $loggedInUser          = User::factory()->create(['game_version_id' => $retail->id]);
            $this->actingAs($loggedInUser);

            // Act
            $result = $dungeon->getCurrentMappingVersion($mop, $user);

            // Assert
            $this->assertSame($classicMappingVersion->id, $result?->id);
        } finally {
            $user?->delete();
            $loggedInUser?->delete();
        }
    }

    #[Test]
    public function getCurrentMappingVersionOrDefault_givenNullWhileAUserAndAGuestCookieOnAnotherGameVersion_returnsTheDefaultGameVersionMappingVersion(): void
    {
        // Arrange
        $classicEra   = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $loggedInUser = null;
        $this->withUnencryptedCookie('game_version', $classicEra->key);
        $this->app['request']->cookies->set('game_version', $classicEra->key);

        try {
            $dungeon               = $this->createDungeon();
            $defaultMappingVersion = $dungeon->mappingVersions()->sole();
            $this->createMappingVersion($dungeon, $classicEra);
            $loggedInUser = User::factory()->create(['game_version_id' => $classicEra->id]);
            $this->actingAs($loggedInUser);

            // Act
            $result = $dungeon->getCurrentMappingVersionOrDefault(null);

            // Assert
            $this->assertSame($defaultMappingVersion->id, $result?->id);
        } finally {
            unset($_COOKIE['game_version']);
            $loggedInUser?->delete();
        }
    }

    #[Test]
    public function getCurrentMappingVersionOrDefault_givenGameVersionWithMapping_returnsThatGameVersionsMappingVersion(): void
    {
        // Arrange
        $classicEra = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        unset($_COOKIE['game_version']);
        $dungeon               = $this->createDungeon();
        $classicMappingVersion = $this->createMappingVersion($dungeon, $classicEra);

        // Act
        $result = $dungeon->getCurrentMappingVersionOrDefault($classicEra);

        // Assert
        $this->assertSame($classicMappingVersion->id, $result?->id);
    }

    #[Test]
    public function getCurrentMappingVersionOrDefault_givenGameVersionWithoutMapping_returnsTheDefaultGameVersionMappingVersion(): void
    {
        // Arrange
        $classicEra = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $mop        = GameVersion::query()->where('key', GameVersion::GAME_VERSION_MOP)->firstOrFail();
        unset($_COOKIE['game_version']);
        $dungeon               = $this->createDungeon();
        $defaultMappingVersion = $dungeon->mappingVersions()->sole();
        // Newer than the default game version's, so falling through to the most recent one would return it instead
        $this->createMappingVersion($dungeon, $mop);

        // Act
        $result = $dungeon->getCurrentMappingVersionOrDefault($classicEra);

        // Assert
        $this->assertSame($defaultMappingVersion->id, $result?->id);
    }

    #[Test]
    public function getCurrentMappingVersionOrDefault_givenNoMappingVersion_returnsNull(): void
    {
        // Arrange
        $dungeon = $this->createDungeon(withMappingVersion: false);

        // Act
        $result = $dungeon->getCurrentMappingVersionOrDefault(null);

        // Assert
        $this->assertNull($result);
    }

    /**
     * Every game version numbers its own mapping versions, so the highest number can occur more than once.
     *
     * @param list<array{string, int}> $mappingVersions Game version key and version number, in order of creation
     */
    #[Test]
    #[DataProvider('getCurrentMappingVersionOrDefault_givenNoMappingForTheDefaultGameVersion_returnsTheMostRecentMappingVersion_dataProvider')]
    public function getCurrentMappingVersionOrDefault_givenNoMappingForTheDefaultGameVersion_returnsTheMostRecentMappingVersion(
        array $mappingVersions,
        int   $expectedIndex,
        bool  $passDefaultGameVersion,
    ): void {
        // Arrange
        $dungeon = $this->createDungeon(withMappingVersion: false);
        $ids     = [];
        foreach ($mappingVersions as [$gameVersionKey, $version]) {
            $gameVersion = GameVersion::query()->where('key', $gameVersionKey)->firstOrFail();
            $ids[]       = $this->createMappingVersion($dungeon, $gameVersion, ['version' => $version])->id;
        }

        // Act
        $result = $dungeon->getCurrentMappingVersionOrDefault($passDefaultGameVersion ? GameVersion::getDefaultGameVersion() : null);

        // Assert
        $this->assertSame($ids[$expectedIndex], $result?->id);
    }

    public static function getCurrentMappingVersionOrDefault_givenNoMappingForTheDefaultGameVersion_returnsTheMostRecentMappingVersion_dataProvider(): Generator
    {
        $classicEra = GameVersion::GAME_VERSION_CLASSIC_ERA;
        $mop        = GameVersion::GAME_VERSION_MOP;

        yield 'highest number is the oldest row' => [[[$classicEra, 3], [$mop, 2]], 0, false];
        yield 'highest number is the newest row' => [[[$classicEra, 2], [$mop, 3]], 1, false];
        yield 'number shared by two game versions' => [[[$classicEra, 2], [$mop, 2]], 1, false];
        yield 'default game version passed' => [[[$classicEra, 2], [$mop, 2]], 1, true];
    }

    #[Test]
    #[DataProvider('getCurrentMappingVersionOrDefault_givenAFacadeOnOneOfTwoVersions_returnsTheHighestVersion_dataProvider')]
    public function getCurrentMappingVersionOrDefault_givenAFacadeOnOneOfTwoVersions_returnsTheHighestVersion(bool $facadeOnHighest): void
    {
        // Arrange
        $dungeon = $this->createDungeon(mappingVersionAttributes: ['facade_enabled' => !$facadeOnHighest]);
        $highest = $this->createMappingVersion($dungeon, GameVersion::getDefaultGameVersion(), ['facade_enabled' => $facadeOnHighest]);

        // Act
        $result = $dungeon->getCurrentMappingVersionOrDefault(null);

        // Assert
        $this->assertSame($highest->id, $result?->id);
    }

    public static function getCurrentMappingVersionOrDefault_givenAFacadeOnOneOfTwoVersions_returnsTheHighestVersion_dataProvider(): Generator
    {
        yield 'facade on the highest version' => [true];
        yield 'facade on the lower version' => [false];
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createMappingVersion(Dungeon $dungeon, GameVersion $gameVersion, array $attributes = []): MappingVersion
    {
        $mappingVersion = MappingVersion::create(array_merge([
            'game_version_id'                 => $gameVersion->id,
            'dungeon_id'                      => $dungeon->id,
            'version'                         => 2,
            'enemy_forces_required'           => 100,
            'enemy_forces_required_teeming'   => null,
            'enemy_forces_shrouded'           => 0,
            'enemy_forces_shrouded_zul_gamux' => 0,
            'timer_max_seconds'               => 1800,
            'facade_enabled'                  => false,
            'mdt_mapping_hash'                => null,
            'mdt_changes_pending'             => false,
        ], $attributes));

        $dungeon->unsetRelation('mappingVersions');

        return $mappingVersion;
    }
}
