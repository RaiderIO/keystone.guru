<?php

namespace Tests\Feature\Jobs;

use App\Jobs\RefreshDiscoverCache;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Jobs')]
#[Group('Discover')]
#[Group(Tier::FULL)]
final class RefreshDiscoverCacheTest extends PublicTestCase
{
    #[Test]
    public function handle_givenNoArguments_returnsDiscoverCacheCommandCalled(): void
    {
        // Arrange
        $commands = [];
        Artisan::shouldReceive('call')
            ->once()
            ->andReturnUsing(static function (string $command) use (&$commands): int {
                $commands[] = $command;

                return 0;
            });

        // Act
        new RefreshDiscoverCache()->handle();

        // Assert
        $this->assertSame(['discover:cache'], $commands);
    }

    #[Test]
    public function handle_givenDiscoverCacheCommandFails_returnsExceptionForARetry(): void
    {
        // Arrange
        Artisan::shouldReceive('call')
            ->once()
            ->with('discover:cache')
            ->andThrow(new RuntimeException('Discover cache build failed'));

        // Assert
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Discover cache build failed');

        // Act
        new RefreshDiscoverCache()->handle();
    }
}
