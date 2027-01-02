<?php

namespace Tests\Feature\App\Repository;

use App\Models\Dungeon;
use App\Models\Enemy;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Database\Mapping\MappingVersionRepository;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('MappingVersionRepository')]
#[Group(Tier::FULL)]
final class MappingVersionRepositoryTest extends PublicTestCase
{
    use CreatesDungeon;

    private MappingVersionRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new MappingVersionRepository();
    }

    #[Test]
    public function chunkWithoutMdtAddonVersion_givenCallbackThatFillsTheVersionIn_passesEveryMappingVersionWithoutOneOnce(): void
    {
        // Arrange
        $withoutIds       = collect(range(1, 3))->map(fn(): int => $this->createDungeon()->mappingVersions()->firstOrFail()->id);
        $withId           = $this->createDungeon()->mappingVersions()->firstOrFail()->id;
        $withoutCreatedId = $this->createDungeon()->mappingVersions()->firstOrFail()->id;
        MappingVersion::query()->whereKey([...$withoutIds, $withoutCreatedId])->update(['mdt_addon_version' => null]);
        MappingVersion::query()->whereKey($withId)->update(['mdt_addon_version' => 6115]);
        MappingVersion::query()->whereKey($withoutCreatedId)->update(['created_at' => null]);

        // Act - only the test's own rows are filled in, so that the seeded ones keep their value
        $ownIds     = [...$withoutIds, $withId, $withoutCreatedId];
        $chunkedIds = [];
        $chunkSizes = [];
        $this->repository->chunkWithoutMdtAddonVersion(2, static function (Collection $mappingVersions) use ($ownIds, &$chunkedIds, &$chunkSizes): void {
            $chunkSizes[] = $mappingVersions->count();
            $chunkedIds   = [...$chunkedIds, ...$mappingVersions->pluck('id')->intersect($ownIds)->values()];

            MappingVersion::query()->whereKey($mappingVersions->pluck('id')->intersect($ownIds))->update(['mdt_addon_version' => 6115]);
        });

        // Assert
        $this->assertSame($withoutIds->all(), $chunkedIds);
        $this->assertSame(2, $chunkSizes[0] ?? null);
    }

    #[Test]
    public function getNewestPerGameVersion_givenSeveralVersionsPerGameVersion_returnsTheNewestOfEach(): void
    {
        // Arrange - the default game version has versions 1 (from createDungeon) and 3, the other game version 2
        $dungeon            = $this->createDungeon();
        $defaultGameVersion = GameVersion::getDefaultGameVersion();
        $otherGameVersion   = GameVersion::query()->whereKeyNot($defaultGameVersion->id)->firstOrFail();
        $otherVersion       = $this->createMappingVersion($dungeon, $otherGameVersion, 2);
        $newestVersion      = $this->createMappingVersion($dungeon, $defaultGameVersion, 3);

        // Act
        $result = $this->repository->getNewestPerGameVersion($dungeon->id);

        // Assert
        $this->assertEqualsCanonicalizing([$newestVersion->id, $otherVersion->id], $result->pluck('id')->all());
    }

    #[Test]
    public function getNewestPerGameVersion_givenAnotherDungeonWithNewerVersions_returnsOnlyTheGivenDungeons(): void
    {
        // Arrange
        $dungeon      = $this->createDungeon();
        $otherDungeon = $this->createDungeon();
        $this->createMappingVersion($otherDungeon, GameVersion::getDefaultGameVersion(), 5);

        // Act
        $result = $this->repository->getNewestPerGameVersion($dungeon->id);

        // Assert
        $this->assertSame([$dungeon->mappingVersions()->firstOrFail()->id], $result->pluck('id')->all());
    }

    #[Test]
    public function getNewestPerGameVersion_givenDungeonWithoutMappingVersions_returnsEmptyCollection(): void
    {
        // Arrange
        $dungeon = $this->createDungeon(withMappingVersion: false);

        // Act
        $result = $this->repository->getNewestPerGameVersion($dungeon->id);

        // Assert
        $this->assertTrue($result->isEmpty());
    }

    #[Test]
    public function getMdtSynced_givenPendingAndUnrelatedMappingVersions_returnsOnlyTheMatchingOnesOldestFirst(): void
    {
        // Arrange
        [$dungeon, $versions] = $this->createMdtSyncedAndPendingMappingVersions();

        // Act
        $result = $this->repository->getMdtSynced($dungeon, GameVersion::getDefaultGameVersion()->id);

        // Assert
        $this->assertSame([$versions[1], $versions[2]], $result->pluck('id')->all());
    }

    #[Test]
    public function findNewestMdtSynced_givenNewerPendingMappingVersion_returnsTheNewestMatchingOne(): void
    {
        // Arrange
        [$dungeon, $versions] = $this->createMdtSyncedAndPendingMappingVersions();

        // Act
        $result = $this->repository->findNewestMdtSynced($dungeon, GameVersion::getDefaultGameVersion()->id);

        // Assert
        $this->assertSame($versions[2], $result?->id);
    }

    #[Test]
    public function insertGetId_givenPreviousMappingVersionWithEnemy_returnsTheIdOfAnEmptyMappingVersion(): void
    {
        // Arrange
        $dungeon         = $this->createDungeon();
        $previousVersion = $dungeon->mappingVersions()->firstOrFail();
        Enemy::factory()->create(['mapping_version_id' => $previousVersion->id, 'floor_id' => $dungeon->floors()->firstOrFail()->id]);

        // Act
        $id = $this->repository->insertGetId([
            'dungeon_id'      => $dungeon->id,
            'game_version_id' => $previousVersion->game_version_id,
            'version'         => 2,
            'created_at'      => '2026-01-02 03:04:05',
            'updated_at'      => '2026-01-02 03:04:05',
        ]);

        // Assert
        $this->assertSame(2, MappingVersion::query()->findOrFail($id)->version);
        $this->assertSame(0, Enemy::query()->where('mapping_version_id', $id)->count(), 'Nothing of the previous mapping version may be cloned.');
    }

    #[Test]
    public function findWithRelations_givenRelations_returnsTheMappingVersionWithThemLoaded(): void
    {
        // Arrange
        $dungeon        = $this->createDungeon();
        $mappingVersion = $dungeon->mappingVersions()->firstOrFail();

        // Act
        $result = $this->repository->findWithRelations($mappingVersion->id, ['dungeon.floors']);

        // Assert
        $this->assertSame($mappingVersion->id, $result?->id);
        $this->assertTrue($result->relationLoaded('dungeon'));
        $this->assertTrue($result->dungeon->relationLoaded('floors'));
    }

    #[Test]
    public function findWithRelations_givenUnknownId_returnsNull(): void
    {
        // Act
        $result = $this->repository->findWithRelations(-1, ['dungeon.floors']);

        // Assert
        $this->assertNull($result);
    }

    #[Test]
    public function getAllWithRelations_givenDungeonId_returnsOnlyThatDungeonsWithTheRelationsLoaded(): void
    {
        // Arrange
        $dungeon        = $this->createDungeon();
        $mappingVersion = $dungeon->mappingVersions()->firstOrFail();

        // Act
        $result = $this->repository->getAllWithRelations(['enemies', 'dungeon'], $dungeon->id);

        // Assert
        $this->assertSame([$mappingVersion->id], $result->pluck('id')->all());
        $this->assertTrue($result->firstOrFail()->relationLoaded('enemies'));
        $this->assertTrue($result->firstOrFail()->relationLoaded('dungeon'));
    }

    #[Test]
    public function getAllWithRelations_givenNoDungeonId_returnsTheMappingVersionsOfEveryDungeon(): void
    {
        // Arrange
        $this->createDungeon();

        // Act
        $result = $this->repository->getAllWithRelations(['dungeon']);

        // Assert
        $this->assertEqualsCanonicalizing(MappingVersion::query()->pluck('id')->all(), $result->pluck('id')->all());
    }

    #[Test]
    public function getByDungeonIds_givenTwoOfThreeDungeons_returnsOnlyTheirMappingVersions(): void
    {
        // Arrange
        $dungeon        = $this->createDungeon();
        $anotherDungeon = $this->createDungeon();
        $this->createDungeon();

        // Act
        $result = $this->repository->getByDungeonIds(collect([$dungeon->id, $anotherDungeon->id]));

        // Assert
        $this->assertEqualsCanonicalizing([
            $dungeon->mappingVersions()->firstOrFail()->id,
            $anotherDungeon->mappingVersions()->firstOrFail()->id,
        ], $result->pluck('id')->all());
    }

    /**
     * A dungeon with versions 1 and 2 matching MDT and a pending version 3 on the default game version, next to a
     * matching version 4 on another game version and a matching version 5 on another dungeon.
     *
     * @return array{Dungeon, array<int, int>} the dungeon and the ids of its default game version's mapping versions, keyed by version
     */
    private function createMdtSyncedAndPendingMappingVersions(): array
    {
        $dungeon            = $this->createDungeon();
        $defaultGameVersion = GameVersion::getDefaultGameVersion();
        $otherGameVersion   = GameVersion::query()->whereKeyNot($defaultGameVersion->id)->firstOrFail();

        $versions = [
            1 => $dungeon->mappingVersions()->firstOrFail()->id,
            2 => $this->createMappingVersion($dungeon, $defaultGameVersion, 2)->id,
            3 => $this->createMappingVersion($dungeon, $defaultGameVersion, 3, mdtChangesPending: true)->id,
        ];
        $this->createMappingVersion($dungeon, $otherGameVersion, 4);
        $this->createMappingVersion($this->createDungeon(), $defaultGameVersion, 5);

        return [$dungeon, $versions];
    }

    private function createMappingVersion(Dungeon $dungeon, GameVersion $gameVersion, int $version, bool $mdtChangesPending = false): MappingVersion
    {
        return MappingVersion::create([
            'game_version_id'                 => $gameVersion->id,
            'dungeon_id'                      => $dungeon->id,
            'version'                         => $version,
            'enemy_forces_required'           => 100,
            'enemy_forces_required_teeming'   => null,
            'enemy_forces_shrouded'           => 0,
            'enemy_forces_shrouded_zul_gamux' => 0,
            'timer_max_seconds'               => 1800,
            'facade_enabled'                  => false,
            'mdt_mapping_hash'                => null,
            'mdt_changes_pending'             => $mdtChangesPending,
        ]);
    }
}
