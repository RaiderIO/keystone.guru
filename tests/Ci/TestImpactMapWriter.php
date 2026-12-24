<?php

namespace Tests\Ci;

use Closure;
use DateTimeImmutable;
use FilesystemIterator;
use PHPUnit\Event\TestRunner\ExecutionFinished;
use PHPUnit\Event\TestRunner\ExecutionFinishedSubscriber;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

final readonly class TestImpactMapWriter implements ExecutionFinishedSubscriber
{
    // A map of fewer test files is of a part of the suite, which renders any number of views.
    private const float WHOLE_SUITE_SHARE = 0.75;

    // The whole suite renders almost nine in ten views.
    private const float MINIMUM_RENDERED_SHARE = 0.5;

    /**
     * @param Closure(): (list<FileCoverage>|null)   $fileCoverages         Null when no coverage was collected
     * @param Closure(): array<string, list<string>> $testClassesByViewPath
     */
    public function __construct(
        private string  $outputPath,
        private string  $rootDir,
        private string  $commit,
        private Closure $fileCoverages,
        private Closure $testClassesByViewPath,
    ) {
    }

    public function notify(ExecutionFinished $event): void
    {
        $this->write();
    }

    /**
     * Kept apart from notify() so it can run without a real PHPUnit event.
     */
    public function write(): void
    {
        $fileCoverages = ($this->fileCoverages)();
        if ($fileCoverages === null) {
            throw new RuntimeException('No code coverage was collected: run with a coverage driver and a --coverage-* option');
        }

        $map = new TestImpactMapBuilder()->build(
            $fileCoverages,
            ($this->testClassesByViewPath)(),
            $this->rootDir,
            $this->commit,
            new DateTimeImmutable(),
        );
        if ($map['views'] === []) {
            throw new RuntimeException('No rendered view was recorded: run tests that render pages, or see why RecordingViewServiceProvider is not registered');
        }

        $viewCount = $this->countFiles('resources/views', '.blade.php');
        if (count($map['testClasses']) >= self::WHOLE_SUITE_SHARE * $this->countFiles('tests', 'Test.php')
            && count($map['views']) < self::MINIMUM_RENDERED_SHARE * $viewCount) {
            throw new RuntimeException(sprintf(
                'Only %d of %d views were recorded over the whole suite: see where RecordingViewServiceProvider loses its view factory',
                count($map['views']),
                $viewCount,
            ));
        }

        file_put_contents($this->outputPath, json_encode($map, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    }

    private function countFiles(string $directory, string $suffix): int
    {
        $path = sprintf('%s/%s', $this->rootDir, $directory);
        if (!is_dir($path)) {
            return 0;
        }

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS));

        return count(array_filter(
            iterator_to_array($files),
            static fn(SplFileInfo $file): bool => str_ends_with($file->getFilename(), $suffix),
        ));
    }
}
