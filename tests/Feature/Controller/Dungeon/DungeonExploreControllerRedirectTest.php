<?php

namespace Tests\Feature\Controller\Dungeon;

use App\Models\Dungeon;
use App\Models\DungeonKey;
use App\Models\GameVersion\GameVersion;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('DungeonExplore')]
#[Group(Tier::FULL)]
final class DungeonExploreControllerRedirectTest extends PublicTestCase
{
    #[Test]
    public function get_givenUserWithNonDefaultGameVersion_redirectsToThatGameVersion(): void
    {
        // Arrange
        $user = User::factory()->create(['game_version_id' => GameVersion::ALL[GameVersion::GAME_VERSION_CLASSIC_ERA]]);

        try {
            // Act
            $response = $this->actingAs($user)->get(route('dungeon.explore'));

            // Assert
            $response->assertRedirect(route('dungeon.explore.gameversion', [
                'gameVersion' => GameVersion::GAME_VERSION_CLASSIC_ERA,
            ]));
        } finally {
            $user->delete();
        }
    }

    #[Test]
    public function viewDungeonFloorMechagonWorkshopCorrection_givenNoFloorIndex_redirectsToFirstMechagonWorkshopFloor(): void
    {
        // Arrange
        $dungeon = Dungeon::query()->where('key', DungeonKey::MECHAGON_WORKSHOP->value)->firstOrFail();

        // Act
        $response = $this->get(route('dungeon.explore.gameversion.view.mechagonworkshopcorrection'));

        // Assert
        $response->assertRedirect(route('dungeon.explore.gameversion.view.floor', [
            'gameVersion' => GameVersion::GAME_VERSION_RETAIL,
            'dungeon'     => $dungeon,
            'floorIndex'  => '1',
        ]));
    }

    #[Test]
    public function viewDungeonFloorMechagonWorkshopCorrection_givenFloorIndex_redirectsToThatMechagonWorkshopFloor(): void
    {
        // Arrange
        $dungeon = Dungeon::query()->where('key', DungeonKey::MECHAGON_WORKSHOP->value)->firstOrFail();

        // Act
        $response = $this->get(route('dungeon.explore.gameversion.view.mechagonworkshopcorrection.floor', [
            'floorIndex' => '2',
        ]));

        // Assert
        $response->assertRedirect(route('dungeon.explore.gameversion.view.floor', [
            'gameVersion' => GameVersion::GAME_VERSION_RETAIL,
            'dungeon'     => $dungeon,
            'floorIndex'  => '2',
        ]));
    }

    #[Test]
    public function embedMechagonWorkshopCorrection_givenNoFloorIndex_redirectsToFirstMechagonWorkshopEmbedFloor(): void
    {
        // Arrange
        $dungeon = Dungeon::query()->where('key', DungeonKey::MECHAGON_WORKSHOP->value)->firstOrFail();

        // Act
        $response = $this->get(route('dungeon.explore.gameversion.embed.mechagonworkshopcorrection'));

        // Assert
        $response->assertRedirect(route('dungeon.explore.gameversion.embed.floor', [
            'gameVersion' => GameVersion::GAME_VERSION_RETAIL,
            'dungeon'     => $dungeon,
            'floorIndex'  => '1',
        ]));
    }

    #[Test]
    public function embedMechagonWorkshopCorrection_givenFloorIndex_redirectsToThatMechagonWorkshopEmbedFloor(): void
    {
        // Arrange
        $dungeon = Dungeon::query()->where('key', DungeonKey::MECHAGON_WORKSHOP->value)->firstOrFail();

        // Act
        $response = $this->get(route('dungeon.explore.gameversion.embed.mechagonworkshopcorrection.floor', [
            'floorIndex' => '2',
        ]));

        // Assert
        $response->assertRedirect(route('dungeon.explore.gameversion.embed.floor', [
            'gameVersion' => GameVersion::GAME_VERSION_RETAIL,
            'dungeon'     => $dungeon,
            'floorIndex'  => '2',
        ]));
    }
}
