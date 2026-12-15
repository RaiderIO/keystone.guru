<?php

namespace Tests\Unit\App\Service\DungeonRoute;

use App\Models\Enemy;
use App\Service\DungeonRoute\MappingVersionUpgradeMatchKey;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('MappingVersionUpgrade')]
#[Group('MappingVersionUpgradeMatchKey')]
final class MappingVersionUpgradeMatchKeyTest extends PublicTestCase
{
    #[Test]
    public function forPullEnemy_givenNpcIdAndMdtId_returnsKeyOfBoth(): void
    {
        // Act
        $result = MappingVersionUpgradeMatchKey::forPullEnemy(12, 5);

        // Assert
        $this->assertSame('12-5', $result);
    }

    #[Test]
    #[DataProvider('missingIdProvider')]
    public function forPullEnemy_givenAMissingId_returnsNull(?int $npcId, ?int $mdtId): void
    {
        // Act
        $result = MappingVersionUpgradeMatchKey::forPullEnemy($npcId, $mdtId);

        // Assert
        $this->assertNull($result);
    }

    /**
     * @return array<string, array{0: int|null, 1: int|null}>
     */
    public static function missingIdProvider(): array
    {
        return [
            'no npc id' => [null, 5],
            'no mdt id' => [12, null],
        ];
    }

    #[Test]
    public function forEnemyAsPullEnemy_givenEnemyWithMdtNpcId_returnsKeyOfTheMdtNpcId(): void
    {
        // Arrange
        $enemy = new Enemy()->forceFill(['npc_id' => 12, 'mdt_npc_id' => 99, 'mdt_id' => 5]);

        // Act
        $result = MappingVersionUpgradeMatchKey::forEnemyAsPullEnemy($enemy);

        // Assert
        $this->assertSame('99-5', $result);
    }

    #[Test]
    public function forEnemyAsPullEnemy_givenEnemyWithoutMdtNpcId_returnsKeyOfTheNpcId(): void
    {
        // Arrange
        $enemy = new Enemy()->forceFill(['npc_id' => 12, 'mdt_npc_id' => null, 'mdt_id' => 5]);

        // Act
        $result = MappingVersionUpgradeMatchKey::forEnemyAsPullEnemy($enemy);

        // Assert
        $this->assertSame('12-5', $result);
    }
}
