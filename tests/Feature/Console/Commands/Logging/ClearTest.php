<?php

namespace Tests\Feature\Console\Commands\Logging;

use Illuminate\Support\Facades\File;
use Illuminate\Support\ServiceProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesApplicationDirectory;
use Tests\TestCases\PublicTestCase;

#[Group('Console')]
#[Group('LoggingServiceProvider')]
final class ClearTest extends PublicTestCase
{
    use CreatesApplicationDirectory;

    #[Test]
    public function handle_givenManifest_returnsNoManifest(): void
    {
        // Arrange
        $originalBootstrapPath = $this->app->bootstrapPath();
        $basePath              = $this->createBasePath([], '<?php return [];');
        $manifestPath          = sprintf('%s/bootstrap/cache/logging.php', $basePath);

        try {
            $this->app->useBootstrapPath(sprintf('%s/bootstrap', $basePath));
            self::assertFileExists($manifestPath);

            // Act
            $this->artisan('logging:clear')->assertExitCode(0);

            // Assert
            self::assertFileDoesNotExist($manifestPath);
        } finally {
            $this->app->useBootstrapPath($originalBootstrapPath);
            File::deleteDirectory($basePath);
        }
    }

    #[Test]
    public function boot_givenRegisteredProvider_returnsClearCommandForOptimizeClear(): void
    {
        // Arrange - optimize:clear itself flushes the cache store, so it is not run here

        // Act
        $optimizeClearCommands = ServiceProvider::$optimizeClearCommands;

        // Assert
        self::assertSame('logging:clear', $optimizeClearCommands['logging'] ?? null);
    }
}
