<?php

namespace App\Service\Cloudflare\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void getIpRangesInvalidIpAddress(string $ipAddress)
 */
#[LogEvent('getIpRangesInvalidIpAddress', Level::Warning)]
interface CloudflareServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
