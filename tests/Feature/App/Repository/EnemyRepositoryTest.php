<?php

namespace Tests\Feature\App\Repository;

use App\Models\Dungeon;
use App\Models\DungeonDifficulty;
use App\Models\DungeonKey;
use App\Models\Enemies\EnemySeasonalType;
use App\Models\Enemy;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\NpcId;
use App\Repositories\Database\EnemyRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('EnemyRepository')]
#[Group(Tier::FULL)]
final class EnemyRepositoryTest extends PublicTestCase
{
    use CreatesDungeon;
    use ProvidesDungeon;

    /** Lightwarden Ruia, a boss of The Blinding Vale - mapped nowhere in Temple of Sethraliss */
    private const int OTHER_DUNGEON_BOSS_NPC_ID = NpcId::LIGHTWARDEN_RUIA->value;

    private EnemyRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new EnemyRepository();
    }

    #[Test]
    public function updateEnemyPatrolIdByEnemyPackId_givenEnemiesOfAnotherPack_updatesOnlyThePacksOwn(): void
    {
        // Arrange - the enemies go with the mapping version, when the created dungeon is deleted
        $mappingVersionId = $this->createDungeon()->mappingVersions()->firstOrFail()->id;
        $enemyIds         = collect([2_000_000_001, 2_000_000_001, 2_000_000_002, null])->map(static fn(?int $enemyPackId) => Enemy::factory()->create([
            'mapping_version_id' => $mappingVersionId,
            'enemy_pack_id'      => $enemyPackId,
        ])->id);

        // Act
        $result = $this->repository->updateEnemyPatrolIdByEnemyPackId(2_000_000_001, 123);

        // Assert
        $this->assertSame(2, $result);
        $this->assertSame([123, 123, null, null], Enemy::query()->whereKey($enemyIds)->orderBy('id')->pluck('enemy_patrol_id')->all());
    }

    #[Test]
    public function findByNpcIdOnFloorOrFail_givenEnemiesThatDoNotMatch_returnsTheOneThatDoes(): void
    {
        // Arrange - each of the first three misses on exactly one of the conditions
        $mappingVersion      = $this->createDungeon()->mappingVersions()->firstOrFail();
        $otherMappingVersion = $this->createDungeon()->mappingVersions()->firstOrFail();

        Enemy::factory()->create(['mapping_version_id' => $mappingVersion->id, 'npc_id' => 2_000_000_002, 'floor_id' => 1]);
        Enemy::factory()->create(['mapping_version_id' => $otherMappingVersion->id, 'npc_id' => 2_000_000_001, 'floor_id' => 1]);
        Enemy::factory()->create(['mapping_version_id' => $mappingVersion->id, 'npc_id' => 2_000_000_001, 'floor_id' => 2]);
        $expected = Enemy::factory()->create(['mapping_version_id' => $mappingVersion->id, 'npc_id' => 2_000_000_001, 'floor_id' => 1]);

        // Act
        $result = $this->repository->findByNpcIdOnFloorOrFail($mappingVersion, 2_000_000_001, 1);

        // Assert
        $this->assertSame($expected->id, $result->id);
    }

    #[Test]
    public function getAvailableEnemiesForDungeonRouteBuilder_givenMappingVersion_returnsNonEmptyCollection(): void
    {
        // Arrange
        $dungeon = $this->getDungeonWithCurrentMappingVersionWithEnemies();

        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);

        $this->assertNotNull($mappingVersion, 'No current mapping version found for test dungeon.');

        // Act
        $result = $this->repository->getAvailableEnemiesForDungeonRouteBuilder($mappingVersion);

        // Assert
        $this->assertNotEmpty($result);
        $this->assertInstanceOf(Enemy::class, $result->first());
    }

    #[Test]
    public function getAvailableEnemiesForDungeonRouteBuilder_givenMappingVersion_keysCollectionByEnemyId(): void
    {
        // Arrange
        $dungeon = $this->getDungeonWithCurrentMappingVersionWithEnemies();

        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion, 'No current mapping version found for test dungeon.');

