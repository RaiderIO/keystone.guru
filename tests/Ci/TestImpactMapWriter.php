<?php

namespace Tests\Ci;

use Closure;
use DateTimeImmutable;
use PHPUnit\Event\TestRunner\ExecutionFinished;
use PHPUnit\Event\TestRunner\ExecutionFinishedSubscriber;
use RuntimeException;

final readonly class TestImpactMapWriter implements ExecutionFinishedSubscriber
{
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

        file_put_contents($this->outputPath, json_encode($map, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    }
}
