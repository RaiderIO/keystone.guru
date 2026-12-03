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
     * @param Closure(): (array<string, array<int, list<string>|null>>|null) $lineCoverage Null when no coverage was collected
     */
    public function __construct(
        private string  $outputPath,
        private string  $rootDir,
        private string  $commit,
        private Closure $lineCoverage,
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
        $lineCoverage = ($this->lineCoverage)();
        if ($lineCoverage === null) {
            throw new RuntimeException('No code coverage was collected: run with a coverage driver and a --coverage-* option');
        }

        $map = new TestImpactMapBuilder()->build($lineCoverage, $this->rootDir, $this->commit, new DateTimeImmutable());

        file_put_contents($this->outputPath, json_encode($map, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
    }
}
