<?php

namespace Tests\Feature\Controller\DungeonRouteController;

use App\Features\WalkGraphKillZonePaths;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\User;
use App\Service\KillZonePath\KillZonePathServiceInterface;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\GeneratesDungeonRoutes;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('DungeonRoute')]
#[Group('KillZonePath')]
#[Group(Tier::FULL)]
final class DungeonRouteControllerKillZonePathTest extends PublicTestCase
{
    use GeneratesDungeonRoutes;

    #[Test]
    #[DataProvider('editFloor_givenUserWithWalkGraphFeature_dataProvider')]
    public function editFloor_givenUserWithWalkGraphFeature_followsTheWalkGraphOnlyWhenTheyWantTheWalkedLine(bool $killZonePathWalked): void
    {
        // Arrange
        $user         = User::factory()->create(['kill_zone_path_walked' => $killZonePathWalked]);
        $dungeonRoute = $this->createNonFacadeDungeonRouteWithEnemies();
        $dungeonRoute->update(['author_id' => $user->id]);
        $this->actingAs($user->refresh());
        Feature::for($user)->activate(WalkGraphKillZonePaths::class);

        $killZonePathService = $this->createMock(KillZonePathServiceInterface::class);
        $killZonePathService->expects($this->once())
            ->method('calculateForRoute')
            ->with($this->anything(), $this->anything(), $killZonePathWalked)
            ->willReturn([]);
        $this->app->instance(KillZonePathServiceInterface::class, $killZonePathService);

        try {
            // Act
            $response = $this->get(route('dungeonroute.edit.floor', [
                'dungeon'      => $dungeonRoute->dungeon,
                'dungeonroute' => $dungeonRoute,
                'title'        => $dungeonRoute->getTitleSlug(),
                'floorIndex'   => '1',
            ]));

            // Assert
            $response->assertOk();
        } finally {
            Feature::for($user)->forget(WalkGraphKillZonePaths::class);
            DungeonRoute::query()->whereKey($dungeonRoute->id)->first()?->delete();
            $user->delete();
        }
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function editFloor_givenUserWithWalkGraphFeature_dataProvider(): array
    {
        return [
            'walked'   => [true],
            'straight' => [false],
        ];
    }
}
