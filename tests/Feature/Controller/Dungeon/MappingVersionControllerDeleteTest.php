<?php

namespace Tests\Feature\Controller\Dungeon;

use App\Models\Enemy;
use App\Models\Floor\Floor;
use App\Models\Mapping\MappingVersion;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('MappingVersion')]
#[Group(Tier::FULL)]
final class MappingVersionControllerDeleteTest extends PublicTestCase
{
    use CreatesDungeon;

    #[Test]
    public function delete_givenMappingVersionOfTheDungeon_returnsRedirectAndDeletesOnlyThatVersionAndItsMapping(): void
    {
        // Arrange
        $dungeon = $this->createDungeon();
        /** @var Floor $floor */
        $floor = $dungeon->floors()->firstOrFail();
        /** @var MappingVersion $deletedMappingVersion */
        $deletedMappingVersion = $dungeon->mappingVersions()->firstOrFail();
        $keptMappingVersion    = $deletedMappingVersion->replicate();
        $keptMappingVersion->version++;
        $keptMappingVersion->save();

        $deletedEnemy = Enemy::factory()->create(['mapping_version_id' => $deletedMappingVersion->id, 'floor_id' => $floor->id]);
        $keptEnemy    = Enemy::factory()->create(['mapping_version_id' => $keptMappingVersion->id, 'floor_id' => $floor->id]);

        // Act
        $response = $this->actingAs(User::findOrFail(1))->delete(route('admin.mappingversion.delete', [
            'dungeon'        => $dungeon,
            'mappingVersion' => $deletedMappingVersion,
        ]));

        // Assert
        $response->assertRedirect(route('admin.dungeon.edit', ['dungeon' => $dungeon]));
        $this->assertFalse(MappingVersion::query()->whereKey($deletedMappingVersion->id)->exists());
        $this->assertFalse(Enemy::query()->whereKey($deletedEnemy->id)->exists());
        $this->assertTrue(MappingVersion::query()->whereKey($keptMappingVersion->id)->exists());
        $this->assertTrue(Enemy::query()->whereKey($keptEnemy->id)->exists());
    }
}
