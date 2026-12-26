<?php

namespace Tests\Unit\Tests\Tier;

use Illuminate\Console\Application as Artisan;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Console\Kernel as ConsoleKernelContract;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Console\Kernel as FrameworkConsoleKernel;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;
use Tests\Tier\OnDemandConsoleKernel;
use Tests\Tier\Tier;

/**
 * What a test gets when it asks for a command or the schedule, compared with what the framework's own console kernel
 * collects while it boots. Nothing here touches the database: a second application does not have its schema redirects.
 */
#[Group('Tier')]
#[Group(Tier::FULL)]
final class OnDemandConsoleKernelTest extends TestCase
{
    #[Test]
    public function bootstrap_givenNothingAskedForTheSchedule_returnsWithoutReadingConsoleRoutes(): void
    {
        // Act
        $app = $this->bootAnotherApplication();

        // Assert
        $this->assertInstanceOf(OnDemandConsoleKernel::class, $app->make(ConsoleKernelContract::class));
        $this->assertTrue($app->isBooted());
        $this->assertFalse($app->resolved(Schedule::class), 'routes/console.php ran during the boot');
    }

    #[Test]
    public function all_givenFreshApplication_returnsCommandsOfFrameworkKernel(): void
    {
        // Arrange
        $expected = $this->commandNames($this->bootWithFrameworkKernel());

        // Act
        $actual = $this->commandNames($this->bootAnotherApplication());

        // Assert
        $this->assertContains('mapping:save', $expected, 'Found by scanning app/Console/Commands');
        $this->assertContains('migrate', $expected, 'Registered by a deferred provider');
        $this->assertSame($expected, $actual);
    }

    #[Test]
    public function all_givenApplicationPathsMovedBefore_returnsCommandsOfFrameworkKernelAndKeepsThePaths(): void
    {
        // Arrange
        $expected = $this->commandNames($this->bootWithFrameworkKernel());
        $app      = $this->bootAnotherApplication();
        $basePath = sprintf('%s/on-demand-console-kernel', sys_get_temp_dir());
        $app->setBasePath($basePath);
        $app->useAppPath(sprintf('%s/other-app', $basePath));
        $app->useBootstrapPath(sprintf('%s/other-bootstrap', $basePath));

        // Act
        $actual = $this->commandNames($app);

        // Assert
        $this->assertContains('mapping:save', $expected, 'Found by scanning app/Console/Commands');
        $this->assertSame($expected, $actual);
        $this->assertSame($basePath, $app->basePath());
        $this->assertSame(sprintf('%s/other-app', $basePath), $app->path());
        $this->assertSame(sprintf('%s/other-bootstrap', $basePath), $app->bootstrapPath());
    }

    #[Test]
    public function schedule_givenOnlyTheScheduleResolved_returnsEventsOfFrameworkKernel(): void
    {
        // Arrange
        $expected = $this->scheduledEvents($this->bootWithFrameworkKernel());

        // Act
        $actual = $this->scheduledEvents($this->bootAnotherApplication());

        // Assert
        $this->assertNotEmpty($expected);
        $this->assertSame($expected, $actual);
    }

    #[Test]
    public function schedule_givenCommandsAskedForFirst_returnsEveryEventOnce(): void
    {
        // Arrange
        $expected = $this->scheduledEvents($this->bootWithFrameworkKernel());
        $app      = $this->bootAnotherApplication();

        // Act
        $app->make(ConsoleKernelContract::class)->all();

        // Assert
        $this->assertNotEmpty($expected);
        $this->assertSame($expected, $this->scheduledEvents($app));
    }

    #[Test]
    public function registerCommand_givenNoCommandUsedBefore_returnsItNextToTheApplicationsCommands(): void
    {
        // Arrange
        /** @var OnDemandConsoleKernel $kernel */
        $kernel  = $this->bootAnotherApplication()->make(ConsoleKernelContract::class);
        $command = new class extends Command {
            protected $signature = 'tests:on-demand-console-kernel';
        };

        // Act
        $kernel->registerCommand($command);

        // Assert
        $this->assertSame($command, $kernel->findCommand('tests:on-demand-console-kernel'));
        $this->assertNotNull($kernel->findCommand('mapping:save'));
    }

    #[Test]
    public function all_givenDoubleForDeferredService_returnsWithTheDoubleStillBound(): void
    {
        // Arrange
        $app    = $this->bootAnotherApplication();
        $double = new \stdClass();
        $app->instance('mail.manager', $double);

        // Act
        $app->make(ConsoleKernelContract::class)->all();

        // Assert
        $this->assertSame($double, $app->make('mail.manager'));
    }

    #[Test]
    public function all_givenConsoleRoutesThatFail_throwsOnEveryCall(): void
    {
        // Arrange
        /** @var OnDemandConsoleKernel $kernel */
        $kernel = $this->bootAnotherApplication()->make(ConsoleKernelContract::class);
        $routes = tempnam(sys_get_temp_dir(), 'console-routes');
        $this->assertNotFalse($routes);
        file_put_contents($routes, '<?php throw new \RuntimeException("broken console routes");');
        $kernel->addCommandRoutePaths([$routes]);
        $messages = [];

        // Act
        try {
            for ($call = 0; $call < 2; $call++) {
                try {
                    $kernel->all();
                } catch (RuntimeException $e) {
                    $messages[] = $e->getMessage();
                }
            }
        } finally {
            unlink($routes);
        }

        // Assert
        $this->assertSame(['broken console routes', 'broken console routes'], $messages);
    }

    /**
     * The application of the first test of a process has already run its migrations through Artisan.
     */
    private function bootAnotherApplication(): Application
    {
        // Static, and filled by every boot
        Artisan::forgetBootstrappers();
        $this->refreshApplication();

        return $this->app;
    }

    private function bootWithFrameworkKernel(): Application
    {
        Artisan::forgetBootstrappers();
        /** @var Application $app */
        $app    = require Application::inferBasePath() . '/bootstrap/app.php';
        $kernel = $app->make(ConsoleKernelContract::class);
        $this->assertSame(FrameworkConsoleKernel::class, $kernel::class);
        $kernel->bootstrap();

        return $app;
    }

    /** @return list<string> */
    private function commandNames(Application $app): array
    {
        $names = array_keys($app->make(ConsoleKernelContract::class)->all());
        sort($names);

        return $names;
    }

    /** @return array<string> */
    private function scheduledEvents(Application $app): array
    {
        return array_map(
            static fn(Event $event): string => sprintf('%s %s', $event->expression, $event->command ?? $event->description),
            $app->make(Schedule::class)->events(),
        );
    }
}
