<?php

namespace Tests\Feature\Console\Commands\Scheduler\DungeonRoute;

use App\Console\Commands\Scheduler\DungeonRoute\UpdateRating;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteRating;
use App\Service\Telemetry\TelemetryServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('DungeonRoute')]
#[Group('UpdateRating')]
#[Group(Tier::FULL)]
final class UpdateRatingTest extends PublicTestCase
{
    /** @var array<int, DungeonRoute> */
    private array $createdRoutes = [];

    #[\Override]
    protected function tearDown(): void
    {
        try {
            foreach ($this->createdRoutes as $dungeonRoute) {
                DungeonRouteRating::query()->where('dungeon_route_id', $dungeonRoute->id)->delete();
                $dungeonRoute->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function handle_givenRouteWithRatings_returnsTruncatedAverageAndCountStored(): void
    {
        // Arrange
        $ratedRoute = $this->createRoute();
        foreach ([4, 5, 5] as $userId => $rating) {
            DungeonRouteRating::create([
                'dungeon_route_id' => $ratedRoute->id,
                'user_id'          => $userId + 1,
                'rating'           => $rating,
            ]);
        }

        // Act
        $this->artisan(UpdateRating::class)->assertSuccessful();

        // Assert
        $ratedRoute->refresh();
        $this->assertEqualsWithDelta(4.6, $ratedRoute->rating, 0.001);
        $this->assertSame(3, $ratedRoute->rating_count);
    }

    #[Test]
    public function handle_givenRouteWithoutRatings_returnsRatingUntouched(): void
    {
        // Arrange
        $ratedRoute = $this->createRoute();
        DungeonRouteRating::create([
            'dungeon_route_id' => $ratedRoute->id,
            'user_id'          => 1,
            'rating'           => 8,
        ]);
        $unratedRoute = $this->createRoute();
        DungeonRoute::query()->whereKey($unratedRoute->id)->update(['rating' => 3, 'rating_count' => 7]);

        // Act
        $this->artisan(UpdateRating::class)->assertSuccessful();

        // Assert
        $this->assertEqualsWithDelta(8.0, $ratedRoute->refresh()->rating, 0.001);
        $unratedRoute->refresh();
        $this->assertEqualsWithDelta(3.0, $unratedRoute->rating, 0.001);
        $this->assertSame(7, $unratedRoute->rating_count);
    }

    private function createRoute(): DungeonRoute
    {
        $dungeonRoute = DungeonRoute::factory()->create(['expires_at' => null]);

        $this->createdRoutes[] = $dungeonRoute;

        return $dungeonRoute;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(TelemetryServiceInterface::class, $this->createStubPublic(TelemetryServiceInterface::class));
    }
}
