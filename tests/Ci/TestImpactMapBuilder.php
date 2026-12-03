<?php

namespace Tests\Ci;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Reduces PHPUnit's per-test line coverage to the source file => test classes map that
 * scripts/ci/select-php-tests.mjs reads to pick the tests a pull request needs.
 */
final class TestImpactMapBuilder
{
    public const int VERSION = 1;

    /**
     * @param  array<string, array<int, list<string>|null>>                                                 $lineCoverage Absolute file path => line => test ids, as returned
     *                                                                                                                    by ProcessedCodeCoverageData::lineCoverage()
     * @return array{version: int, commit: string, generatedAt: string, files: array<string, list<string>>}
     */
    public function build(array $lineCoverage, string $rootDir, string $commit, DateTimeImmutable $generatedAt): array
    {
        $rootPrefix = sprintf('%s/', rtrim($rootDir, '/'));
        $files      = [];

        foreach ($lineCoverage as $absolutePath => $lines) {
            if (!str_starts_with($absolutePath, $rootPrefix)) {
                continue;
            }

            $testClasses = [];
            foreach ($lines as $testIds) {
                foreach ($testIds ?? [] as $testId) {
                    $testClass = $this->testClassFromId($testId);
                    if ($testClass !== null) {
                        $testClasses[$testClass] = true;
                    }
                }
            }

            $testClasses = array_keys($testClasses);
            sort($testClasses);

            $files[substr($absolutePath, strlen($rootPrefix))] = $testClasses;
        }

        ksort($files);

        return [
            'version'     => self::VERSION,
            'commit'      => $commit,
            'generatedAt' => $generatedAt->format(DateTimeInterface::ATOM),
            'files'       => $files,
        ];
    }

    /**
     * A test id is `Class::method`, followed by `#<data set name>` for a data provider case.
     */
    private function testClassFromId(string $testId): ?string
    {
        $separatorPosition = strpos($testId, '::');

        return $separatorPosition === false || $separatorPosition === 0 ? null : substr($testId, 0, $separatorPosition);
    }
}
