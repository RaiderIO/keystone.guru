<?php

namespace Tests\Feature\App\Repository;

use App\Models\Dungeon;
use App\Models\Enemies\EnemySeasonalType;
use App\Models\Enemy;
use App\Models\Mapping\MapObjectTeeming;
use App\Models\Mapping\MappingVersion;
use App\Repositories\Interfaces\EnemyRepositoryInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\Fixtures\Traits\CreatesNpc;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('EnemyRepository')]
#[Group(Tier::FULL)]
final class EnemyRepositoryMappingVersionTest extends PublicTestCase
{
    use CreatesDungeon;
    use CreatesNpc;

    #[Test]
    public function getByMappingVersion_givenEnemiesInTwoMappingVersions_returnsAllOfTheGivenOne(): void
    {
        // Arrange
        $dungeon      = $this->createDungeon();
        $enemy        = $this->enemy($dungeon);
        $teemingEnemy = $this->enemy($dungeon, ['teeming' => MapObjectTeeming::Visible, 'npc_id' => null]);
        $this->enemy($this->createDungeon());

        // Act
        $result = app(EnemyRepositoryInterface::class)->getByMappingVersion($this->mappingVersion($dungeon));

        // Assert
        $this->assertEqualsCanonicalizing([$enemy->id, $teemingEnemy->id], $result->pluck('id')->all());
    }

    #[Test]
    public function getByMappingVersionWithNpcAndFloor_givenEnemiesInTwoMappingVersions_returnsAllOfTheGivenOneWithFloor(): void
    {
        // Arrange
        $dungeon      = $this->createDungeon();
        $enemy        = $this->enemy($dungeon);
        $teemingEnemy = $this->enemy($dungeon, ['teeming' => MapObjectTeeming::Visible, 'npc_id' => null]);
        $this->enemy($this->createDungeon());

        // Act
        $result = app(EnemyRepositoryInterface::class)->getByMappingVersionWithNpcAndFloor($this->mappingVersion($dungeon));

        // Assert
        $this->assertEqualsCanonicalizing([$enemy->id, $teemingEnemy->id], $result->pluck('id')->all());
        $this->assertTrue($result->firstOrFail()->relationLoaded('floor'));
    }

    #[Test]
    public function getForRoutePlanning_givenEnemiesARouteCannotPull_returnsOnlyThePullableOnesOrderedById(): void
    {
        // Arrange
        $dungeon     = $this->createDungeon();
        $firstEnemy  = $this->enemy($dungeon);
        $secondEnemy = $this->enemy($dungeon);
        $this->enemy($dungeon, ['npc_id' => null]);
        $this->enemy($dungeon, ['teeming' => MapObjectTeeming::Visible]);
        $this->enemy($dungeon, ['seasonal_type' => EnemySeasonalType::Beguiling]);
        $this->enemy($this->createDungeon());

        // Act
        $result = app(EnemyRepositoryInterface::class)->getForRoutePlanning($this->mappingVersion($dungeon));

        // Assert
        $this->assertSame([$firstEnemy->id, $secondEnemy->id], $result->pluck('id')->all());
        $this->assertTrue($result->firstOrFail()->relationLoaded('floor'));
        $this->assertTrue($result->firstOrFail()->npc?->relationLoaded('npcHealths'));
    }

    private function mappingVersion(Dungeon $dungeon): MappingVersion
    {
        return $dungeon->mappingVersions()->firstOrFail();
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function enemy(Dungeon $dungeon, array $attributes = []): Enemy
    {
        return Enemy::factory()->create(array_merge([
            'mapping_version_id' => $this->mappingVersion($dungeon)->id,
            'floor_id'           => $dungeon->floors()->firstOrFail()->id,
            'npc_id'             => ($this->createdNpcs[0] ?? $this->createNpcInDatabase())->id,
            'teeming'            => null,
            'seasonal_type'      => null,
        ], $attributes));
    }
}
