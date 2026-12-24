<?php

namespace Tests\Feature\Controller;

use App\Models\Enemy;
use App\Models\Floor\Floor;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('SiteController')]
#[Group('GetCurrentMappingVersion')]
#[Group(Tier::FULL)]
final class SiteControllerMappingPageTest extends PublicTestCase
{
    use CreatesDungeon;

    #[Test]
    public function mapping_givenUserOnAnotherGameVersionForDungeonMappedInSeveral_countsTheEnemiesOfThatGameVersionsMapping(): void
    {
        // Arrange
        $classicEra  = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $user        = User::factory()->create(['game_version_id' => $classicEra->id]);
        $dungeonName = sprintf('Mapping Page Dungeon %s', uniqid());
        unset($_COOKIE['game_version']);

        try {
            $dungeon               = $this->createDungeon(['active' => true, 'name' => $dungeonName, 'abbreviation' => 'MPD']);
            $floor                 = Floor::query()->where('dungeon_id', $dungeon->id)->sole();
            $classicMappingVersion = MappingVersion::create([
                'game_version_id'       => $classicEra->id,
                'dungeon_id'            => $dungeon->id,
                'version'               => 2,
                'enemy_forces_required' => 100,
                'timer_max_seconds'     => 1800,
                'facade_enabled'        => false,
                'mdt_changes_pending'   => false,
            ]);
            Enemy::factory()->create(['mapping_version_id' => $classicMappingVersion->id, 'floor_id' => $floor->id, 'npc_id' => null]);
            Enemy::factory()->create(['mapping_version_id' => $classicMappingVersion->id, 'floor_id' => $floor->id]);

            // Act
            $response = $this->actingAs($user)->get(route('misc.mapping'));

            // Assert
            $response->assertOk();
            $response->assertSeeInOrder([
                $dungeonName,
                sprintf('%s 1/2 50%%', __('view_misc.mapping.npcs_assigned')),
            ], false);
        } finally {
            $user->delete();
        }
    }
}
