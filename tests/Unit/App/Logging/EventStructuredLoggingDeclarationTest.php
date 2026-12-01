<?php

namespace Tests\Unit\App\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use SplFileInfo;
use Tests\TestCases\PublicTestCase;

/**
 * An event declared with @method but without #[LogEvent] passes PHPStan and only throws once it is logged - in
 * production typically on the error path it was meant to report. These tests catch that drift before it ships.
 */
#[Group('Logging')]
#[Group('StructuredLogging')]
#[Group('EventStructuredLogging')]
class EventStructuredLoggingDeclarationTest extends PublicTestCase
{
    #[Test]
    public function declarations_givenEveryEventLoggingInterfaceInApp_declareEachEventAsBothMethodAndAttribute(): void
    {
        // Arrange
        $interfaces = $this->findEventLoggingInterfaces(base_path('app'));

        // Act
        $mismatches = [];
        foreach ($interfaces as $interface) {
            $mismatches = array_merge($mismatches, $this->findMismatches($interface));
        }

        // Assert
        $this->assertNotEmpty($interfaces);
        $this->assertSame([], $mismatches);
    }

    #[Test]
    public function findMismatches_givenInterfaceWithOneSidedDeclarations_reportsBothSides(): void
    {
        // Arrange
        $interface = new ReflectionClass(MismatchedEventLoggingInterface::class);

        // Act
        $mismatches = $this->findMismatches($interface);

        // Assert
        $this->assertSame([
            sprintf('%s: @method declaredOnlyAsMethod has no #[LogEvent]', MismatchedEventLoggingInterface::class),
            sprintf('%s: #[LogEvent] declaredOnlyAsAttribute has no @method', MismatchedEventLoggingInterface::class),
        ], $mismatches);
    }

    #[Test]
    public function findMismatches_givenConsistentInterface_reportsNothing(): void
    {
        // Arrange
        $interface = new ReflectionClass(TestableEventLoggingInterface::class);

        // Act
        $mismatches = $this->findMismatches($interface);

        // Assert
        $this->assertSame([], $mismatches);
    }

    /**
     * @param ReflectionClass<covariant EventStructuredLoggingInterface> $interface
     *
     * @return list<string>
     */
    private function findMismatches(ReflectionClass $interface): array
    {
        preg_match_all('/@method\s+(?:static\s+)?\S+\s+(\w+)\s*\(/', $interface->getDocComment() ?: '', $matches);
        $methodNames = $matches[1];

        $attributeNames = array_map(
            static fn($attribute) => $attribute->newInstance()->name,
            $interface->getAttributes(LogEvent::class),
        );

        $mismatches = [];
        foreach (array_diff($methodNames, $attributeNames) as $name) {
            $mismatches[] = sprintf('%s: @method %s has no #[LogEvent]', $interface->getName(), $name);
        }

        foreach (array_diff($attributeNames, $methodNames) as $name) {
            $mismatches[] = sprintf('%s: #[LogEvent] %s has no @method', $interface->getName(), $name);
        }

        return $mismatches;
    }

    /**
     * @return list<ReflectionClass<covariant EventStructuredLoggingInterface>>
     */
    private function findEventLoggingInterfaces(string $directory): array
    {
        $interfaces = [];

        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory)) as $file) {
            if (!str_ends_with($file->getFilename(), 'LoggingInterface.php')) {
                continue;
            }

            $relativePath = substr($file->getPathname(), strlen($directory) + 1, -strlen('.php'));
            $className    = sprintf('App\\%s', str_replace('/', '\\', $relativePath));

            if (interface_exists($className) && is_subclass_of($className, EventStructuredLoggingInterface::class)) {
                $interfaces[] = new ReflectionClass($className);
            }
        }

        return $interfaces;
    }
}
