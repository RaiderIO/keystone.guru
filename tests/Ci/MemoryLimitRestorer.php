<?php

namespace Tests\Ci;

use PHPUnit\Event\Test\Finished;
use PHPUnit\Event\Test\FinishedSubscriber;

/**
 * Puts memory_limit back after every test. The combat log commands set it to 2G, which in a single
 * process running the whole suite with per-test coverage would cap the rest of the run at 2G.
 */
final readonly class MemoryLimitRestorer implements FinishedSubscriber
{
    public function __construct(private string $memoryLimit)
    {
    }

    public function notify(Finished $event): void
    {
        $this->restore();
    }

    public function restore(): void
    {
        ini_set('memory_limit', $this->memoryLimit);
    }
}
