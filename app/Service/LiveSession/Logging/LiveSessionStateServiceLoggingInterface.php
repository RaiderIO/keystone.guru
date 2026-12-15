<?php

namespace App\Service\LiveSession\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;
use Throwable;

/**
 * @method void broadcastStateIfChangedUnchanged(int $liveSessionId, string $hash)
 * @method void broadcastSent(int $liveSessionId, string $hash)
 * @method void broadcastFailed(int $liveSessionId, Throwable $throwable)
 * @method void withBroadcastLockTimedOut(int $liveSessionId, int $waitSeconds)
 */
#[LogEvent('broadcastStateIfChangedUnchanged', Level::Debug)]
#[LogEvent('broadcastSent', Level::Debug)]
#[LogEvent('broadcastFailed', Level::Warning)]
#[LogEvent('withBroadcastLockTimedOut', Level::Warning)]
interface LiveSessionStateServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
