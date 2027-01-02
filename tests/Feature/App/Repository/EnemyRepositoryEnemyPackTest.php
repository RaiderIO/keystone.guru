<?php

namespace Tests\Feature\App\Repository;

use App\Models\Enemy;
use App\Models\EnemyPack;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Database\EnemyRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('EnemyRepository')]
#[Group(Tier::FULL)]
final class EnemyRepositoryEnemyPackTest extends PublicTestCase
{
    use CreatesDungeon;

    private const int NPC_ID       = 9_300_001;
    private const int OTHER_NPC_ID = 9_300_002;

    private EnemyRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new EnemyRepository();
    }

    #[Test]
    public function getByIdsWithEnemyPack_givenIds_returnsOnlyThoseEnemiesKeyedByIdWithTheirPack(): void
    {
        // Arrange
        $mappingVersion = $this->createDungeon()->mappingVersions()->firstOrFail();
        $enemyPack      = $this->createEnemyPack($mappingVersion);
        $enemy          = $this->createEnemyInDatabase($mappingVersion, ['enemy_pack_id' => $enemyPack->id]);
        $this->createEnemyInDatabase($mappingVersion);

        // Act
        $result = $this->repository->getByIdsWithEnemyPack(collect([$enemy->id]));

        // Assert
        $this->assertSame([$enemy->id], $result->keys()->all());
        $this->assertTrue($result->firstOrFail()->relationLoaded('enemyPack'));
        $this->assertSame($enemyPack->id, $result->firstOrFail()->enemyPack?->id);
    }

    #[Test]
    public function getNonTeemingByNpcIdsWithEnemyPack_givenNpcIds_returnsOnlyTheirEnemiesOutsideTeeming(): void
    {
        // Arrange
        $mappingVersion      = $this->createDungeon()->mappingVersions()->firstOrFail();
        $otherMappingVersion = $this->createDungeon()->mappingVersions()->firstOrFail();
        $enemyPack           = $this->createEnemyPack($mappingVersion);
        $enemy               = $this->createEnemyInDatabase($mappingVersion, ['enemy_pack_id' => $enemyPack->id]);
        $this->createEnemyInDatabase($mappingVersion, ['npc_id' => self::OTHER_NPC_ID]);
        $this->createEnemyInDatabase($mappingVersion, ['teeming' => 'visible']);
        $this->createEnemyInDatabase($otherMappingVersion);

        // Act
        $result = $this->repository->getNonTeemingByNpcIdsWithEnemyPack($mappingVersion, collect([self::NPC_ID]));

        // Assert
        $this->assertSame([$enemy->id], $result->pluck('id')->all());
        $this->assertTrue($result->firstOrFail()->relationLoaded('enemyPack'));
    }

    private function createEnemyPack(MappingVersion $mappingVersion): EnemyPack
    {
        return EnemyPack::create([
            'mapping_version_id' => $mappingVersion->id,
            'floor_id'           => $mappingVersion->dungeon->floors()->firstOrFail()->id,
            'group'              => 1,
            'label'              => 'Test pack',
            'faction'            => 'any',
            'vertices_json'      => '[]',
        ]);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createEnemyInDatabase(MappingVersion $mappingVersion, array $attributes = []): Enemy
    {
        return Enemy::create(array_merge([
            'mapping_version_id' => $mappingVersion->id,
            'floor_id'           => $mappingVersion->dungeon->floors()->firstOrFail()->id,
            'npc_id'             => self::NPC_ID,
            'faction'            => 'any',
            'lat'                => -100,
            'lng'                => 100,
        ], $attributes));
    }
}
