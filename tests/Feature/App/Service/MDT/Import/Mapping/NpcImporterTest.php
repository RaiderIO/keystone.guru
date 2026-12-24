<?php

namespace Tests\Feature\App\Service\MDT\Import\Mapping;

use App\Logic\MDT\Data\MDTDungeon;
use App\Logic\MDT\Entity\MDTNpc;
use App\Models\Dungeon;
use App\Models\DungeonKey;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcEnemyForces;
use App\Service\MDT\Import\Mapping\NpcImporter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('MDT')]
#[Group('NpcImporter')]
#[Group(Tier::FULL)]
final class NpcImporterTest extends PublicTestCase
{
    private const int UNKNOWN_NPC_ID = 999999901;

    #[Test]
    public function importNpcEnemyForces_givenAKnownNpcWithACount_returnsItsEnemyForces(): void
    {
        // Arrange
        [$dungeon, $npc] = $this->findDungeonWithNpc();
        $mappingVersion  = $this->createDetachedMappingVersion($dungeon);
        $failures        = [];

        try {
            // Act
            app(NpcImporter::class)->importNpcEnemyForces($mappingVersion, $this->createMdtDungeon($npc->id, 7), $dungeon, $failures);

            // Assert
            $this->assertSame([], $failures);
            $this->assertSame([$npc->id => 7], $this->enemyForcesByNpcId($mappingVersion));
        } finally {
            $this->deleteMappingVersion($mappingVersion);
        }
    }

    #[Test]
    public function importNpcEnemyForces_givenAnNpcUnknownToTheDungeon_returnsNoEnemyForces(): void
    {
        // Arrange
        [$dungeon]      = $this->findDungeonWithNpc();
        $mappingVersion = $this->createDetachedMappingVersion($dungeon);
        $failures       = [];

        try {
            // Act
            app(NpcImporter::class)->importNpcEnemyForces($mappingVersion, $this->createMdtDungeon(self::UNKNOWN_NPC_ID, 7), $dungeon, $failures);

            // Assert
            $this->assertSame([], $failures);
            $this->assertSame([], $this->enemyForcesByNpcId($mappingVersion));
        } finally {
            $this->deleteMappingVersion($mappingVersion);
        }
    }

    #[Test]
    public function importNpcEnemyForces_givenAKnownNpcWithoutCount_returnsNoEnemyForces(): void
    {
        // Arrange
        [$dungeon, $npc] = $this->findDungeonWithNpc();
        $mappingVersion  = $this->createDetachedMappingVersion($dungeon);
        $failures        = [];

        try {
            // Act
            app(NpcImporter::class)->importNpcEnemyForces($mappingVersion, $this->createMdtDungeon($npc->id, 0), $dungeon, $failures);

            // Assert
            $this->assertSame([], $failures);
            $this->assertSame([], $this->enemyForcesByNpcId($mappingVersion));
        } finally {
            $this->deleteMappingVersion($mappingVersion);
        }
    }

    #[Test]
    #[DataProvider('importNpcEnemyForces_shrouded_dataProvider')]
    public function importNpcEnemyForces_givenAShroudedNpc_returnsTheMappingVersionShroudedEnemyForces(
        ?string $shroudedConfigKey,
        int     $expectedShrouded,
        int     $expectedShroudedZulGamux,
    ): void {
        // Arrange
        [$dungeon, $npc] = $this->findDungeonWithNpc();
        if ($shroudedConfigKey !== null) {
            config([sprintf('keystoneguru.shrouded.%s', $shroudedConfigKey) => $npc->id]);
        }

        $mappingVersion = $this->createDetachedMappingVersion($dungeon);
        $failures       = [];

        try {
            // Act
            app(NpcImporter::class)->importNpcEnemyForces($mappingVersion, $this->createMdtDungeon($npc->id, 7), $dungeon, $failures);

            // Assert
            $this->assertSame([], $failures);
            $mappingVersion->refresh();
            $this->assertSame($expectedShrouded, $mappingVersion->enemy_forces_shrouded);
            $this->assertSame($expectedShroudedZulGamux, $mappingVersion->enemy_forces_shrouded_zul_gamux);
        } finally {
            $this->deleteMappingVersion($mappingVersion);
        }
    }

    /**
     * @return array<string, array{0: string|null, 1: int, 2: int}>
     */
    public static function importNpcEnemyForces_shrouded_dataProvider(): array
    {
        return [
            'shrouded'           => ['npc_id', 7, 0],
            'shrouded zul gamux' => ['npc_id_zul_gamux', 0, 7],
            'not shrouded'       => [null, 0, 0],
        ];
    }

    /**
     * @return array{0: Dungeon, 1: Npc}
     */
    private function findDungeonWithNpc(): array
    {
        $dungeon = Dungeon::query()->where('key', DungeonKey::ARA_KARA_CITY_OF_ECHOES->value)->firstOrFail();
        /** @var Npc $npc */
        $npc = $dungeon->npcs()->firstOrFail();

        return [$dungeon, $npc];
    }

    /**
     * A mapping version on a dungeon id that does not exist, so creating it clones nothing from the real dungeon.
     */
    private function createDetachedMappingVersion(Dungeon $dungeon): MappingVersion
    {
        /** @var MappingVersion $currentMappingVersion */
        $currentMappingVersion = MappingVersion::query()->where('dungeon_id', $dungeon->id)->orderByDesc('version')->firstOrFail();

        return MappingVersion::create([
            'game_version_id'                 => $currentMappingVersion->game_version_id,
            'dungeon_id'                      => 0,
            'version'                         => 1,
            'enemy_forces_required'           => 100,
            'enemy_forces_required_teeming'   => null,
            'enemy_forces_shrouded'           => 0,
            'enemy_forces_shrouded_zul_gamux' => 0,
            'timer_max_seconds'               => 1800,
            'facade_enabled'                  => false,
            'mdt_mapping_hash'                => null,
            'mdt_changes_pending'             => false,
        ]);
    }

    private function createMdtDungeon(int $npcId, int $count): MDTDungeon
    {
        $mdtDungeon = $this->createStub(MDTDungeon::class);
        $mdtDungeon->method('getMDTNPCs')->willReturn(collect([
            new MDTNpc(1, [
                'id'     => $npcId,
                'clones' => [],
                'scale'  => 1,
                'count'  => $count,
                'health' => 1,
            ]),
        ]));

        return $mdtDungeon;
    }

    /**
     * @return array<int, int>
     */
    private function enemyForcesByNpcId(MappingVersion $mappingVersion): array
    {
        return NpcEnemyForces::query()
            ->where('mapping_version_id', $mappingVersion->id)
            ->pluck('enemy_forces', 'npc_id')
            ->all();
    }

    private function deleteMappingVersion(MappingVersion $mappingVersion): void
    {
        NpcEnemyForces::query()->where('mapping_version_id', $mappingVersion->id)->delete();
        MappingVersion::query()->whereKey($mappingVersion->id)->delete();
    }
}
