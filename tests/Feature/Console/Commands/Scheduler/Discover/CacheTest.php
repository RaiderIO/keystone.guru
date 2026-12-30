<?php

namespace Tests\Feature\Console\Commands\Scheduler\Discover;

use App\Console\Commands\Scheduler\Discover\Cache;
use App\Jobs\RefreshDiscoverCache;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Service\DungeonRoute\DiscoverServiceInterface;
use App\Service\Expansion\ExpansionServiceInterface;
use App\Service\Telemetry\TelemetryServiceInterface;
use Illuminate\Support\Facades\Bus;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * DiscoverService is stubbed, so the command never rewrites the real discover caches.
 */
#[Group('Console')]
#[Group('DiscoverCache')]
#[Group(Tier::FULL)]
final class CacheTest extends PublicTestCase
{
    /** @var list<string> */
    private array $calls = [];

    private ?int $seasonId = null;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(TelemetryServiceInterface::class, $this->createStubPublic(TelemetryServiceInterface::class));

        $discoverService = $this->createStubPublic(DiscoverServiceInterface::class);
        $discoverService->method('withCache')->willReturnCallback(function (bool $enabled) use ($discoverService) {
            $this->calls[] = sprintf('withCache:%s', $enabled ? 'true' : 'false');

            return $discoverService;
        });
        $discoverService->method('withExpansion')->willReturnSelf();
        $discoverService->method('withSeason')->willReturnCallback(function (?Season $season) use ($discoverService) {
            $this->seasonId = $season?->id;

            return $discoverService;
        });
        $discoverService->method('popularGroupedByDungeon')->willReturnCallback(function () {
            $this->calls[] = sprintf('popularGroupedByDungeon:%s', $this->seasonId ?? 'no season');

            return collect();
        });
        foreach (['popular', 'new'] as $method) {
            $discoverService->method($method)->willReturnCallback(function () use ($method) {
                $this->calls[] = $method;

                return collect();
            });
        }
        $discoverService->method('popularBySeason')->willReturnCallback(function ($season) {
            $this->calls[] = sprintf('popularBySeason:%d', $season->id);

            return collect();
        });
        app()->instance(DiscoverServiceInterface::class, $discoverService);
    }

    #[Test]
    public function handle_givenSyncRun_returnsCurrentExpansionAndSeasonPagesRebuiltWithTheCacheBypassed(): void
    {
        // Arrange
        $expansionService = app(ExpansionServiceInterface::class);
        $region           = GameServerRegion::getDefaultRegion();
        $currentSeason    = $expansionService->getCurrentSeason($expansionService->getCurrentExpansion($region), $region);
        $this->assertNotNull($currentSeason, 'The seeded test DB has a current season');

        // Act
        $this->artisan(Cache::class)->assertSuccessful();

        // Assert
        $this->assertSame('withCache:false', $this->calls[0] ?? null);
        $this->assertContains('popular', $this->calls);
        $this->assertContains('new', $this->calls);
        $this->assertContains(sprintf('popularBySeason:%d', $currentSeason->id), $this->calls);
        $this->assertContains('popularGroupedByDungeon:no season', $this->calls);
        $this->assertContains(sprintf('popularGroupedByDungeon:%d', $currentSeason->id), $this->calls);
    }

    #[Test]
    public function handle_givenAsyncRun_returnsRefreshJobDispatchedAndNothingCachedInline(): void
    {
        // Arrange
        Bus::fake([RefreshDiscoverCache::class]);

        // Act
        $this->artisan(Cache::class, ['--async' => '1'])->assertSuccessful();

        // Assert
        Bus::assertDispatched(RefreshDiscoverCache::class);
        $this->assertSame([], $this->calls);
    }
}
