<?php

namespace App\Http\Middleware\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;

/**
 * @method void handleStart(string $url, string $method)
 * @method void handleEnd()
 */
#[LogEvent('handleStart')]
#[LogEvent('handleEnd')]
interface DebugInfoContextLoggerLoggingInterface extends EventStructuredLoggingInterface
{
}
