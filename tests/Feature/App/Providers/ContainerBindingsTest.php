<?php

namespace Tests\Feature\App\Providers;

use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\Dungeon\DungeonServiceInterface;
use App\Service\Image\ImageServiceInterface;
use App\Service\User\UserServiceInterface;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use ReflectionFunction;
use stdClass;
use Tests\Feature\Traits\UsesPassportKeys;
use Tests\TestCases\PublicTestCase;
use Throwable;

/**
 * scripts/ci/select-php-tests.mjs selects this file by its path for every change to a provider's bindings.
 */
#[Group('Providers')]
final class ContainerBindingsTest extends PublicTestCase
{
    use UsesPassportKeys;

    #[Test]
    public function make_givenEveryBindingOfTheApplication_returnsAnInstanceOfWhatIsBound(): void
    {
        // Arrange
        $this->usePassportKeys();
        $abstracts = $this->getApplicationBindings();

        // Act
        $failures = $this->resolveAll($abstracts);

        // Assert
        self::assertContains(CoordinatesServiceInterface::class, $abstracts);
        self::assertSame([], $failures);
    }

    #[Test]
    public function make_givenBindingsThatCannotBeBuilt_returnsThemAsFailures(): void
    {
        // Arrange
        $needsScalar = new class('') {
            public function __construct(public string $unresolvable)
            {
            }
        };
        $this->app->bind(DungeonServiceInterface::class, 'App\Service\Dungeon\MissingDungeonService');
        $this->app->bind(ImageServiceInterface::class, $needsScalar::class);
        $this->app->bind(UserServiceInterface::class, stdClass::class);

        // Act
        $failures = $this->resolveAll($this->getApplicationBindings());

        // Assert
        self::assertSame('Target class [App\Service\Dungeon\MissingDungeonService] does not exist.', $failures[DungeonServiceInterface::class] ?? null);
        self::assertStringContainsString('Unresolvable dependency', $failures[ImageServiceInterface::class] ?? '');
        self::assertSame('stdClass is not an instance of it', $failures[UserServiceInterface::class] ?? null);
        self::assertArrayNotHasKey(CoordinatesServiceInterface::class, $failures);
    }

    /**
     * What the application's own providers bind: an application class, or a package's class to one of its own.
     *
     * @return list<string>
     */
    private function getApplicationBindings(): array
    {
        $abstracts = [];
        foreach ($this->app->getBindings() as $abstract => $binding) {
            $factory = new ReflectionFunction($binding['concrete']);
            // The container wraps a bound class name in a closure of its own
            $concrete = $factory->getClosureUsedVariables()['concrete'] ?? null;

            foreach ([$abstract, $concrete, $factory->getClosureScopeClass()?->getName()] as $className) {
                if (is_string($className) && str_starts_with($className, 'App\\')) {
                    $abstracts[] = $abstract;
                    break;
                }
            }
        }

        return $abstracts;
    }

    /**
     * @param  list<string>          $abstracts
     * @return array<string, string> Why each abstract that does not resolve failed
     */
    private function resolveAll(array $abstracts): array
    {
        Http::preventStrayRequests();

        $failures = [];
        foreach ($abstracts as $abstract) {
            try {
                $instance = $this->app->make($abstract);
            } catch (Throwable $throwable) {
                $failures[$abstract] = $throwable->getMessage();
                continue;
            }

            if (!$instance instanceof $abstract) {
                $failures[$abstract] = sprintf('%s is not an instance of it', get_debug_type($instance));
            }
        }

        return $failures;
    }
}
