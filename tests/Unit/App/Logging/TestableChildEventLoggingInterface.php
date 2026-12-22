<?php

namespace Tests\Unit\App\Logging;

use App\Logging\Attributes\LogEvent;

/**
 * @method void childSomething(int $itemId)
 */
#[LogEvent('childSomething')]
interface TestableChildEventLoggingInterface extends TestableEventLoggingInterface
{
}
