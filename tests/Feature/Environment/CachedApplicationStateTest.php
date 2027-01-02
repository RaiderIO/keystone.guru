<?php

namespace Tests\Feature\Environment;

use App\Http\Controllers\HealthController;
use Illuminate\Foundation\Testing\CachedState;
use Illuminate\Routing\CompiledRouteCollection;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Attributes\NeedsFullApplication;
use Tests\TestCase;
use Tests\Tier\Tier;

/**
 * Tests\TestCase boots every application of a process from the config and the routes its first test loaded
 * (WithCachedConfig, WithCachedRoutes). That snapshot is held in static properties only, so every PHPUnit process
 * and every paratest worker builds its own from the source files.
 *
 * A snapshot that picked up one test's runtime change, or that came from a cache file left in bootstrap/cache,
 * would hand the same wrong state to every later test of the process without any of them failing on it.
 */
#[Group('Environment')]
#[Group(Tier::FULL)]
#[NeedsFullApplication('It checks the application that the full tests run on')]
final class CachedApplicationStateTest extends TestCase
{
    private const string RUNTIME_APP_NAME = 'changed-by-cached-application-state-test';

    private const string RUNTIME_ROUTE_NAME = 'cached-application-state-test.runtime';

    #[Test]
    public function setUp_givenTestRun_returnsApplicationMarkedAsCached(): void
    {
        // Arrange - without the mark every test reads config/ and routes/ again

        // Act
        $configurationIsCached = $this->app->configurationIsCached();
        $routesAreCached       = $this->app->routesAreCached();

        // Assert
        $this->assertTrue($configurationIsCached);
        $this->assertTrue($routesAreCached);
        $this->assertNotNull(CachedState::$cachedConfig, 'The mark must come from the in-process snapshot, not from a cache file');
        $this->assertNotNull(CachedState::$cachedRoutes, 'The mark must come from the in-process snapshot, not from a cache file');
    }

    #[Test]
    public function setUp_givenTestRun_findsNoCacheFileInBootstrapCache(): void
    {
        // Arrange - the first application of a process boots from these files when they exist, and they outlive
        // both the run and any later change to config/, routes/ or the environment

        // Act
        $cachedConfigPath = $this->app->getCachedConfigPath();
        $cachedRoutesPath = $this->app->getCachedRoutesPath();

        // Assert
        $this->assertFileDoesNotExist($cachedConfigPath, 'The suite would run on this cached config instead of config/ - remove it with `php artisan config:clear`');
        $this->assertFileDoesNotExist($cachedRoutesPath, 'The suite would run on these cached routes instead of routes/ - remove them with `php artisan route:clear`');
    }

    #[Test]
    public function config_givenChangedAtRuntime_returnsTheChangedValue(): string
    {
        // Arrange
        $sourceAppName = config('app.name');

        // Act
        config(['app.name' => self::RUNTIME_APP_NAME]);
        Route::name(self::RUNTIME_ROUTE_NAME)->get('cached-application-state-test', [HealthController::class, 'check']);

        // Assert - the positive control for the test that depends on this one
        $this->assertNotSame(self::RUNTIME_APP_NAME, $sourceAppName);
        $this->assertSame(self::RUNTIME_APP_NAME, config('app.name'));
        $this->assertTrue(Route::has(self::RUNTIME_ROUTE_NAME));

        return $sourceAppName;
    }

    #[Test]
    #[Depends('config_givenChangedAtRuntime_returnsTheChangedValue')]
    public function setUp_givenPreviousTestChangedConfigAndRoutes_returnsTheStateOfTheSourceFiles(string $sourceAppName): void
    {
        // Arrange - the previous test ran in this process, so this application is not the one that filled the snapshot

        // Act
        $routes          = Route::getRoutes();
        $appName         = config('app.name');
        $hasRuntimeRoute = Route::has(self::RUNTIME_ROUTE_NAME);

        // Assert
        $this->assertInstanceOf(CompiledRouteCollection::class, $routes, 'This application did not boot from the snapshot');
        $this->assertSame($sourceAppName, $appName);
        $this->assertFalse($hasRuntimeRoute);
    }
}
