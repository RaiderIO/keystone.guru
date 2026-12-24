<?php

namespace Tests\Feature\Jobs;

use App\Jobs\DropCaches;
use App\Service\Cache\CacheServiceInterface;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Jobs')]
#[Group('Cache')]
#[Group(Tier::FULL)]
final class DropCachesTest extends PublicTestCase
{
    #[Test]
    public function handle_givenCaches_returnsCachesDroppedThenViewsRecached(): void
    {
        // Arrange
        $calls = [];

        $cacheService = $this->createMockPublic(CacheServiceInterface::class);
        $cacheService->expects($this->once())->method('dropCaches')->willReturnCallback(static function () use (&$calls): void {
            $calls[] = 'dropCaches';
        });

        Artisan::shouldReceive('call')
            ->once()
            ->with('keystoneguru:view', ['operation' => 'cache'])
            ->andReturnUsing(static function () use (&$calls): int {
                $calls[] = 'keystoneguru:view cache';

                return 0;
            });

        // Act
        new DropCaches()->handle($cacheService);

        // Assert
        $this->assertSame(['dropCaches', 'keystoneguru:view cache'], $calls);
    }

    #[Test]
    public function handle_givenDropCachesFails_returnsExceptionWithoutRecachingViews(): void
    {
        // Arrange
        $cacheService = $this->createMockPublic(CacheServiceInterface::class);
        $cacheService->expects($this->once())->method('dropCaches')->willThrowException(new RuntimeException('Redis went away'));

        Artisan::shouldReceive('call')->never();

        // Assert
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Redis went away');

        // Act
        new DropCaches()->handle($cacheService);
    }
}
