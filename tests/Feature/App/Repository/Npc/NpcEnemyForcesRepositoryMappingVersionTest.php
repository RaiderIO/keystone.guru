<?php

namespace Tests\Feature\App\Repository\Npc;

use App\Models\Dungeon;
use App\Models\Npc\NpcEnemyForces;
use App\Repositories\Interfaces\Npc\NpcEnemyForcesRepositoryInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\Fixtures\Traits\CreatesNpc;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('NpcEnemyForcesRepository')]
#[Group(Tier::FULL)]
final class NpcEnemyForcesRepositoryMappingVersionTest extends PublicTestCase
{
    use CreatesDungeon;
    use CreatesNpc;

    #[Test]
    public function getEnemyForcesOfMappingVersionByNpcId_givenForcesInTwoMappingVersions_returnsThoseOfTheGivenOneByNpcId(): void
    {
        // Arrange
        $dungeon   = $this->createDungeon();
        $firstNpc  = $this->createNpcInDatabase();
        $secondNpc = $this->createNpcInDatabase();
        $otherNpc  = $this->createNpcInDatabase();
        $this->npcEnemyForces($dungeon, $firstNpc->id, 3);
        $this->npcEnemyForces($dungeon, $secondNpc->id, 7);
        $this->npcEnemyForces($this->createDungeon(), $otherNpc->id, 11);

        // Act
        $result = app(NpcEnemyForcesRepositoryInterface::class)->getEnemyForcesOfMappingVersionByNpcId($dungeon->mappingVersions()->firstOrFail());

        // Assert
        $this->assertEquals([$firstNpc->id => 3, $secondNpc->id => 7], $result->all());
    }

    #[Test]
    public function getWithNpcByMappingVersionKeyedByNpcId_givenNpcIds_returnsOnlyThoseOfTheMappingVersionWithTheirNpc(): void
    {
        // Arrange
        $dungeon   = $this->createDungeon();
        $npc       = $this->createNpcInDatabase();
        $notAsked  = $this->createNpcInDatabase();
        $forces    = $this->npcEnemyForces($dungeon, $npc->id, 3);
        $elsewhere = $this->createNpcInDatabase();
        $this->npcEnemyForces($dungeon, $notAsked->id, 7);
        $this->npcEnemyForces($this->createDungeon(), $elsewhere->id, 11);

        // Act
        $result = app(NpcEnemyForcesRepositoryInterface::class)->getWithNpcByMappingVersionKeyedByNpcId(
            $dungeon->mappingVersions()->firstOrFail(),
            [$npc->id, $elsewhere->id],
        );

        // Assert
        $this->assertSame([$npc->id => $forces->id], $result->map(static fn(NpcEnemyForces $npcEnemyForces): int => $npcEnemyForces->id)->all());
        $this->assertTrue($result->firstOrFail()->relationLoaded('npc'));
    }

    private function npcEnemyForces(Dungeon $dungeon, int $npcId, int $enemyForces): NpcEnemyForces
    {
        return NpcEnemyForces::create([
            'mapping_version_id' => $dungeon->mappingVersions()->firstOrFail()->id,
            'npc_id'             => $npcId,
            'enemy_forces'       => $enemyForces,
        ]);
    }
}
