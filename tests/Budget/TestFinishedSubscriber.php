<?php

namespace Tests\Budget;

use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Event\Test\Finished;
use PHPUnit\Event\Test\FinishedSubscriber;

final readonly class TestFinishedSubscriber implements FinishedSubscriber
{
    public function __construct(private TestUsageRecorder $recorder)
    {
    }

    public function notify(Finished $event): void
    {
        $test = $event->test();
        if ($test instanceof TestMethod) {
            $this->recorder->finish($test);
        }
    }
}
