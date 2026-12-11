<?php

namespace Tests\Unit\App\Service\DungeonRoute\RoutePlanning;

use App\Models\Enemy;
use App\Service\DungeonRoute\RoutePlanning\DatabaseRoutePlanningWorld;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('DungeonRoute')]
#[Group('WalkedRoutePlanner')]
final class DatabaseRoutePlanningWorldEnemyForcesTest extends TestCase
{
    #[Test]
    public function getEnemyForcesByKey_givenDuplicatedKey_returnsTheRoundedAverageForcesOfThatKey(): void
    {
        // Arrange
        $enemies = collect([
            $this->makeKeyedEnemy(id: 1, npcId: 500, mdtId: 7),
            $this->makeKeyedEnemy(id: 2, npcId: 500, mdtId: 7),
            $this->makeKeyedEnemy(id: 3, npcId: 500, mdtId: 7, forcesOverride: 6),
            $this->makeKeyedEnemy(id: 4, npcId: 600, mdtId: 7, mdtNpcId: 500),
        ]);

        // Act
        $enemyForcesByKey = DatabaseRoutePlanningWorld::getEnemyForcesByKey($enemies, collect([500 => 3]));

        // Assert
        $this->assertSame(['500-7' => 4], $enemyForcesByKey->all(), 'The MDT npc id keys the enemy and picks its forces; (3 + 3 + 6 + 3) / 4 rounds to 4');
    }

    #[Test]
    public function getEnemyForcesByKey_givenUniqueKeys_returnsEachEnemysForces(): void
    {
        // Arrange
        $enemies = collect([
            $this->makeKeyedEnemy(id: 1, npcId: 500, mdtId: 1),
            $this->makeKeyedEnemy(id: 2, npcId: 500, mdtId: 2, forcesOverride: 9),
            $this->makeKeyedEnemy(id: 3, npcId: 700, mdtId: 3),
        ]);

        // Act
        $enemyForcesByKey = DatabaseRoutePlanningWorld::getEnemyForcesByKey($enemies, collect([500 => 3]));

        // Assert
        $this->assertSame(['500-1' => 3, '500-2' => 9, '700-3' => 0], $enemyForcesByKey->all());
    }

    #[Test]
    public function getEnemyForcesByKey_givenEnemyWithoutMdtId_returnsNoKeyForIt(): void
    {
        // Arrange
        $enemies = collect([$this->makeKeyedEnemy(id: 1, npcId: 500, mdtId: null)]);

        // Act
        $enemyForcesByKey = DatabaseRoutePlanningWorld::getEnemyForcesByKey($enemies, collect([500 => 3]));

        // Assert
        $this->assertTrue($enemyForcesByKey->isEmpty());
    }

    private function makeKeyedEnemy(
        int  $id,
        int  $npcId,
        ?int $mdtId,
        ?int $forcesOverride = null,
        ?int $mdtNpcId = null,
    ): Enemy {
        $enemy = new Enemy();
        $enemy->forceFill([
            'id'                    => $id,
            'floor_id'              => 1,
            'npc_id'                => $npcId,
            'mdt_npc_id'            => $mdtNpcId,
            'mdt_id'                => $mdtId,
            'enemy_forces_override' => $forcesOverride,
        ]);
        $enemy->setRelation('npc', null);

        return $enemy;
    }
}
