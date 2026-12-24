<?php

namespace Tests\Feature\Console\Commands\Scheduler\DungeonRoute;

use App\Console\Commands\Scheduler\DungeonRoute\RefreshOutdatedThumbnails;
use App\Models\DungeonRoute\DungeonRoute;
use App\Service\DungeonRoute\ThumbnailServiceInterface;
use App\Service\Telemetry\TelemetryServiceInterface;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Other routes in the persistent test DB may be outdated too, so assertions only ever look at this class' own ids.
 */
#[Group('Console')]
#[Group('DungeonRoute')]
#[Group('RefreshOutdatedThumbnails')]
#[Group(Tier::FULL)]
final class RefreshOutdatedThumbnailsTest extends PublicTestCase
{
    /** @var array<int, DungeonRoute> */
    private array $createdRoutes = [];

    /** @var list<int> */
    private array $queuedRouteIds = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(TelemetryServiceInterface::class, $this->createStubPublic(TelemetryServiceInterface::class));

        $this->travelTo(Carbon::now()->startOfSecond());

        $thumbnailService = $this->createStubPublic(ThumbnailServiceInterface::class);
        $thumbnailService->method('queueThumbnailRefresh')->willReturnCallback(function (DungeonRoute $dungeonRoute): bool {
            $this->queuedRouteIds[] = $dungeonRoute->id;

            return true;
        });
        app()->instance(ThumbnailServiceInterface::class, $thumbnailService);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            foreach ($this->createdRoutes as $dungeonRoute) {
                $dungeonRoute->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function handle_givenRouteEditedAfterItsThumbnail_returnsRefreshQueued(): void
    {
        // Arrange
        $outdatedRoute = $this->createRoute(updatedAt: Carbon::now()->subHour(), thumbnailUpdatedAt: Carbon::now()->subHours(2));

        // Act
        $this->artisan(RefreshOutdatedThumbnails::class)->assertSuccessful();

        // Assert
        $this->assertContains($outdatedRoute->id, $this->queuedRouteIds);
    }

    #[Test]
    public function handle_givenFreshThumbnailOrRouteStillBeingEdited_returnsNoRefreshQueued(): void
    {
        // Arrange
        $outdatedRoute = $this->createRoute(updatedAt: Carbon::now()->subHour(), thumbnailUpdatedAt: Carbon::now()->subHours(2));
        $freshRoute    = $this->createRoute(updatedAt: Carbon::now()->subHour(), thumbnailUpdatedAt: Carbon::now()->subMinutes(30));
        $editingRoute  = $this->createRoute(
            updatedAt: Carbon::now()->subMinutes(config('keystoneguru.thumbnail.refresh_min')),
            thumbnailUpdatedAt: Carbon::now()->subHours(2),
        );

        // Act
        $this->artisan(RefreshOutdatedThumbnails::class)->assertSuccessful();

        // Assert
        $this->assertContains($outdatedRoute->id, $this->queuedRouteIds);
        $this->assertNotContains($freshRoute->id, $this->queuedRouteIds);
        $this->assertNotContains($editingRoute->id, $this->queuedRouteIds);
    }

    private function createRoute(Carbon $updatedAt, Carbon $thumbnailUpdatedAt): DungeonRoute
    {
        $dungeonRoute = DungeonRoute::factory()->create(['expires_at' => null]);
        DungeonRoute::query()->whereKey($dungeonRoute->id)->update([
            'popularity'                  => 5,
            'updated_at'                  => $updatedAt,
            'thumbnail_updated_at'        => $thumbnailUpdatedAt,
            'thumbnail_refresh_queued_at' => $thumbnailUpdatedAt->copy()->subHour(),
        ]);

        $this->createdRoutes[] = $dungeonRoute;

        return $dungeonRoute;
    }
}
