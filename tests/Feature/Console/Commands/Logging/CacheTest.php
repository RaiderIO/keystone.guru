<?php

namespace Tests\Feature\Console\Commands\Logging;

use App\Providers\LoggingServiceProvider;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesApplicationDirectory;
use Tests\TestCases\PublicTestCase;

#[Group('Console')]
#[Group('LoggingServiceProvider')]
final class CacheTest extends PublicTestCase
{
    use CreatesApplicationDirectory;

    #[Test]
    public function handle_givenOutdatedManifestAndMemo_returnsManifestOfTheInterfacesOnDisk(): void
    {
        // Arrange
        $originalAppPath       = app_path();
        $originalBootstrapPath = $this->app->bootstrapPath();
        $basePath              = $this->createBasePath(
            ['Jobs/Logging/FirstLoggingInterface.php'],
            "<?php return ['App\\\\Jobs\\\\Logging\\\\RemovedLoggingInterface'];",
        );

        try {
            $this->app->useAppPath(sprintf('%s/app', $basePath));
            $this->app->useBootstrapPath(sprintf('%s/bootstrap', $basePath));

            self::assertSame(['App\Jobs\Logging\FirstLoggingInterface'], LoggingServiceProvider::getLoggingInterfaces());
            touch(sprintf('%s/app/Jobs/Logging/SecondLoggingInterface.php', $basePath));

            // Act
            $this->artisan('logging:cache')
                ->expectsOutput('Cached 2 logging interfaces')
                ->assertExitCode(0);

            // Assert
            self::assertSame(
                ['App\Jobs\Logging\FirstLoggingInterface', 'App\Jobs\Logging\SecondLoggingInterface'],
                require sprintf('%s/bootstrap/cache/logging.php', $basePath),
            );
        } finally {
            $this->app->useAppPath($originalAppPath);
            $this->app->useBootstrapPath($originalBootstrapPath);
            File::deleteDirectory($basePath);
        }
    }

    #[Test]
    public function handle_givenOptimize_returnsManifest(): void
    {
        // Arrange
        $originalBootstrapPath = $this->app->bootstrapPath();
        $basePath              = $this->createBasePath([]);
        $manifestPath          = sprintf('%s/bootstrap/cache/logging.php', $basePath);

        try {
            $this->app->useBootstrapPath(sprintf('%s/bootstrap', $basePath));

            // Act
            $this->artisan('optimize', ['--except' => 'config,events,routes,views'])->assertExitCode(0);

            // Assert
            self::assertFileExists($manifestPath);
            self::assertSame(LoggingServiceProvider::discoverLoggingInterfaces(), require $manifestPath);
        } finally {
            $this->app->useBootstrapPath($originalBootstrapPath);
            File::deleteDirectory($basePath);
        }
    }
}
