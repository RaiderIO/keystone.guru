<?php

namespace Tests\Feature\Controller\DungeonRoute;

use App\Models\GameVersion\GameVersion;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('DungeonRoute')]
#[Group(Tier::FULL)]
final class DungeonRouteSearchControllerSelectTest extends PublicTestCase
{
    #[Test]
    public function select_givenNonDefaultGameVersion_returnsDungeonPickerForThatGameVersion(): void
    {
        // Arrange
        $gameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();

        // Act
        $response = $this->get(route('dungeon.dungeonroute.search.gameversion.select', [
            'gameVersion' => $gameVersion,
        ]));

        // Assert
        $response->assertOk();
        $response->assertViewIs('dungeon.dungeonroute.search.list');
        $response->assertViewHas('gameVersion', static fn(GameVersion $viewGameVersion): bool => $viewGameVersion->id === $gameVersion->id);
        $response->assertSee(__('view_dungeon.dungeonroute.search.list.description'));
    }
}
