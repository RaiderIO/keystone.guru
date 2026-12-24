<?php

namespace Tests\Feature\App\Jobs;

use App\Jobs\RefreshEnemyForces;
use App\Models\DungeonRoute\DungeonRoute;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('DungeonRoute')]
#[Group(Tier::FULL)]
final class RefreshEnemyForcesTest extends PublicTestCase
{
    private const string BACKDATED_AT = '2026-01-01 00:00:00';

    #[Test]
    public function handle_givenStaleEnemyForces_correctsThemWithoutMovingTheTimestamps(): void
    {
        $dungeonRoute = null;

        try {
            // Arrange - a route without pulls has 0 enemy forces
            $dungeonRoute = DungeonRoute::factory()->create();
            $dungeonRoute->killZones()->delete();
            DungeonRoute::query()->whereKey($dungeonRoute->id)->toBase()->update([
                'enemy_forces'       => 123,
                'updated_at'         => self::BACKDATED_AT,
                'content_updated_at' => self::BACKDATED_AT,
            ]);

            // Act
            new RefreshEnemyForces($dungeonRoute->id)->handle();

            // Assert
            $fresh = self::freshModel($dungeonRoute);
            $this->assertSame(0, $fresh->enemy_forces);
            $this->assertSame(self::BACKDATED_AT, $fresh->updated_at->toDateTimeString());
            $this->assertSame(self::BACKDATED_AT, $fresh->content_updated_at?->toDateTimeString());
        } finally {
            $dungeonRoute?->delete();
        }
    }
}
