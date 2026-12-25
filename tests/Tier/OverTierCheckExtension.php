<?php

namespace Tests\Tier;

use Closure;
use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Event\Test\Passed;
use PHPUnit\Event\Test\PassedSubscriber;
use PHPUnit\Event\TestRunner\ExecutionFinished;
use PHPUnit\Event\TestRunner\ExecutionFinishedSubscriber;
use PHPUnit\Event\TestRunner\ExecutionStarted;
use PHPUnit\Event\TestRunner\ExecutionStartedSubscriber;
use PHPUnit\Runner\Extension\ChildProcessExtension;
use PHPUnit\Runner\Extension\ChildProcessFacade;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;
use ReflectionClass;
use ReflectionMethod;
use Tests\Attributes\NeedsFullApplication;

/**
 * Runs every test on the light runtime and writes the ones that pass there to OVER_TIER_REPORT, one per
 * line after a line with the number of tests that ran. scripts/ci/check-over-tier.sh loads it, for tests that declare
 * the full tier; most of those fail here, which is what they should do.
 *
 * No leak guard runs here. The light runtime refuses a query through Laravel, but not a connection a test opens itself:
 * the script makes sure that one finds no server.
 */
final class OverTierCheckExtension implements ChildProcessExtension
{
    public const string REPORT_VARIABLE = 'OVER_TIER_REPORT';

    /** @var array<class-string, array<string, int>> Test class => its test methods => how many of their data sets have not passed (yet) */
    private array $notPassed = [];

    private int $testCount = 0;

    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        Tier::forceLight();

        // PHPUnit hands a subscriber one type of event, however many interfaces it implements
        $facade->registerSubscribers(
            new readonly class ($this->expect(...)) implements ExecutionStartedSubscriber {
                public function __construct(private Closure $listener)
                {
                }

                public function notify(ExecutionStarted $event): void
                {
                    ($this->listener)($event);
                }
            },
            new readonly class ($this->pass(...)) implements PassedSubscriber {
                public function __construct(private Closure $listener)
                {
                }

                public function notify(Passed $event): void
                {
                    ($this->listener)($event);
                }
            },
            new readonly class ($this->report(...)) implements ExecutionFinishedSubscriber {
                public function __construct(private Closure $listener)
                {
                }

                public function notify(ExecutionFinished $event): void
                {
                    ($this->listener)();
                }
            },
        );
    }

    /**
     * A test in a process of its own; the main process gets its result.
     */
    public function bootstrapChildProcess(Configuration $configuration, ChildProcessFacade $facade, ParameterCollection $parameters): void
    {
        Tier::forceLight();
    }

    public function shutdownChildProcess(): void
    {
    }

    private function expect(ExecutionStarted $event): void
    {
        $this->testCount = $event->testSuite()->count();

        foreach ($event->testSuite()->tests() as $test) {
            if ($test instanceof TestMethod) {
                $this->notPassed[$test->className()][$test->methodName()] ??= 0;
                $this->notPassed[$test->className()][$test->methodName()]++;
            }
        }
    }

    private function pass(Passed $event): void
    {
        $test = $event->test();
        if ($test instanceof TestMethod) {
            $this->notPassed[$test->className()][$test->methodName()]--;
        }
    }

    private function report(): void
    {
        $undeclaredFullTests = UndeclaredFullTests::fromFile();
        $overTier            = [];
        foreach ($this->notPassed as $className => $methods) {
            if ($undeclaredFullTests->contains($className)) {
                continue;
            }

            foreach (array_keys($methods, 0, true) as $methodName) {
                if (!self::statesItsReason($className, $methodName)) {
                    $overTier[] = sprintf('%s::%s', $className, $methodName);
                }
            }
        }

        file_put_contents((string)getenv(self::REPORT_VARIABLE), implode("\n", [$this->testCount, ...$overTier, '']));
    }

    /**
     * @param class-string $className
     */
    private static function statesItsReason(string $className, string $methodName): bool
    {
        foreach ([new ReflectionMethod($className, $methodName), new ReflectionClass($className)] as $declaration) {
            foreach ($declaration->getAttributes(NeedsFullApplication::class) as $attribute) {
                if (trim($attribute->newInstance()->reason) !== '') {
                    return true;
                }
            }
        }

        return false;
    }
}