//        dd([$dungeon->key, $mappingVersion->version, $mappingVersion->id]);

        // Act
        $result = $this->repository->getAvailableEnemiesForDungeonRouteBuilder($mappingVersion);

        // Assert — collection must be keyed by enemy ID
        $this->assertNotEmpty($result);
        $firstEnemy = $result->firstOrFail();
        $this->assertEquals($firstEnemy->id, $result->keys()->first());
    }

    #[Test]
    public function getAvailableEnemiesForDungeonRouteBuilder_givenMappingVersion_excludesMdtPlaceholders(): void
    {
        // Arrange - the fixture mapping version carries no placeholders of its own, so add one next to a regular enemy
        $dungeon        = $this->getDungeonWithCurrentMappingVersionWithEnemies();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion, 'No current mapping version found for test dungeon.');

        $baseEnemy = $mappingVersion->enemies()->first();
        $this->assertNotNull($baseEnemy, 'Expected at least one enemy in fixture mapping version.');

        $attributes = $baseEnemy->only($baseEnemy->getFillable());
        unset($attributes['id']);

        $placeholderEnemy = Enemy::query()->create(array_merge($attributes, ['seasonal_type' => EnemySeasonalType::MdtPlaceholder]));
        $regularEnemy     = Enemy::query()->create(array_merge($attributes, ['seasonal_type' => null]));

        try {
            // Act
            $result = $this->repository->getAvailableEnemiesForDungeonRouteBuilder($mappingVersion);

            // Assert — MDT placeholder enemies must not appear in results
            $placeholders = $result->filter(
                static fn(Enemy $enemy) => $enemy->seasonal_type === EnemySeasonalType::MdtPlaceholder,
            );
            $this->assertEmpty($placeholders, 'MDT placeholder enemies should not be included in the builder collection.');
            $this->assertFalse($result->has($placeholderEnemy->id));
            $this->assertTrue($result->has($regularEnemy->id));
        } finally {
            Enemy::query()->whereKey([$placeholderEnemy->id, $regularEnemy->id])->delete();
        }
    }

    #[Test]
    public function getAvailableEnemiesForDungeonRouteBuilder_givenMappingVersion_setsDefaultKillPriority(): void
    {
        // Arrange
        $dungeon = $this->getDungeonWithCurrentMappingVersionWithEnemies();

        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion, 'No current mapping version found for test dungeon.');

        // Act
        $result = $this->repository->getAvailableEnemiesForDungeonRouteBuilder($mappingVersion);

        // Assert — every enemy must have kill_priority set (defaulted to 0 if null)
        $result->each(function (Enemy $enemy) {
            $this->assertNotNull($enemy->kill_priority, sprintf('Enemy %d has null kill_priority.', $enemy->id));
        });
    }

    #[Test]
    public function getAvailableEnemiesForDungeonRouteBuilder_givenMultiplePatrolGroups_ordersByAscendingEnemyPatrolId(): void
    {
        // Arrange
        $dungeon = $this->getDungeonWithCurrentMappingVersionWithEnemies();

        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion, 'No current mapping version found for test dungeon.');

        $baseEnemy = $mappingVersion->enemies()->first();
        $this->assertNotNull($baseEnemy, 'Expected at least one enemy in fixture mapping version.');

        $attributes = $baseEnemy->only($baseEnemy->getFillable());
        unset($attributes['id']);

        // A handful of enemy_patrol_id groups, interspersed with non-patrol (null) enemies, is what
        // exposes the non-transitive comparator bug — Collection::sort() with only one or two
        // distinct values can happen to land in the right place by luck of the sort algorithm.
        $enemyPatrolIds = [null, 3, null, 1, null, 4, null, 2, null, 5, null];

        $createdEnemies = array_map(
            static fn(?int $enemyPatrolId) => Enemy::query()->create(array_merge(
                $attributes,
                ['enemy_patrol_id' => $enemyPatrolId],
            )),
            $enemyPatrolIds,
        );

        try {
            // Act
            $result = $this->repository->getAvailableEnemiesForDungeonRouteBuilder($mappingVersion);

            // Assert — filtered down to just the synthetic enemies, their relative order must be
            // ascending by enemy_patrol_id (null treated as 0), regardless of how the rest sorted.
            $createdIds       = collect($createdEnemies)->pluck('id')->all();
            $orderedPatrolIds = $result->only($createdIds)->map(
                static fn(Enemy $enemy) => $enemy->enemy_patrol_id ?? 0,
            )->values()->all();
            $expectedPatrolIds = $orderedPatrolIds;
            sort($expectedPatrolIds);

            $this->assertCount(count($enemyPatrolIds), $orderedPatrolIds, 'Not all synthetic enemies were found in the result.');
            $this->assertSame($expectedPatrolIds, $orderedPatrolIds, 'Enemies were not ordered ascending by enemy_patrol_id.');
        } finally {
            Enemy::query()->whereKey(collect($createdEnemies)->pluck('id')->all())->delete();
        }
    }

    #[Test]
    public function hasDungeonDifficultyEnemies_givenAMappingVersionWithoutThem_returnsFalse(): void
    {
        // Arrange - another mapping version having them must not leak into this one
        $mappingVersion = $this->getDungeonWithCurrentMappingVersionWithEnemies()->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion);
        $this->assertFalse($mappingVersion->enemies()->whereNotNull('dungeon_difficulty')->exists());
        $this->assertTrue(Enemy::query()->whereNotNull('dungeon_difficulty')->exists(), 'Expected a seeded raid with difficulty-specific enemies');

        // Act
        $result = $this->repository->hasDungeonDifficultyEnemies($mappingVersion);

        // Assert
        $this->assertFalse($result);
    }

    #[Test]
    public function hasDungeonDifficultyEnemies_givenAnEnemyThatOnlyExistsOn25Man_returnsTrue(): void
    {
        // Arrange
        $mappingVersion = $this->getDungeonWithCurrentMappingVersionWithEnemies()->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion);
        $baseEnemy = $mappingVersion->enemies()->firstOrFail();

        $attributes = $baseEnemy->only($baseEnemy->getFillable());
        unset($attributes['id']);

        $enemy = Enemy::query()->create(array_merge($attributes, [
            'dungeon_difficulty' => DungeonDifficulty::TWENTY_FIVE_MAN->value,
        ]));

        try {
            // Act
            $result = $this->repository->hasDungeonDifficultyEnemies($mappingVersion);

            // Assert
            $this->assertTrue($result);
        } finally {
            $enemy->delete();
        }
    }

    #[Test]
    public function getBossNpcIdsPerMappingVersion_givenMappingVersion_returnsItsBossesButNoTrash(): void
    {
        // Arrange
        $mappingVersion = $this->getTempleOfSethralissMappingVersion();

        // Act
        $result = $this->repository->getBossNpcIdsPerMappingVersion([$mappingVersion->id]);

        // Assert
        $bossNpcIds = $result->get($mappingVersion->id, []);
        $this->assertContains(NpcId::GALVAZZT_RESTORED->value, $bossNpcIds);
        $this->assertContains(NpcId::AVATAR_OF_SETHRALISS->value, $bossNpcIds);
        $this->assertNotContains(NpcId::STATIC_ANOMALY->value, $bossNpcIds);
        $this->assertSame(array_values(array_unique($bossNpcIds)), $bossNpcIds);
    }

    #[Test]
    public function getBossNpcIdsPerMappingVersion_givenBossOnlyMappedAsMdtPlaceholder_excludesIt(): void
    {
        // Arrange - a boss of another dungeon, so the placeholder is the only enemy of that npc in this mapping version
        $mappingVersion = $this->getTempleOfSethralissMappingVersion();
        $enemy          = $this->createEnemyForNpc($mappingVersion, self::OTHER_DUNGEON_BOSS_NPC_ID, EnemySeasonalType::MdtPlaceholder);

        try {
            // Act
            $result = $this->repository->getBossNpcIdsPerMappingVersion([$mappingVersion->id]);

            // Assert
            $this->assertNotContains(self::OTHER_DUNGEON_BOSS_NPC_ID, $result->get($mappingVersion->id, []));
        } finally {
            $enemy->delete();
        }
    }

    #[Test]
    public function getBossNpcIdsPerMappingVersion_givenBossMappedAsRegularEnemy_includesIt(): void
    {
        // Arrange
        $mappingVersion = $this->getTempleOfSethralissMappingVersion();
        $enemy          = $this->createEnemyForNpc($mappingVersion, self::OTHER_DUNGEON_BOSS_NPC_ID, null);

        try {
            // Act
            $result = $this->repository->getBossNpcIdsPerMappingVersion([$mappingVersion->id]);

            // Assert
            $this->assertContains(self::OTHER_DUNGEON_BOSS_NPC_ID, $result->get($mappingVersion->id, []));
        } finally {
            $enemy->delete();
        }
    }

    private function getTempleOfSethralissMappingVersion(): MappingVersion
    {
        return Dungeon::where('key', DungeonKey::TEMPLE_OF_SETHRALISS->value)
            ->firstOrFail()
            ->mappingVersions()
            ->orderByDesc('version')
            ->firstOrFail();
    }

    private function createEnemyForNpc(MappingVersion $mappingVersion, int $npcId, ?EnemySeasonalType $seasonalType): Enemy
    {
        $baseEnemy  = $mappingVersion->enemies()->firstOrFail();
        $attributes = $baseEnemy->only($baseEnemy->getFillable());
        unset($attributes['id']);

        return Enemy::query()->create(array_merge($attributes, ['npc_id' => $npcId, 'seasonal_type' => $seasonalType]));
    }
}
