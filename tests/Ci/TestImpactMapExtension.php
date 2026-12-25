<?php

namespace Tests\Ci;

use PHPUnit\Runner\CodeCoverage;
use PHPUnit\Runner\Extension\Extension;
use PHPUnit\Runner\Extension\Facade;
use PHPUnit\Runner\Extension\ParameterCollection;
use PHPUnit\TextUI\Configuration\Configuration;
use SebastianBergmann\CodeCoverage\Node\Directory;
use SebastianBergmann\CodeCoverage\Node\File;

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

        $viewRecorder = new RenderedViewRecorder();
        RecordingViewServiceProvider::recordTo($viewRecorder);

        $facade->registerSubscriber(new MemoryLimitRestorer((string)ini_get('memory_limit')));
        $facade->registerSubscriber(new RenderedViewTestStarted($viewRecorder));
        $facade->registerSubscriber(new RenderedViewTestFinished($viewRecorder));
        $facade->registerSubscriber(new TestImpactMapWriter(
            $outputPath,
            dirname(__DIR__, 2),
            getenv('GITHUB_SHA') ?: trim((string)shell_exec('git rev-parse HEAD')),
            static function (): ?array {
                $coverage = CodeCoverage::instance();

                return $coverage->isActive() ? self::fileCoverages($coverage->codeCoverage()->getReport()) : null;
            },
            $viewRecorder->testClassesByPath(...),
        ));
    }

    /**
     * @return list<FileCoverage>
     */
    private static function fileCoverages(Directory $report): array
    {
        $fileCoverages = [];
        foreach ($report as $node) {
            if (!$node instanceof File) {
                continue;
            }

            $functionRanges = [];
            foreach (array_merge(array_values($node->classes()), array_values($node->traits())) as $classOrTrait) {
                foreach ($classOrTrait->methods as $method) {
                    $functionRanges[] = [$method->startLine, $method->endLine];
                }
            }

            foreach ($node->functions() as $function) {
                $functionRanges[] = [$function->startLine, $function->endLine];
            }

            $fileCoverages[] = new FileCoverage(
                $node->pathAsString(),
                (string)file_get_contents($node->pathAsString()),
                self::lineCoverageByTestId($node),
                $functionRanges,
            );
        }

        return $fileCoverages;
    }

    /**
     * The report keys each line's tests by an index into the file's test data; resolve them to test ids.
     *
     * @return array<int, list<string>|null>
     */
    private static function lineCoverageByTestId(File $node): array
    {
        $testData = $node->testData();

        $lineCoverage = [];
        foreach ($node->lineCoverageData() as $line => $hitsByTestIndex) {
            $lineCoverage[$line] = $hitsByTestIndex === null ? null : array_map(
                static fn(int $testIndex): string => $testData[$testIndex]['name'],
                array_keys($hitsByTestIndex),
            );
        }

        return $lineCoverage;
    }
}
