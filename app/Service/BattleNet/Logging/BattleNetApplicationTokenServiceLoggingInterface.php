<?php

namespace App\Service\BattleNet\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void requestTokenNoCredentials()
 * @method void requestTokenFailed(string $exceptionClass)
 * @method void requestTokenRefused(int $status)
 * @method void requestTokenReceived(int $cacheSeconds)
 */
#[LogEvent('requestTokenNoCredentials', Level::Warning)]
#[LogEvent('requestTokenFailed', Level::Warning)]
#[LogEvent('requestTokenRefused', Level::Warning)]
#[LogEvent('requestTokenReceived', Level::Info)]
interface BattleNetApplicationTokenServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
