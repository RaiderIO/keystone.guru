<?php

namespace Tests\Unit\App\Providers;

use App\Exceptions\Logging\HandlerLoggingInterface;
use App\Providers\LoggingServiceProvider;
use App\Service\CombatLog\Filters\Logging\BaseCombatFilterLoggingInterface;
use App\Service\Patreon\Logging\PatreonServiceLoggingInterface;
use Illuminate\Container\Container;
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\File;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Finder\Finder;
use Tests\Fixtures\Traits\CreatesApplicationDirectory;
use Tests\TestCases\PublicTestCase;

#[Group('Providers')]
#[Group('LoggingServiceProvider')]
class LoggingServiceProviderTest extends PublicTestCase
{
    use CreatesApplicationDirectory;

    private const string LOGGING_INTERFACE_PATTERN = '/^App\\\\(?:\w+\\\\)+Logging\\\\\w+LoggingInterface$/';

    #[Test]
    public function getLoggingInterfaces_GivenConventionCompliantCodebase_ShouldDiscoverInterfacesAtAllDepths(): void
    {
        // Act
        $loggingInterfaces = LoggingServiceProvider::getLoggingInterfaces();

        // Assert
        // One interface per directory depth that occurs in the codebase - a glob pattern regression would drop one of these
        self::assertContains(HandlerLoggingInterface::class, $loggingInterfaces);
        self::assertContains(PatreonServiceLoggingInterface::class, $loggingInterfaces);
        self::assertContains(BaseCombatFilterLoggingInterface::class, $loggingInterfaces);
    }

    #[Test]
    public function getLoggingInterfaces_givenLoggingInterfacesAtAnyDepthOnDisk_returnsExactlyThose(): void
    {
        // Arrange
        $loggingInterfacesOnDisk = $this->findLoggingInterfacesOnDisk();

        // Act
        $loggingInterfaces = LoggingServiceProvider::getLoggingInterfaces();

        // Assert
        self::assertNotEmpty($loggingInterfacesOnDisk);
        self::assertEqualsCanonicalizing($loggingInterfacesOnDisk, $loggingInterfaces);
    }

    #[Test]
    public function getLoggingInterfaces_givenAnotherAppPath_returnsThatPathsInterfacesByDepthThenName(): void
    {
        // Arrange
        $originalAppPath = app_path();
        $basePath        = $this->createBasePath([
            'Alpha/Fixture/Logging/DeepLoggingInterface.php',
            'Jobs/Logging/ShallowBLoggingInterface.php',
            'Jobs/Logging/ShallowALoggingInterface.php',
            'Jobs/Logging/ShallowALogging.php',
        ]);

        try {
            $this->app->useAppPath(sprintf('%s/app', $basePath));

            // Act
            $loggingInterfaces = LoggingServiceProvider::getLoggingInterfaces();

            // Assert
            self::assertSame([
                'App\Jobs\Logging\ShallowALoggingInterface',
                'App\Jobs\Logging\ShallowBLoggingInterface',
                'App\Alpha\Fixture\Logging\DeepLoggingInterface',
            ], $loggingInterfaces);
        } finally {
            $this->app->useAppPath($originalAppPath);
            File::deleteDirectory($basePath);
        }
    }

    #[Test]
    public function register_givenLoggingInterfacesAtAnyDepthOnDisk_bindsExactlyThose(): void
    {
        // Arrange
        $loggingInterfacesOnDisk = $this->findLoggingInterfacesOnDisk();

        // Act
        $boundLoggingInterfaces = $this->getBoundLoggingInterfaces($this->app);

        // Assert
        self::assertNotEmpty($loggingInterfacesOnDisk);
        self::assertEqualsCanonicalizing($loggingInterfacesOnDisk, $boundLoggingInterfaces);
    }

    #[Test]
    public function register_GivenDiscoveredLoggingInterfaces_ShouldResolveConventionBoundImplementations(): void
    {
        // Arrange
        $loggingInterfaces = LoggingServiceProvider::getLoggingInterfaces();

        self::assertNotEmpty($loggingInterfaces);

        foreach ($loggingInterfaces as $loggingInterface) {
            // Act
            $instance = app($loggingInterface);

            // Assert
            self::assertInstanceOf($loggingInterface, $instance);
        }
    }

    #[Test]
    public function register_givenSecondApplicationInSameProcess_bindsWithoutReadingTheDiskAgain(): void
    {
        // Arrange
        $testApplication = Container::getInstance();
        $basePath        = $this->createBasePath(['Jobs/Logging/FirstLoggingInterface.php']);

        try {
            $firstApplication = new Application($basePath);
            (new LoggingServiceProvider($firstApplication))->register();

            touch(sprintf('%s/app/Jobs/Logging/SecondLoggingInterface.php', $basePath));
            $secondApplication = new Application($basePath);

            // Act
            (new LoggingServiceProvider($secondApplication))->register();

            // Assert
            self::assertSame(
                ['App\Jobs\Logging\FirstLoggingInterface'],
                $this->getBoundLoggingInterfaces($firstApplication),
            );
            self::assertSame(
                ['App\Jobs\Logging\FirstLoggingInterface'],
                $this->getBoundLoggingInterfaces($secondApplication),
            );
        } finally {
            Container::setInstance($testApplication);
            File::deleteDirectory($basePath);
        }
    }

