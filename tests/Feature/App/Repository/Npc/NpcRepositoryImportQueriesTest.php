<?php

namespace Tests\Feature\App\Repository\Npc;

use App\Models\Enemy;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcDungeon;
use App\Models\Npc\NpcEnemyForces;
use App\Models\Npc\NpcSpell;
use App\Models\Spell\SpellDungeon;
use App\Models\Translation\Translation;
use App\Repositories\Interfaces\EnemyRepositoryInterface;
use App\Repositories\Interfaces\Mapping\MappingVersionRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcEnemyForcesRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\App\Repository\CombatLog\RollsBackBothDatabases;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\Fixtures\Traits\CreatesNpc;
use Tests\Fixtures\Traits\CreatesSpell;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Repository')]
#[Group('Npc')]
#[Group(Tier::FULL)]
final class NpcRepositoryImportQueriesTest extends PublicTestCase
{
    use CreatesDungeon;
    use CreatesNpc;
    use CreatesSpell;
    use RollsBackBothDatabases;

    private const int DUNGEON_ID               = 6588011;
    private const int OTHER_DUNGEON_ID         = 6588012;
    private const int MAPPING_VERSION_ID       = 6588021;
    private const int OTHER_MAPPING_VERSION_ID = 6588022;
    private const int NPC_ID                   = 6588031;
    private const int OTHER_NPC_ID             = 6588032;

    #[Test]
    public function getWithEnglishNameByDungeonId_givenADungeon_returnsItsNpcsWithTheirEnglishName(): void
    {
        // Arrange
        $translated   = $this->createNpcInDatabase(['name' => 'npcs.6588.translated']);
        $untranslated = $this->createNpcInDatabase(['name' => 'npcs.6588.untranslated']);
        $elsewhere    = $this->createNpcInDatabase(['name' => 'npcs.6588.translated']);
        NpcDungeon::create(['npc_id' => $translated->id, 'dungeon_id' => self::DUNGEON_ID]);
        NpcDungeon::create(['npc_id' => $untranslated->id, 'dungeon_id' => self::DUNGEON_ID]);
        NpcDungeon::create(['npc_id' => $elsewhere->id, 'dungeon_id' => self::OTHER_DUNGEON_ID]);
        Translation::create(['locale' => 'en_US', 'key' => 'npcs.6588.translated', 'translation' => 'English name']);
        Translation::create(['locale' => 'de_DE', 'key' => 'npcs.6588.translated', 'translation' => 'German name']);
        Translation::create(['locale' => 'de_DE', 'key' => 'npcs.6588.untranslated', 'translation' => 'German name']);

        // Act
        $npcs = app(NpcRepositoryInterface::class)->getWithEnglishNameByDungeonId(self::DUNGEON_ID);

        // Assert
        $this->assertCount(2, $npcs);
        $this->assertEquals(
            [$translated->id => 'English name', $untranslated->id => null],
            $npcs->mapWithKeys(static fn(Npc $npc): array => [$npc->id => $npc->getAttributes()['name']])->all(),
        );
    }

    #[Test]
    public function chunkAll_givenAChunkSize_passesEveryNpcOnceInChunksOfThatSize(): void
    {
        // Arrange
        $this->createNpcInDatabase();
        $npcIds = Npc::query()->orderBy('id')->pluck('id');
        $seen   = [];
        $sizes  = [];

        // Act
        app(NpcRepositoryInterface::class)->chunkAll(1500, function (Collection $npcs) use (&$seen, &$sizes): void {
            $sizes[] = $npcs->count();
            array_push($seen, ...$npcs->pluck('id')->all());
        });

        // Assert
        $this->assertSame($npcIds->all(), $seen);
        $this->assertSame($npcIds->chunk(1500)->map->count()->values()->all(), $sizes);
    }

    #[Test]
    public function chunkWithDungeonsAndSpellDungeons_givenAnNpc_passesOnlyThatNpcWithItsRelationsLoaded(): void
    {
        // Arrange
        $npc   = $this->createNpcInDatabase();
        $spell = $this->createSpell();
        $this->createNpcInDatabase();
        NpcDungeon::create(['npc_id' => $npc->id, 'dungeon_id' => self::DUNGEON_ID]);
        NpcSpell::create(['npc_id' => $npc->id, 'spell_id' => $spell->id]);
        SpellDungeon::create(['spell_id' => $spell->id, 'dungeon_id' => self::OTHER_DUNGEON_ID]);
        /** @var array<int, Npc> $seen */
        $seen = [];

        // Act
        app(NpcRepositoryInterface::class)->chunkWithDungeonsAndSpellDungeons($npc->id, 100, function (Collection $npcs) use (&$seen): void {
            array_push($seen, ...$npcs->all());
        });

        // Assert
        $this->assertSame([$npc->id], array_column($seen, 'id'));
        $this->assertTrue($seen[0]->relationLoaded('npcDungeons'));
        $this->assertSame([self::DUNGEON_ID], $seen[0]->npcDungeons->pluck('dungeon_id')->all());
        $this->assertTrue($seen[0]->relationLoaded('npcSpells'));
        $npcSpell = $seen[0]->npcSpells->sole();
        $this->assertTrue($npcSpell->relationLoaded('spell'));
        $this->assertSame($spell->id, $npcSpell->spell->id);
        $this->assertTrue($npcSpell->spell->relationLoaded('spellDungeons'));
        $this->assertSame([self::OTHER_DUNGEON_ID], $npcSpell->spell->spellDungeons->pluck('dungeon_id')->all());
    }

