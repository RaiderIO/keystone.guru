<?php

namespace Tests\Budget;

use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;

/**
 * Records what every test used in the directory $TEST_USAGE_DIR names, one file per process, for
 * scripts/ci/test-budgets.php. Does nothing without that variable.
 */
final class TestUsageExtension implements Extension
{
    public const string DIRECTORY_VARIABLE = 'TEST_USAGE_DIR';

    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        $directory = getenv(self::DIRECTORY_VARIABLE);
        if ($directory === false || $directory === '') {
            return;
        }

        $recorder = new TestUsageRecorder($directory);
        $facade->registerSubscribers(new TestStartedSubscriber(), new TestPassedSubscriber($recorder), new TestFinishedSubscriber($recorder));
    }
}
