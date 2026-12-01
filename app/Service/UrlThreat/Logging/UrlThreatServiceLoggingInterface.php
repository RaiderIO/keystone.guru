<?php

namespace App\Service\UrlThreat\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void isThreatRequestFailed(string $url, string $message)
 * @method void isThreatInvalidResponse(string $url, int $status)
 * @method void isThreatFound(string $url, string $host)
 */
#[LogEvent('isThreatRequestFailed', Level::Warning)]
#[LogEvent('isThreatInvalidResponse', Level::Warning)]
#[LogEvent('isThreatFound', Level::Info)]
interface UrlThreatServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
