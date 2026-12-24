<?php

namespace Tests\Feature\Controller\Dungeon;

use App\Models\GameVersion\GameVersion;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('DungeonHeatmap')]
#[Group(Tier::FULL)]
final class DungeonHeatmapControllerGetTest extends PublicTestCase
{
    #[Test]
    public function get_givenUserWithNonDefaultGameVersion_redirectsToThatGameVersion(): void
    {
        // Arrange
        $user = User::factory()->create(['game_version_id' => GameVersion::ALL[GameVersion::GAME_VERSION_CLASSIC_ERA]]);

        try {
            // Act
            $response = $this->actingAs($user)->get(route('dungeon.heatmap'));

            // Assert
            $response->assertRedirect(route('dungeon.heatmap.gameversion', [
                'gameVersion' => GameVersion::GAME_VERSION_CLASSIC_ERA,
            ]));
        } finally {
            $user->delete();
        }
    }
}
