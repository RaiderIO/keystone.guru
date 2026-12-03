<?php

namespace Tests\Ci;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Reduces PHPUnit's per-test line coverage to the map scripts/ci/select-php-tests.mjs reads to pick
 * the tests a pull request needs: per source file, the test classes that executed any line of it and,
 * per method, the test classes that executed a line of that method.
 */
final class TestImpactMapBuilder
{
    public const int VERSION = 2;

    private const string TEST_CLASS_FILE_PATTERN = '#^tests/(Feature|Unit)/.+Test\.php$#';

    /**
     * @param iterable<FileCoverage> $files
     * @return array{
     *     version: int,
     *     commit: string,
     *     generatedAt: string,
     *     testClasses: list<string>,
     *     files: array<string, array{blob: string, tests: list<int>, functions: list<array{int, int, list<int>}>}>
     * }
     */
    public function build(iterable $files, string $rootDir, string $commit, DateTimeImmutable $generatedAt): array
    {
        $rootPrefix = sprintf('%s/', rtrim($rootDir, '/'));

        /** @var array<string, array{blob: string, tests: list<string>, functions: list<array{int, int, list<string>}>}> $byFile */
        $byFile = [];
        foreach ($files as $file) {
            if (!str_starts_with($file->absolutePath, $rootPrefix)) {
                continue;
            }

            $relativePath = substr($file->absolutePath, strlen($rootPrefix));
            if (preg_match(self::TEST_CLASS_FILE_PATTERN, $relativePath) === 1) {
                continue;
            }

            $functions = [];
            foreach ($file->functionRanges as [$startLine, $endLine]) {
                $functions[] = [$startLine, $endLine, $this->testClassesOf($file->lineCoverage, $startLine, $endLine)];
            }

            usort($functions, static fn(array $a, array $b) => $a[0] <=> $b[0]);

            $byFile[$relativePath] = [
                'blob'      => $this->gitBlobHash($file->content),
                'tests'     => $this->testClassesOf($file->lineCoverage, PHP_INT_MIN, PHP_INT_MAX),
                'functions' => $functions,
            ];
        }

        ksort($byFile);

        $testClasses = [];
        foreach ($byFile as $entry) {
            foreach ($entry['tests'] as $testClass) {
                $testClasses[$testClass] = true;
            }
        }

        $testClasses = array_keys($testClasses);
        sort($testClasses);
        $indexOf = array_flip($testClasses);

        $files = [];
        foreach ($byFile as $relativePath => $entry) {
            $functions = [];
            foreach ($entry['functions'] as [$startLine, $endLine, $classes]) {
                $functions[] = [$startLine, $endLine, $this->toIndexes($classes, $indexOf)];
            }

            $files[$relativePath] = [
                'blob'      => $entry['blob'],
                'tests'     => $this->toIndexes($entry['tests'], $indexOf),
                'functions' => $functions,
            ];
        }

        return [
            'version'     => self::VERSION,
            'commit'      => $commit,
            'generatedAt' => $generatedAt->format(DateTimeInterface::ATOM),
            'testClasses' => $testClasses,
            'files'       => $files,
        ];
    }

    /**
     * @param  array<int, list<string>|null> $lineCoverage
     * @return list<string>
     */
    private function testClassesOf(array $lineCoverage, int $startLine, int $endLine): array
    {
        $testClasses = [];
        foreach ($lineCoverage as $line => $testIds) {
            if ($line < $startLine || $line > $endLine) {
                continue;
            }

            foreach ($testIds ?? [] as $testId) {
                $testClass = $this->testClassFromId($testId);
                if ($testClass !== null) {
                    $testClasses[$testClass] = true;
                }
            }
        }

        $testClasses = array_keys($testClasses);
        sort($testClasses);

        return $testClasses;
    }

    /**
     * @param  list<string>       $classes
     * @param  array<string, int> $indexOf
     * @return list<int>
     */
    private function toIndexes(array $classes, array $indexOf): array
    {
        $indexes = [];
        foreach ($classes as $class) {
            $indexes[] = $indexOf[$class];
        }

        return $indexes;
    }

    /**
     * A test id is `Class::method`, followed by `#<data set name>` for a data provider case.
     */
    private function testClassFromId(string $testId): ?string
    {
        $separatorPosition = strpos($testId, '::');

        return $separatorPosition === false || $separatorPosition === 0 ? null : substr($testId, 0, $separatorPosition);
    }

    /**
     * The id `git rev-parse <commit>:<path>` prints for a file with this content.
     */
    private function gitBlobHash(string $content): string
    {
        return sha1(sprintf("blob %d\0%s", strlen($content), $content));
    }
}
