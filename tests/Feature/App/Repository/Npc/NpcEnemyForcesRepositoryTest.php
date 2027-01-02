<?php

namespace Tests\Feature\App\Repository\Npc;

use App\Models\Mapping\MappingVersion;
use App\Models\Npc\NpcEnemyForces;
use App\Repositories\Database\Npc\NpcEnemyForcesRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('NpcEnemyForcesRepository')]
#[Group(Tier::FULL)]
final class NpcEnemyForcesRepositoryTest extends PublicTestCase
{
    use CreatesDungeon;

    private const int NPC_ID           = 9_300_001;
    private const int OTHER_NPC_ID     = 9_300_002;
    private const int WORTHLESS_NPC_ID = 9_300_003;

    private NpcEnemyForcesRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new NpcEnemyForcesRepository();
    }

    #[Test]
    public function getNonZeroNpcIds_givenMappingVersion_returnsOnlyItsNpcsWithEnemyForces(): void
    {
        // Arrange
        $mappingVersion = $this->createMappingVersionWithEnemyForces([self::NPC_ID => 1, self::WORTHLESS_NPC_ID => 0]);
        $this->createMappingVersionWithEnemyForces([self::OTHER_NPC_ID => 5]);

        // Act
        $result = $this->repository->getNonZeroNpcIds($mappingVersion);

        // Assert
        $this->assertSame([self::NPC_ID], $result->all());
    }

    #[Test]
    public function getNonZeroByMappingVersionIds_givenMappingVersionIds_returnsOnlyTheirNpcsWithEnemyForces(): void
    {
        // Arrange
        $mappingVersion      = $this->createMappingVersionWithEnemyForces([self::NPC_ID => 1, self::WORTHLESS_NPC_ID => 0]);
        $otherMappingVersion = $this->createMappingVersionWithEnemyForces([self::OTHER_NPC_ID => 5]);
        $this->createMappingVersionWithEnemyForces([self::NPC_ID => 5]);

        // Act
        $result = $this->repository->getNonZeroByMappingVersionIds(collect([$mappingVersion->id, $otherMappingVersion->id]));

        // Assert
        $this->assertEqualsCanonicalizing([
            ['mapping_version_id' => $mappingVersion->id, 'npc_id' => self::NPC_ID],
            ['mapping_version_id' => $otherMappingVersion->id, 'npc_id' => self::OTHER_NPC_ID],
        ], $result->map(static fn(NpcEnemyForces $npcEnemyForces): array => $npcEnemyForces->getAttributes())->all());
    }

    /**
     * @param array<int, int> $enemyForcesByNpcId
     */
    private function createMappingVersionWithEnemyForces(array $enemyForcesByNpcId): MappingVersion
    {
        $mappingVersion = $this->createDungeon()->mappingVersions()->firstOrFail();

        foreach ($enemyForcesByNpcId as $npcId => $enemyForces) {
            NpcEnemyForces::create([
                'mapping_version_id' => $mappingVersion->id,
                'npc_id'             => $npcId,
                'enemy_forces'       => $enemyForces,
            ]);
        }

        return $mappingVersion;
    }
}
