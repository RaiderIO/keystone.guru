<?php

namespace Tests\Budget;

use PHPUnit\Event\Test\Passed;
use PHPUnit\Event\Test\PassedSubscriber;

final readonly class TestPassedSubscriber implements PassedSubscriber
{
    public function __construct(private TestUsageRecorder $recorder)
    {
    }

    public function notify(Passed $event): void
    {
        $this->recorder->pass();
    }
}
