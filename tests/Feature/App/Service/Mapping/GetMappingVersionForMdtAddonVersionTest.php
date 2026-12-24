<?php

namespace Tests\Feature\App\Service\Mapping;

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Models\User;
use App\Service\Mapping\MappingServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Verifies that MappingService attaches an imported MDT string to the mapping version matching the MDT
 * version the string was built with (#3380). Uses the real, seeded addonVersion => release-date map, so the
 * ordering traps in MDT's version scheme (e.g. 40120 predates 5014 despite being numerically larger)
 * are exercised end to end.
 *
 * Real map anchors used below:
 *   40120 => 2022-11-28   4351 => 2024-03-21   5014 => 2024-09-28   6114 => 2026-06-04   6115 => 2026-06-08
 */
#[Group('MDT')]
#[Group('MDTAddonVersion')]
#[Group(Tier::FULL)]
final class GetMappingVersionForMdtAddonVersionTest extends PublicTestCase
{
    private MappingServiceInterface $mappingService;

    private Dungeon $dungeon;

    private GameVersion $gameVersion;

    protected function setUp(): void
    {
        parent::setUp();

        $this->mappingService = $this->app->make(MappingServiceInterface::class);
        $this->gameVersion    = GameVersion::getDefaultGameVersion();

        // Replicate a seeded dungeon so we get a fresh id with zero existing mapping versions - this
        // isolates the candidate set to only the mapping versions this test creates.
        $this->dungeon      = Dungeon::query()->firstOrFail()->replicate();
        $this->dungeon->key = 'test-3380-' . uniqid();
        $this->dungeon->save();
    }

    protected function tearDown(): void
    {
        MappingVersion::query()->where('dungeon_id', $this->dungeon->id)->delete();
        Dungeon::query()->where('id', $this->dungeon->id)->delete();

        parent::tearDown();
    }

    #[Test]
    public function getMappingVersionForMdtAddonVersion_givenExactMatch_returnsThatMappingVersion(): void
    {
        // Arrange
        $this->createMappingVersion(1, 40120, '2022-11-28 00:00:00');
        $expected = $this->createMappingVersion(2, 5014, '2024-09-28 00:00:00');
        $this->createMappingVersion(3, 6115, '2026-06-08 00:00:00');

        // Act
        $result = $this->mappingService->getMappingVersionForMdtAddonVersion($this->reloadDungeon(), 5014, $this->gameVersion);

        // Assert
        $this->assertNotNull($result);
        $this->assertSame($expected->id, $result->id);
    }

    #[Test]
    public function getMappingVersionForMdtAddonVersion_givenVersionBetweenTwoImports_returnsTheLaterMappingVersion(): void
    {
        // Arrange - MDT v6.1.14 (6114, 2026-06-04) sits between an import of v5.0.14 and a later import of v6.1.15
        $this->createMappingVersion(1, 5014, '2024-09-28 00:00:00');
        $expected = $this->createMappingVersion(2, 6115, '2026-06-08 00:00:00');

        // Act
        $result = $this->mappingService->getMappingVersionForMdtAddonVersion($this->reloadDungeon(), 6114, $this->gameVersion);

        // Assert
        $this->assertNotNull($result);
        $this->assertSame($expected->id, $result->id, 'A version released between two imports must attach to the later mapping version.');
    }

    #[Test]
    public function getMappingVersionForMdtAddonVersion_givenNonOrderableInts_selectsByDateNotInteger(): void
    {
        // Arrange - 40120 (2022) is numerically larger than 4351 (2024) yet older; an int comparison would break.
        $this->createMappingVersion(1, 40120, '2022-11-28 00:00:00');
        $expected = $this->createMappingVersion(2, 5014, '2024-09-28 00:00:00');

        // Act - string built with MDT v4.3.5.1 (4351, 2024-03-21)
        $result = $this->mappingService->getMappingVersionForMdtAddonVersion($this->reloadDungeon(), 4351, $this->gameVersion);

        // Assert - resolved by date, so it lands on the 2024-09 import, not the numerically-closest 40120
        $this->assertNotNull($result);
        $this->assertSame($expected->id, $result->id);
    }

    #[Test]
    public function getMappingVersionForMdtAddonVersion_givenVersionNewerThanEveryImport_returnsCurrent(): void
    {
        // Arrange
        $this->createMappingVersion(1, 40120, '2022-11-28 00:00:00');
        $current = $this->createMappingVersion(2, 5014, '2024-09-28 00:00:00');

        // Act - string newer than anything imported (user is ahead of the server)
        $result = $this->mappingService->getMappingVersionForMdtAddonVersion($this->reloadDungeon(), 6115, $this->gameVersion);

        // Assert - falls back to the current (highest version) mapping version
        $this->assertNotNull($result);
        $this->assertSame($current->id, $result->id);
    }

    #[Test]
    public function getMappingVersionForMdtAddonVersion_givenVersionOlderThanEveryImport_returnsOldestMappingVersion(): void
    {
        // Arrange
        $oldest = $this->createMappingVersion(1, 5014, '2024-09-28 00:00:00');
        $this->createMappingVersion(2, 6115, '2026-06-08 00:00:00');

        // Act - string predates every mapping version we have
        $result = $this->mappingService->getMappingVersionForMdtAddonVersion($this->reloadDungeon(), 40120, $this->gameVersion);

        // Assert
        $this->assertNotNull($result);
        $this->assertSame($oldest->id, $result->id);
    }

    #[Test]
    public function getMappingVersionForMdtAddonVersion_givenNoAddonVersion_returnsCurrent(): void
    {
        // Arrange
        $this->createMappingVersion(1, 40120, '2022-11-28 00:00:00');
        $current = $this->createMappingVersion(2, 5014, '2024-09-28 00:00:00');

        // Act - Keystone's own exports and very old strings carry no addonVersion
        $result = $this->mappingService->getMappingVersionForMdtAddonVersion($this->reloadDungeon(), null, $this->gameVersion);

        // Assert
        $this->assertNotNull($result);
        $this->assertSame($current->id, $result->id);
    }

    #[Test]
    public function getMappingVersionForMdtAddonVersion_givenUnknownAddonVersion_returnsCurrent(): void
    {
        // Arrange
        $this->createMappingVersion(1, 40120, '2022-11-28 00:00:00');
        $current = $this->createMappingVersion(2, 5014, '2024-09-28 00:00:00');

        // Act - an addonVersion not present in the map (e.g. newer than what has been synced)
        $result = $this->mappingService->getMappingVersionForMdtAddonVersion($this->reloadDungeon(), 999999, $this->gameVersion);

        // Assert
        $this->assertNotNull($result);
        $this->assertSame($current->id, $result->id);
    }

    #[Test]
    public function getMappingVersionForMdtAddonVersion_givenTiedImportedFromDate_returnsHighestVersion(): void
    {
        // Arrange - two mapping versions imported from the same MDT version (e.g. a manual/facade clone)
        $this->createMappingVersion(1, 5014, '2024-09-28 00:00:00');
        $expected = $this->createMappingVersion(2, 5014, '2024-10-05 00:00:00');
        $this->createMappingVersion(3, 6115, '2026-06-08 00:00:00');

        // Act
        $result = $this->mappingService->getMappingVersionForMdtAddonVersion($this->reloadDungeon(), 5014, $this->gameVersion);

        // Assert - the higher version among the tied candidates wins
        $this->assertNotNull($result);
        $this->assertSame($expected->id, $result->id);
    }

    #[Test]
    public function getMappingVersionForMdtAddonVersion_givenNullColumnFallsBackToCreatedAt(): void
    {
        // Arrange - a legacy mapping version with no mdt_addon_version; selection must use its created_at
        $expected = $this->createMappingVersion(1, null, '2023-01-01 00:00:00');

        // Act - string built with MDT v4.0.1.20 (40120, 2022-11-28), before the mapping version's created_at
        $result = $this->mappingService->getMappingVersionForMdtAddonVersion($this->reloadDungeon(), 40120, $this->gameVersion);

        // Assert
        $this->assertNotNull($result);
        $this->assertSame($expected->id, $result->id);
    }

    #[Test]
    public function getMappingVersionForMdtAddonVersion_givenPendingMappingVersionTiedWithMdtOne_returnsTheMdtMappingVersion(): void
    {
        // Arrange - the live case (#4280): v2 was imported from MDT, v3 is our own correction of it and
        // inherited v2's mdt_addon_version, so both resolve to the same imported-from date.
        $expected = $this->createMappingVersion(2, 5014, '2024-09-28 00:00:00');
        $this->createMappingVersion(3, 5014, '2024-10-05 00:00:00', true);

        // Act
        $result = $this->mappingService->getMappingVersionForMdtAddonVersion($this->reloadDungeon(), 5014, $this->gameVersion);

        // Assert - the tie-break must not hand the import our diverged mapping version
        $this->assertNotNull($result);
        $this->assertSame($expected->id, $result->id);
    }

    #[Test]
    public function getMappingVersionForMdtAddonVersion_givenPendingCurrentAndVersionNewerThanEveryImport_returnsNewestMdtMappingVersion(): void
    {
        // Arrange
        $expected = $this->createMappingVersion(1, 5014, '2024-09-28 00:00:00');
        $this->createMappingVersion(2, 5014, '2024-10-05 00:00:00', true);

        // Act - string newer than anything imported, which used to fall back to the current mapping version
        $result = $this->mappingService->getMappingVersionForMdtAddonVersion($this->reloadDungeon(), 6115, $this->gameVersion);

        // Assert
        $this->assertNotNull($result);
        $this->assertSame($expected->id, $result->id);
    }

    #[Test]
    public function getMappingVersionForMdtAddonVersion_givenPendingCurrentAndNoAddonVersion_returnsNewestMdtMappingVersion(): void
    {
        // Arrange
        $expected = $this->createMappingVersion(1, 5014, '2024-09-28 00:00:00');
        $this->createMappingVersion(2, 5014, '2024-10-05 00:00:00', true);

        // Act
        $result = $this->mappingService->getMappingVersionForMdtAddonVersion($this->reloadDungeon(), null, $this->gameVersion);

        // Assert
        $this->assertNotNull($result);
        $this->assertSame($expected->id, $result->id);
    }

    #[Test]
    public function getMappingVersionForMdtAddonVersion_givenPendingCurrentAndUnknownAddonVersion_returnsNewestMdtMappingVersion(): void
    {
        // Arrange
        $expected = $this->createMappingVersion(1, 5014, '2024-09-28 00:00:00');
        $this->createMappingVersion(2, 5014, '2024-10-05 00:00:00', true);

        // Act
        $result = $this->mappingService->getMappingVersionForMdtAddonVersion($this->reloadDungeon(), 999999, $this->gameVersion);

        // Assert
        $this->assertNotNull($result);
        $this->assertSame($expected->id, $result->id);
    }

    #[Test]
    public function getMappingVersionForMdtAddonVersion_givenPendingMappingVersionMidChain_returnsTheLaterMdtMappingVersion(): void
    {
        // Arrange - MDT caught up again after our own correction, so the newest mapping version is MDT's
        $this->createMappingVersion(1, 40120, '2022-11-28 00:00:00');
        $this->createMappingVersion(2, 40120, '2023-01-05 00:00:00', true);
        $expected = $this->createMappingVersion(3, 5014, '2024-09-28 00:00:00');

        // Act - string built after our correction but before MDT's next release
        $result = $this->mappingService->getMappingVersionForMdtAddonVersion($this->reloadDungeon(), 4351, $this->gameVersion);

        // Assert
        $this->assertNotNull($result);
        $this->assertSame($expected->id, $result->id);
    }

    #[Test]
    public function getMappingVersionForMdtAddonVersion_givenEveryMappingVersionPending_returnsCurrentMappingVersion(): void
    {
        // Arrange - a dungeon MDT never carried: there is no MDT-matching mapping version to fall back to,
        // and callers dereference the result, so it must not be null.
        $this->createMappingVersion(1, 5014, '2024-09-28 00:00:00', true);
        $current = $this->createMappingVersion(2, 5014, '2024-10-05 00:00:00', true);

        // Act
        $result = $this->mappingService->getMappingVersionForMdtAddonVersion($this->reloadDungeon(), 5014, $this->gameVersion);

        // Assert
        $this->assertNotNull($result);
        $this->assertSame($current->id, $result->id);
    }

    #[Test]
    public function getMappingVersionForMdtAddonVersion_givenChildGameVersionOfInheritedDungeon_selectsAmongParentMappingVersions(): void
    {
        // Arrange
        $classicEra = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $sod        = GameVersion::query()->where('key', GameVersion::GAME_VERSION_SOD)->firstOrFail();
        $expected   = $this->createMappingVersion(1, 5014, '2024-09-28 00:00:00', gameVersion: $classicEra);
        $this->createMappingVersion(2, 6115, '2026-06-08 00:00:00', gameVersion: $classicEra);
        $this->createMappingVersion(3, 5014, '2024-09-28 00:00:00');

        // Act
        $result = $this->mappingService->getMappingVersionForMdtAddonVersion($this->reloadDungeon(), 5014, $sod);

        // Assert
        $this->assertSame($expected->id, $result?->id, 'A child game version must import onto its parent\'s mapping versions, never another game version\'s.');
    }

    #[Test]
    public function getMappingVersionForMdtAddonVersion_givenChildGameVersionAndNoAddonVersion_returnsParentMappingVersion(): void
    {
        // Arrange
        $classicEra = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $sod        = GameVersion::query()->where('key', GameVersion::GAME_VERSION_SOD)->firstOrFail();
        $expected   = $this->createMappingVersion(1, 5014, '2024-09-28 00:00:00', gameVersion: $classicEra);
        $this->createMappingVersion(2, 6115, '2026-06-08 00:00:00');

        // Act
        $result = $this->mappingService->getMappingVersionForMdtAddonVersion($this->reloadDungeon(), null, $sod);

        // Assert
        $this->assertSame($expected->id, $result?->id);
    }

    #[Test]
    public function getMappingVersionForMdtAddonVersion_givenNoGameVersionWhileAUserOnAnotherGameVersionIsLoggedIn_returnsTheDefaultGameVersionsMappingVersion(): void
    {
        // Arrange
        $classicEra = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $this->createMappingVersion(1, 5014, '2024-09-28 00:00:00', gameVersion: $classicEra);
        $expected = $this->createMappingVersion(2, 6115, '2026-06-08 00:00:00');
        $user     = User::factory()->create(['game_version_id' => $classicEra->id]);

        try {
            $this->actingAs($user);

            // Act
            $result = $this->mappingService->getMappingVersionForMdtAddonVersion($this->reloadDungeon(), null);

            // Assert
            $this->assertSame($expected->id, $result?->id);
        } finally {
            $user->delete();
        }
    }

    private function createMappingVersion(
        int          $version,
        ?int         $addonVersion,
        string       $createdAt,
        bool         $mdtChangesPending = false,
        ?GameVersion $gameVersion = null,
    ): MappingVersion {
        // insertGetId bypasses the clone-on-create boot, giving us exactly the candidate rows we define.
        $id = MappingVersion::query()->insertGetId([
            'dungeon_id'            => $this->dungeon->id,
            'game_version_id'       => ($gameVersion ?? $this->gameVersion)->id,
            'version'               => $version,
            'enemy_forces_required' => 0,
            'timer_max_seconds'     => 0,
            'facade_enabled'        => false,
            'mdt_addon_version'     => $addonVersion,
            'mdt_changes_pending'   => $mdtChangesPending,
            'created_at'            => $createdAt,
            'updated_at'            => $createdAt,
        ]);

        return MappingVersion::query()->findOrFail($id);
    }

    private function reloadDungeon(): Dungeon
    {
        // Fresh instance so the per-request current-mapping-version cache does not carry over.
        return Dungeon::query()->findOrFail($this->dungeon->id);
    }
}