    #[Test]
    public function register_givenManifest_bindsTheListOfTheManifest(): void
    {
        // Arrange
        $testApplication = Container::getInstance();
        $basePath        = $this->createBasePath(
            ['Jobs/Logging/OnDiskLoggingInterface.php'],
            sprintf('<?php return %s;', var_export([
                PatreonServiceLoggingInterface::class,
                'App\Jobs\Logging\RemovedLoggingInterface',
            ], true)),
        );

        try {
            $application = $this->createWebApplication($basePath);

            // Act
            (new LoggingServiceProvider($application))->register();

            // Assert
            self::assertSame(
                [PatreonServiceLoggingInterface::class, 'App\Jobs\Logging\RemovedLoggingInterface'],
                $this->getBoundLoggingInterfaces($application),
            );
        } finally {
            Container::setInstance($testApplication);
            File::deleteDirectory($basePath);
        }
    }

    #[Test]
    public function register_givenManifestInConsoleProcess_bindsTheInterfacesOnDisk(): void
    {
        // Arrange
        $testApplication = Container::getInstance();
        $basePath        = $this->createBasePath(
            ['Jobs/Logging/OnDiskLoggingInterface.php'],
            "<?php return ['App\\\\Jobs\\\\Logging\\\\RemovedLoggingInterface'];",
        );

        try {
            $application = new Application($basePath);
            $application->instance('config_loaded_from_cache', true);

            // Act
            (new LoggingServiceProvider($application))->register();

            // Assert
            self::assertTrue($application->runningInConsole());
            self::assertSame(
                ['App\Jobs\Logging\OnDiskLoggingInterface'],
                $this->getBoundLoggingInterfaces($application),
            );
        } finally {
            Container::setInstance($testApplication);
            File::deleteDirectory($basePath);
        }
    }

    #[Test]
    public function register_givenManifestWithoutCachedConfiguration_bindsTheInterfacesOnDisk(): void
    {
        // Arrange
        $testApplication = Container::getInstance();
        $basePath        = $this->createBasePath(
            ['Jobs/Logging/OnDiskLoggingInterface.php'],
            "<?php return ['App\\\\Jobs\\\\Logging\\\\RemovedLoggingInterface'];",
        );

        try {
            $application = $this->createWebApplication($basePath, configurationIsCached: false);

            // Act
            (new LoggingServiceProvider($application))->register();

            // Assert
            self::assertSame(
                ['App\Jobs\Logging\OnDiskLoggingInterface'],
                $this->getBoundLoggingInterfaces($application),
            );
        } finally {
            Container::setInstance($testApplication);
            File::deleteDirectory($basePath);
        }
    }

    #[Test]
    #[DataProvider('unusableManifestProvider')]
    public function register_givenUnusableManifest_bindsTheInterfacesOnDisk(string $manifest): void
    {
        // Arrange
        $testApplication = Container::getInstance();
        $basePath        = $this->createBasePath(['Jobs/Logging/OnDiskLoggingInterface.php'], $manifest);

        try {
            $application = $this->createWebApplication($basePath);

            // Act
            (new LoggingServiceProvider($application))->register();

            // Assert
            self::assertSame(
                ['App\Jobs\Logging\OnDiskLoggingInterface'],
                $this->getBoundLoggingInterfaces($application),
            );
        } finally {
            Container::setInstance($testApplication);
            File::deleteDirectory($basePath);
        }
    }

    /** @return array<string, array{string}> */
    public static function unusableManifestProvider(): array
    {
        return [
            'empty file'    => [''],
            'half written'  => ["<?php return array (\n  0 => 'App\\\\Jobs"],
            'missing class' => ['<?php return [App\Jobs\Logging\Removed::NAME];'],
            'empty list'    => ['<?php return [];'],
        ];
    }

    /** Sets what LoadConfiguration sets before the providers register, so no test has to write a configuration cache. */
    private function createWebApplication(string $basePath, bool $configurationIsCached = true): Application
    {
        $application = new class($basePath) extends Application {
            #[Override]
            public function runningInConsole(): bool
            {
                return false;
            }
        };
        $application->instance('config_loaded_from_cache', $configurationIsCached);

        return $application;
    }

    /**
     * Walks app/ to any depth rather than with the provider's glob patterns, so that an interface in a directory
     * those patterns do not reach is found here. app/Logging itself holds the base contracts, which are never bound.
     *
     * @return array<int, string>
     */
    private function findLoggingInterfacesOnDisk(): array
    {
        $result = [];

        $files = Finder::create()->files()->in(app_path())->name('*LoggingInterface.php');
        foreach ($files as $file) {
            $relativeDirectory = $file->getRelativePath();
            if (basename($relativeDirectory) !== 'Logging' || $relativeDirectory === 'Logging') {
                continue;
            }

            $result[] = sprintf(
                'App\\%s\\%s',
                str_replace('/', '\\', $relativeDirectory),
                $file->getBasename('.php'),
            );
        }

        return $result;
    }

    /** @return array<int, string> */
    private function getBoundLoggingInterfaces(Container $container): array
    {
        return array_values(array_filter(
            array_keys($container->getBindings()),
            static fn(string $abstract): bool => preg_match(self::LOGGING_INTERFACE_PATTERN, $abstract) === 1,
        ));
    }
}
