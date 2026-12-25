<?php

namespace Tests\Ci;

use PHPUnit\Event\Code\TestMethod;
use PHPUnit\Event\Test\PreparationStarted;
use PHPUnit\Event\Test\PreparationStartedSubscriber;

/**
 * Fires before setUp(), so what a test renders there is its own.
 */
final readonly class RenderedViewTestStarted implements PreparationStartedSubscriber
{
    public function __construct(private RenderedViewRecorder $recorder)
    {
    }

    public function notify(PreparationStarted $event): void
    {
        $test = $event->test();
        if ($test instanceof TestMethod) {
            $this->recorder->startTest($test->className());
        }
    }
}
