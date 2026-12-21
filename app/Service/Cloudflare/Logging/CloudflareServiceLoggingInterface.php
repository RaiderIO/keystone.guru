<?php

namespace App\Service\Cloudflare\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void getIpRangesInvalidIpAddress(string $ipAddress)
 * @method void getIpRangesNoValidRanges(string $url)
 * @method void getIpRangesFetchFailed(string $url, \Throwable $e)
 * @method void getIpRangesCacheFailed(string $key, \Throwable $e)
 */
#[LogEvent('getIpRangesInvalidIpAddress', Level::Warning)]
#[LogEvent('getIpRangesNoValidRanges', Level::Warning)]
#[LogEvent('getIpRangesFetchFailed', Level::Warning)]
#[LogEvent('getIpRangesCacheFailed', Level::Error)]
interface CloudflareServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
