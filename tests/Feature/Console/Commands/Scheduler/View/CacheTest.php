<?php

namespace Tests\Feature\Console\Commands\Scheduler\View;

use App\Console\Commands\Scheduler\View\Cache;
use App\Models\GameServerRegion;
use App\Service\Telemetry\TelemetryServiceInterface;
use App\Service\View\ViewServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * ViewService is stubbed, so the command never rewrites the real view caches.
 */
#[Group('Console')]
#[Group('ViewCache')]
#[Group(Tier::FULL)]
final class CacheTest extends PublicTestCase
{
    private int $warmGlobalCachesCalls = 0;

    /** @var array<int, bool> Region id => the useCache flag it was refreshed with */
    private array $refreshedRegions = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(TelemetryServiceInterface::class, $this->createStubPublic(TelemetryServiceInterface::class));

        $viewService = $this->createStubPublic(ViewServiceInterface::class);
        $viewService->method('warmGlobalCaches')->willReturnCallback(function (): void {
            $this->warmGlobalCachesCalls++;
        });
        $viewService->method('getGameServerRegionViewVariables')->willReturnCallback(
            function (GameServerRegion $gameServerRegion, bool $useCache = true): array {
                $this->refreshedRegions[$gameServerRegion->id] = $useCache;

                return [];
            },
        );
        app()->instance(ViewServiceInterface::class, $viewService);
    }

    #[Test]
    public function handle_givenCacheOperation_returnsGlobalAndEveryRegionCacheRebuiltWithoutReadingTheOldCache(): void
    {
        // Arrange
        $expectedRegions = GameServerRegion::query()->pluck('id')
            ->mapWithKeys(static fn(int $id) => [$id => false])
            ->all();

        // Act
        $this->artisan(Cache::class, ['operation' => 'cache'])->assertSuccessful();

        // Assert
        $this->assertSame(1, $this->warmGlobalCachesCalls);
        $this->assertNotEmpty($expectedRegions);
        $this->assertEqualsCanonicalizing($expectedRegions, $this->refreshedRegions);
    }

    #[Test]
    public function handle_givenUnknownOperation_returnsNothingCached(): void
    {
        // Arrange
        $operation = 'flush';

        // Act
        $this->artisan(Cache::class, ['operation' => $operation])
            ->expectsOutput('No operation passed!')
            ->assertSuccessful();

        // Assert
        $this->assertSame(0, $this->warmGlobalCachesCalls);
        $this->assertSame([], $this->refreshedRegions);
    }
}
