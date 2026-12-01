<?php

namespace Tests\Unit\App\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * Deliberately inconsistent: one @method without a #[LogEvent], one #[LogEvent] without a @method.
 *
 * @method void declaredBoth(int $itemId)
 * @method void declaredOnlyAsMethod(int $itemId)
 */
#[LogEvent('declaredBoth', Level::Warning)]
#[LogEvent('declaredOnlyAsAttribute', Level::Error)]
interface MismatchedEventLoggingInterface extends EventStructuredLoggingInterface
{
}
