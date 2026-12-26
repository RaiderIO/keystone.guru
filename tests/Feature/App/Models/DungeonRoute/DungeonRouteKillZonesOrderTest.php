<?php

namespace Tests\Feature\App\Models\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\KillZone\KillZone;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('DungeonRoute')]
#[Group('KillZone')]
final class DungeonRouteKillZonesOrderTest extends PublicTestCase
{
    /**
     * MySQL reads the pulls of several routes in the order of their floors, so without the id in the order the pull on
     * the lowest floor comes first. The pulls of a single route happen to come in the order of their ids.
     */
    #[Test]
    public function killZones_givenPullsWithTheSameIndex_returnsThemInTheOrderOfTheirIds(): void
    {
        $dungeonRoutes = DungeonRoute::factory()->count(2)->create();

        try {
            // Arrange
            $expectedIds = [];
            foreach ($dungeonRoutes as $dungeonRoute) {
                $pullFactory = KillZone::factory()->state(['dungeon_route_id' => $dungeonRoute->id, 'index' => 1]);
                $lastPull    = $pullFactory->create(['index' => 2, 'floor_id' => 3]);
                $tiedPullIds = array_map(static fn(int $floorId): int => $pullFactory->create(['floor_id' => $floorId])->id, [3, 2, 1]);

                $expectedIds[$dungeonRoute->id] = [...$tiedPullIds, $lastPull->id];
            }

            // Act
            $dungeonRoutes->load('killZones');

            // Assert
            foreach ($dungeonRoutes as $dungeonRoute) {
                $this->assertSame($expectedIds[$dungeonRoute->id], $dungeonRoute->killZones->pluck('id')->all());
            }
        } finally {
            $dungeonRoutes->each(static fn(DungeonRoute $dungeonRoute) => $dungeonRoute->delete());
        }
    }
}