    #[Test]
    public function chunkWithDungeonsAndSpellDungeons_givenNoNpc_passesEveryNpcInChunks(): void
    {
        // Arrange
        $this->createNpcInDatabase();
        $npcIds = Npc::query()->orderBy('id')->pluck('id');
        $chunks = [];

        // Act
        app(NpcRepositoryInterface::class)->chunkWithDungeonsAndSpellDungeons(null, 1500, function (Collection $npcs) use (&$chunks): void {
            $chunks[] = $npcs->pluck('id')->all();
        });

        // Assert
        $this->assertSame($npcIds->chunk(1500)->map(static fn(Collection $chunk) => $chunk->values()->all())->values()->all(), $chunks);
    }

    #[Test]
    public function updateEnemyForces_givenAnNpcAndMappingVersion_changesOnlyThatRow(): void
    {
        // Arrange
        $this->createEnemyForces(self::MAPPING_VERSION_ID, self::NPC_ID, 5);
        $this->createEnemyForces(self::MAPPING_VERSION_ID, self::OTHER_NPC_ID, 5);
        $this->createEnemyForces(self::OTHER_MAPPING_VERSION_ID, self::NPC_ID, 5);

        // Act
        $updated = app(NpcEnemyForcesRepositoryInterface::class)->updateEnemyForces(self::MAPPING_VERSION_ID, self::NPC_ID, 9);

        // Assert
        $this->assertSame(1, $updated);
        $this->assertSame(
            [
                [self::MAPPING_VERSION_ID, self::NPC_ID, 9, 7],
                [self::MAPPING_VERSION_ID, self::OTHER_NPC_ID, 5, 7],
                [self::OTHER_MAPPING_VERSION_ID, self::NPC_ID, 5, 7],
            ],
            NpcEnemyForces::query()
                ->whereIn('mapping_version_id', [self::MAPPING_VERSION_ID, self::OTHER_MAPPING_VERSION_ID])
                ->orderBy('mapping_version_id')
                ->orderBy('npc_id')
                ->toBase()
                ->get(['mapping_version_id', 'npc_id', 'enemy_forces', 'enemy_forces_teeming'])
                ->map(static fn(object $row): array => array_values((array)$row))
                ->all(),
        );
    }

    #[Test]
    public function getEnemyForcesByNpcId_givenAMappingVersion_returnsOnlyItsEnemyForcesByNpc(): void
    {
        // Arrange
        $this->createEnemyForces(self::MAPPING_VERSION_ID, self::NPC_ID, 5);
        $this->createEnemyForces(self::MAPPING_VERSION_ID, self::OTHER_NPC_ID, 6);
        $this->createEnemyForces(self::OTHER_MAPPING_VERSION_ID, self::NPC_ID, 8);

        // Act
        $enemyForces = app(NpcEnemyForcesRepositoryInterface::class)->getEnemyForcesByNpcId(self::MAPPING_VERSION_ID);

        // Assert
        $this->assertEquals([self::NPC_ID => 5, self::OTHER_NPC_ID => 6], $enemyForces->all());
    }

    #[Test]
    public function getNpcIdsByMappingVersionId_givenAMappingVersion_returnsEachPlacedNpcOnce(): void
    {
        // Arrange
        foreach ([
            [self::MAPPING_VERSION_ID, self::NPC_ID],
            [self::MAPPING_VERSION_ID, self::NPC_ID],
            [self::MAPPING_VERSION_ID, null],
            [self::OTHER_MAPPING_VERSION_ID, self::OTHER_NPC_ID],
        ] as [$mappingVersionId, $npcId]) {
            Enemy::query()->insert(['mapping_version_id' => $mappingVersionId, 'floor_id' => 1, 'npc_id' => $npcId, 'lat' => 0, 'lng' => 0]);
        }

        // Act
        $npcIds = app(EnemyRepositoryInterface::class)->getNpcIdsByMappingVersionId(self::MAPPING_VERSION_ID);

        // Assert
        $this->assertSame([self::NPC_ID], $npcIds->all());
    }

    #[Test]
    public function updateEnemyForcesRequired_givenAMappingVersion_changesOnlyThatOneAndTouchesIt(): void
    {
        // Arrange
        $mappingVersion = $this->createOldMappingVersion();
        $other          = $this->createOldMappingVersion();

        // Act
        $updated = app(MappingVersionRepositoryInterface::class)->updateEnemyForcesRequired($mappingVersion->id, 456);

        // Assert
        $this->assertSame(1, $updated);
        $mappingVersion->refresh();
        $other->refresh();
        $this->assertSame([456, 100], [$mappingVersion->enemy_forces_required, $other->enemy_forces_required]);
        $this->assertTrue($mappingVersion->updated_at->isAfter('2020-01-02'));
        $this->assertSame('2020-01-01', $other->updated_at->toDateString());
    }

    private function createOldMappingVersion(): MappingVersion
    {
        $mappingVersion = MappingVersion::query()->where('dungeon_id', $this->createDungeon()->id)->sole();
        MappingVersion::query()->whereKey($mappingVersion->id)->toBase()->update(['updated_at' => '2020-01-01 00:00:00']);

        return $mappingVersion;
    }

    private function createEnemyForces(int $mappingVersionId, int $npcId, int $enemyForces): void
    {
        NpcEnemyForces::query()->insert([
            'mapping_version_id'   => $mappingVersionId,
            'npc_id'               => $npcId,
            'enemy_forces'         => $enemyForces,
            'enemy_forces_teeming' => 7,
        ]);
    }
}
