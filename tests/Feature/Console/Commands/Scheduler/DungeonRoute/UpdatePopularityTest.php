<?php

namespace Tests\Feature\Console\Commands\Scheduler\DungeonRoute;

use App\Console\Commands\Scheduler\DungeonRoute\UpdatePopularity;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\PageView;
use App\Models\PublishedState;
use App\Service\Telemetry\TelemetryServiceInterface;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('DungeonRoute')]
#[Group('UpdatePopularity')]
#[Group(Tier::FULL)]
final class UpdatePopularityTest extends PublicTestCase
{
    use CreatesDungeon;

    private const int VIEW_COUNT = 3;

    /** @var array<int, DungeonRoute> */
    private array $createdRoutes = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(TelemetryServiceInterface::class, $this->createStubPublic(TelemetryServiceInterface::class));

        $this->travelTo(Carbon::now()->startOfSecond());
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            foreach ($this->createdRoutes as $dungeonRoute) {
                PageView::query()
                    ->where('model_class', DungeonRoute::class)
                    ->where('model_id', $dungeonRoute->id)
                    ->delete();
                $dungeonRoute->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function handle_givenRouteWithRecentPageViews_returnsPopularitySetToItsViewCount(): void
    {
        // Arrange
        $viewedRoute = $this->createRoute(0);
        $this->createPageViews($viewedRoute, self::VIEW_COUNT, Carbon::now()->subDay());

        // Act
        $this->artisan(UpdatePopularity::class)->assertSuccessful();

        // Assert
        $this->assertSame(self::VIEW_COUNT, $viewedRoute->refresh()->popularity);
    }

    #[Test]
    public function handle_givenRouteWithOnlyPageViewsOutsideThePopularWindow_returnsPopularityReset(): void
    {
        // Arrange
        $viewedRoute = $this->createRoute(0);
        $this->createPageViews($viewedRoute, self::VIEW_COUNT, Carbon::now()->subDay());
        $staleRoute = $this->createRoute(7);
        $this->createPageViews(
            $staleRoute,
            self::VIEW_COUNT,
            Carbon::now()->subDays(config('keystoneguru.discover.service.popular_days'))->subMinute(),
        );

        // Act
        $this->artisan(UpdatePopularity::class)->assertSuccessful();

        // Assert
        $this->assertSame(self::VIEW_COUNT, $viewedRoute->refresh()->popularity);
        $this->assertSame(0, $staleRoute->refresh()->popularity);
    }

    private function createRoute(int $popularity): DungeonRoute
    {
        $dungeon      = $this->createDungeon();
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $dungeon->mappingVersions()->firstOrFail()->id,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            'expires_at'         => null,
            'popularity'         => $popularity,
        ]);

        $this->createdRoutes[] = $dungeonRoute;

        return $dungeonRoute;
    }

    private function createPageViews(DungeonRoute $dungeonRoute, int $count, Carbon $createdAt): void
    {
        for ($i = 0; $i < $count; $i++) {
            $pageView = PageView::create([
                'user_id'     => -1,
                'model_id'    => $dungeonRoute->id,
                'model_class' => DungeonRoute::class,
                'session_id'  => sprintf('update-popularity-command-test-%d', $i),
            ]);
            PageView::query()->whereKey($pageView->id)->update(['created_at' => $createdAt]);
        }
    }
}
