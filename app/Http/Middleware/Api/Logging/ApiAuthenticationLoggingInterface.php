<?php

namespace App\Http\Middleware\Api\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void handleAuthenticationFailed(string $result)
 * @method void handleBasicAuthenticationDeprecated(int $userId)
 */
#[LogEvent('handleAuthenticationFailed', Level::Warning)]
#[LogEvent('handleBasicAuthenticationDeprecated', Level::Info)]
interface ApiAuthenticationLoggingInterface extends EventStructuredLoggingInterface
{
}
