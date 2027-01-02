<?php

namespace Tests\Feature\App\Repository\Npc;

use App\Models\Dungeon;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcAggressiveness;
use App\Models\Npc\NpcClassification;
use App\Models\Npc\NpcDungeon;
use App\Models\Npc\NpcEnemyForces;
use App\Models\Translation\Translation;
use App\Repositories\Database\Npc\NpcRepository;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\Fixtures\Traits\CreatesNpc;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('NpcRepository')]
#[Group(Tier::FULL)]
final class NpcRepositoryTest extends PublicTestCase
{
    use CreatesDungeon;
    use CreatesNpc;
    use ProvidesDungeon;

    private NpcRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new NpcRepository();
    }

    #[Test]
    public function getForMdtMappingExport_givenNpcOfAnotherDungeon_returnsTheDungeonsNpcsByIdWithTheirRelations(): void
    {
        // Arrange
        $dungeonId = $this->createDungeon()->id;
        $npc       = $this->createNpcInDatabase();
        $otherNpc  = $this->createNpcInDatabase();

        try {
            NpcDungeon::query()->insert([
                ['npc_id' => $npc->id, 'dungeon_id' => $dungeonId],
                ['npc_id' => $otherNpc->id, 'dungeon_id' => $this->createDungeon()->id],
            ]);

            // Act
            $result = $this->repository->getForMdtMappingExport($dungeonId);

            // Assert
            $this->assertSame([$npc->id], $result->keys()->all());
            $this->assertSame($npc->id, $result->firstOrFail()->id);
            $this->assertEqualsCanonicalizing(
                ['npcEnemyForces', 'type', 'characteristics', 'spells', 'npcHealths'],
                array_keys($result->firstOrFail()->getRelations()),
            );
        } finally {
            NpcDungeon::query()->whereIn('npc_id', [$npc->id, $otherNpc->id])->delete();
        }
    }

    #[Test]
    public function getInUseNpcs_givenMappingVersion_returnsNonEmptyCollection(): void
    {
        // Arrange
        $dungeon = $this->getDungeonWithCurrentMappingVersionWithEnemies();

        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion, 'No current mapping version found for test dungeon.');

        // Act
        $result = $this->repository->getInUseNpcs($mappingVersion);

        // Assert
        $this->assertNotEmpty($result);
        $this->assertInstanceOf(Npc::class, $result->first());
    }

    #[Test]
    public function getInUseNpcs_givenMappingVersion_returnsOnlyNpcsForThatDungeon(): void
    {
        // Arrange
        $dungeon = $this->getDungeonWithCurrentMappingVersionWithEnemies();

        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion, 'No current mapping version found for test dungeon.');

        // Act
        $result = $this->repository->getInUseNpcs($mappingVersion);

        // Assert — every NPC returned must be linked to this dungeon
        $this->assertNotEmpty($result);
        $dungeonNpcIds = $dungeon->npcs()->pluck('npcs.id');
        $result->each(function (Npc $npc) use ($dungeonNpcIds, $dungeon) {
            $this->assertTrue(
                $dungeonNpcIds->contains($npc->id),
                sprintf('NPC %d is not associated with dungeon %s.', $npc->id, $dungeon->key),
            );
        });
    }

    #[Test]
    public function getInUseNpcIds_givenMappingVersion_returnsCollectionOfIntegers(): void
    {
        // Arrange
        $dungeon = $this->getDungeonWithCurrentMappingVersionWithEnemies();

        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion, 'No current mapping version found for test dungeon.');

        // Act
        $result = $this->repository->getInUseNpcIds($mappingVersion);

        // Assert
        $this->assertInstanceOf(Collection::class, $result);
        $this->assertNotEmpty($result);
        $result->each(function (int $id): void {
            $this->assertGreaterThan(0, $id);
        });
    }

    #[Test]
    public function getInUseNpcIds_givenMappingVersion_alwaysIncludesBrackenhideGnollId(): void
    {
        // Arrange — the Brackenhide Gnoll (194373) is hardcoded into getInUseNpcIds for Witherling conversion
        $dungeon = $this->getDungeonWithCurrentMappingVersionWithEnemies();

        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion, 'No current mapping version found for test dungeon.');

        // Act
        $result = $this->repository->getInUseNpcIds($mappingVersion);

        // Assert
        $this->assertTrue($result->contains(194373), 'Brackenhide Gnoll NPC ID 194373 must always be included.');
    }

    #[Test]
    public function getInUseNpcIds_givenPreloadedNpcCollection_usesItInsteadOfQuerying(): void
    {
        // Arrange
        $dungeon = $this->getDungeonWithCurrentMappingVersionWithEnemies();

        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion, 'No current mapping version found for test dungeon.');

        $preloadedNpcs = $this->repository->getInUseNpcs($mappingVersion);

        $singlePreloadedNpc = $preloadedNpcs->take(1);

        // Act — pass the preloaded NPCs to avoid an extra query
        $resultFromPreloaded       = $this->repository->getInUseNpcIds($mappingVersion, $preloadedNpcs);
        $resultFromQuery           = $this->repository->getInUseNpcIds($mappingVersion);
        $resultFromSinglePreloaded = $this->repository->getInUseNpcIds($mappingVersion, $singlePreloadedNpc);

        // Assert — both paths must produce the same set of IDs
        $this->assertEquals(
            $resultFromQuery->sort()->values()->toArray(),
            $resultFromPreloaded->sort()->values()->toArray(),
        );
        // A subset proves the passed collection is what gets read, not a fresh query
        $this->assertGreaterThan(1, $preloadedNpcs->count());
        $this->assertSame([$singlePreloadedNpc->firstOrFail()->id, 194373], $resultFromSinglePreloaded->values()->all());
    }

    #[Test]
    public function getInUseNpcs_givenNpcHasEnemyForcesOnlyForAnotherMappingVersion_stillIncludesNpcForCurrentVersion(): void
    {
        // Arrange — a boss-like NPC that has 0 enemy forces on the mapping version under test (no row
        // at all, which is the normal way a boss is represented) but DOES have a leftover enemy_forces
        // row belonging to a different mapping version of the same dungeon. Regression for the auto
        // route creator silently dropping every boss NPC from a dungeon that had just been re-imported:
        // the unscoped npc_enemy_forces join matched the other version's row instead of NULL, so the
        // "missing == 0 forces, e.g. a boss" fallback never triggered.
        $dungeon = $this->getDungeonWithCurrentMappingVersionWithEnemies();

        $otherMappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($otherMappingVersion, 'No current mapping version found for test dungeon.');

        // A fresh mapping version created off the current one - this is the version under test, and
        // must have no enemy_forces row of its own for the synthetic NPC below.
        $mappingVersionUnderTest = MappingVersion::query()->create([
            'game_version_id' => $otherMappingVersion->game_version_id,
            'dungeon_id'      => $dungeon->id,
            'version'         => $otherMappingVersion->version + 1,
        ]);

        $npcId = 999999001;

        try {
            $npc = Npc::query()->create([
                'id'                => $npcId,
                'classification_id' => NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_BOSS],
                'npc_type_id'       => 8,
                'npc_class_id'      => 1,
                'name'              => 'Test Boss - getInUseNpcs regression',
                'aggressiveness'    => NpcAggressiveness::Aggressive,
                'dangerous'         => true,
                'truesight'         => false,
                'runs_away_in_fear' => false,
            ]);

            $dungeon->npcs()->attach($npc->id);

            NpcEnemyForces::query()->create([
                'mapping_version_id' => $otherMappingVersion->id,
                'npc_id'             => $npc->id,
                'enemy_forces'       => 30,
            ]);
            // A second leftover row, so a join that is not scoped to the version under test lists the NPC twice
            NpcEnemyForces::query()->create([
                'mapping_version_id' => $otherMappingVersion->id - 1,
                'npc_id'             => $npc->id,
                'enemy_forces'       => 30,
            ]);

            // Act
            $result = $this->repository->getInUseNpcIds($mappingVersionUnderTest);

            // Assert
            $this->assertTrue(
                $result->contains($npc->id),
                'NPC with enemy forces only on a different mapping version must still be included for the version under test.',
            );
            $this->assertCount(1, $result->filter(static fn(int $npcId) => $npcId === $npc->id));
        } finally {
            NpcEnemyForces::query()->where('npc_id', $npcId)->delete();
            $dungeon->npcs()->detach($npcId);
            Npc::query()->where('id', $npcId)->delete();
            $mappingVersionUnderTest->delete();
        }
    }

    #[Test]
    #[DataProvider('adminListLocalizedNameProvider')]
    public function getAdminListBuilder_givenLocale_returnsNpcNameInThatLocaleOrEnglish(string $localizedName, string $expectedName): void
    {
        // Arrange
        $dungeon = $this->getDungeonWithCurrentMappingVersionWithEnemies();

        $npcId        = 999999002;
        $translations = collect();

        try {
            $npc = Npc::query()->create([
                'id'                => $npcId,
                'classification_id' => NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_ELITE],
                'npc_type_id'       => 1,
                'npc_class_id'      => 1,
                'name'              => sprintf('npc.%d.name', $npcId),
                'aggressiveness'    => NpcAggressiveness::Aggressive,
                'dangerous'         => false,
                'truesight'         => false,
                'runs_away_in_fear' => false,
            ]);
            $dungeon->npcs()->attach($npc->id);
            $translations->push(Translation::query()->create(['locale' => 'en_US', 'key' => $npc->name, 'translation' => 'English Repository Npc']));
            $translations->push(Translation::query()->create(['locale' => 'de_DE_ai', 'key' => $npc->name, 'translation' => $localizedName]));

            // Act
            /** @var Npc|null $result */
            $result = $this->repository->getAdminListBuilder('de_DE_ai')->where('npcs.id', $npcId)->first();

            // Assert
            $this->assertNotNull($result);
            $this->assertSame($expectedName, $result->name);
            $this->assertSame(0, (int)$result->getAttribute('enemy_count'));
            $this->assertNotEmpty($result->getAttribute('dungeon_names'));
        } finally {
            $dungeon->npcs()->detach($npcId);
            Npc::query()->where('id', $npcId)->delete();
            Translation::query()->whereIn('id', $translations->pluck('id'))->delete();
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function adminListLocalizedNameProvider(): array
    {
        return [
            'translated'   => ['Deutscher Repository-Npc', 'Deutscher Repository-Npc'],
            'untranslated' => ['', 'English Repository Npc'],
        ];
    }

    #[Test]
    public function getAdminListBuilder_givenNpcWithoutDungeon_returnsNpcWithoutDungeonNames(): void
    {
        // Arrange
        $npcId = 999999003;

        try {
            Npc::query()->create([
                'id'                => $npcId,
                'classification_id' => NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_ELITE],
                'npc_type_id'       => 1,
                'npc_class_id'      => 1,
                'name'              => sprintf('npc.%d.name', $npcId),
                'aggressiveness'    => NpcAggressiveness::Aggressive,
                'dangerous'         => false,
                'truesight'         => false,
                'runs_away_in_fear' => false,
            ]);

            // Act
            /** @var Npc|null $result */
            $result = $this->repository->getAdminListBuilder('en_US')->where('npcs.id', $npcId)->first();

            // Assert
            $this->assertNotNull($result, 'An NPC not assigned to any dungeon must still be listed.');
            $this->assertSame($npcId, $result->id);
            $this->assertNull($result->getAttribute('dungeon_names'));
            $this->assertSame(0, (int)$result->getAttribute('enemy_count'));
        } finally {
            Npc::query()->where('id', $npcId)->delete();
        }
    }

    #[Test]
    public function getAllForMappingExport_givenSeededNpcs_returnsEveryNpcWithItsRelationsInExportOrder(): void
    {
        // Act
        $result = $this->repository->getAllForMappingExport();

        // Assert
        $this->assertSame(Npc::query()->count(), $result->count());
        // The order is the key order in npcs.json
        $this->assertSame(
            ['npcBolsteringWhitelists', 'npcHealths', 'npcEnemyForces', 'npcDungeons'],
            array_keys($result->firstOrFail()->getRelations()),
        );
    }
}
