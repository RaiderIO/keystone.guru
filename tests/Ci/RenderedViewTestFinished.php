<?php

namespace Tests\Ci;

use PHPUnit\Event\Test\Finished;
use PHPUnit\Event\Test\FinishedSubscriber;

/**
 * Fires after tearDown().
 */
final readonly class RenderedViewTestFinished implements FinishedSubscriber
{
    public function __construct(private RenderedViewRecorder $recorder)
    {
    }

    public function notify(Finished $event): void
    {
        $this->recorder->finishTest();
        RecordingViewServiceProvider::recordTo($this->recorder);
    }
}
