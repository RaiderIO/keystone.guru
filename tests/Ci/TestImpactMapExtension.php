<?php

namespace Tests\Ci;

use PHPUnit\Runner\CodeCoverage;
use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;

/**
 * Writes the test impact map to $TEST_IMPACT_MAP_OUTPUT at the end of a coverage run:
 *
 *     TEST_IMPACT_MAP_OUTPUT=test-impact-map.json vendor/bin/phpunit --coverage-text --extension 'Tests\Ci\TestImpactMapExtension'
 *
 * Built from the coverage data still in memory: serializing the per-test data of the whole suite
 * with --coverage-php takes longer than the coverage job's 45-minute budget.
 */
final class TestImpactMapExtension implements Extension
{
    public function bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void
    {
        $outputPath = getenv('TEST_IMPACT_MAP_OUTPUT');
        if ($outputPath === false || $outputPath === '') {
            return;
        }

        $facade->registerSubscriber(new TestImpactMapWriter(
            $outputPath,
            dirname(__DIR__, 2),
            getenv('GITHUB_SHA') ?: trim((string)shell_exec('git rev-parse HEAD')),
            static function (): ?array {
                $coverage = CodeCoverage::instance();

                return $coverage->isActive() ? $coverage->codeCoverage()->getData()->lineCoverage() : null;
            },
        ));
    }
}
