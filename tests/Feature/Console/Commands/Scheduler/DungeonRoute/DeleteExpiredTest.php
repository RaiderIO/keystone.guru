<?php

namespace Tests\Feature\Console\Commands\Scheduler\DungeonRoute;

use App\Console\Commands\Scheduler\DungeonRoute\DeleteExpired;
use App\Models\Brushline;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\KillZone\KillZone;
use App\Models\Path;
use App\Models\PublishedState;
use App\Service\Telemetry\TelemetryServiceInterface;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * The command scans every route in the persistent test DB, so assertions only ever look at this class' own ids.
 */
#[Group('Console')]
#[Group('DungeonRoute')]
#[Group('DeleteExpired')]
#[Group(Tier::FULL)]
final class DeleteExpiredTest extends PublicTestCase
{
    /** @var array<int, DungeonRoute> */
    private array $createdRoutes = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(TelemetryServiceInterface::class, $this->createStubPublic(TelemetryServiceInterface::class));

        // In the past, so the command never deletes a route that is not already expired by the real clock
        $this->travelTo(Carbon::now()->subHour()->startOfSecond());
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            foreach ($this->createdRoutes as $dungeonRoute) {
                DungeonRoute::query()->find($dungeonRoute->id)?->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function handle_givenExpiredSandboxRoute_returnsRouteDeletedWithItsChildren(): void
    {
        // Arrange
        $expiredRoute = $this->createRoute(Carbon::now()->subMinute());
        $killZone     = KillZone::factory()->create([
            'dungeon_route_id' => $expiredRoute->id,
            'floor_id'         => null,
        ]);
        $floorId   = $expiredRoute->dungeon->floors()->firstOrFail()->id;
        $brushline = Brushline::create([
            'dungeon_route_id' => $expiredRoute->id,
            'floor_id'         => $floorId,
            'polyline_id'      => -1,
        ]);
        $path = Path::create([
            'dungeon_route_id' => $expiredRoute->id,
            'floor_id'         => $floorId,
            'polyline_id'      => -1,
        ]);

        // Act
        $this->artisan(DeleteExpired::class)->assertSuccessful();

        // Assert
        $this->assertDatabaseMissing('dungeon_routes', ['id' => $expiredRoute->id]);
        $this->assertDatabaseMissing('kill_zones', ['id' => $killZone->id]);
        $this->assertDatabaseMissing('brushlines', ['id' => $brushline->id]);
        $this->assertDatabaseMissing('paths', ['id' => $path->id]);
    }

    #[Test]
    public function handle_givenUnexpiredSandboxRouteAndPermanentRoute_returnsBothKept(): void
    {
        // Arrange
        $expiredRoute   = $this->createRoute(Carbon::now()->subMinute());
        $unexpiredRoute = $this->createRoute(Carbon::now()->addMinute());
        $permanentRoute = $this->createRoute(null);

        // Act
        $this->artisan(DeleteExpired::class)->assertSuccessful();

        // Assert
        $this->assertDatabaseMissing('dungeon_routes', ['id' => $expiredRoute->id]);
        $this->assertDatabaseHas('dungeon_routes', ['id' => $unexpiredRoute->id]);
        $this->assertDatabaseHas('dungeon_routes', ['id' => $permanentRoute->id]);
    }

    #[Test]
    public function handle_givenRouteExpiringAtExactlyNow_returnsRouteKept(): void
    {
        // Arrange
        $justExpiredRoute = $this->createRoute(Carbon::now()->subSecond());
        $boundaryRoute    = $this->createRoute(Carbon::now());

        // Act
        $this->artisan(DeleteExpired::class)->assertSuccessful();

        // Assert
        $this->assertDatabaseMissing('dungeon_routes', ['id' => $justExpiredRoute->id]);
        $this->assertDatabaseHas('dungeon_routes', ['id' => $boundaryRoute->id]);
    }

    private function createRoute(?Carbon $expiresAt): DungeonRoute
    {
        $dungeonRoute = DungeonRoute::factory()->create([
            'expires_at'         => $expiresAt,
            'published_state_id' => $expiresAt === null
                ? PublishedState::ALL[PublishedState::WORLD]
                : PublishedState::ALL[PublishedState::UNPUBLISHED],
        ]);

        $this->createdRoutes[] = $dungeonRoute;

        return $dungeonRoute;
    }
}
