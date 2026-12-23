<?php

namespace App\Service\BattleNet\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * getGrantReceived is a warning because the deployed log level drops anything lower, and only a real link can tell whether
 * Blizzard sends a refresh token.
 *
 * @method void getGrantFailed(string $region, string $exceptionClass, ?int $status)
 * @method void getGrantReceived(string $region, bool $hasRefreshToken)
 */
#[LogEvent('getGrantFailed', Level::Warning)]
#[LogEvent('getGrantReceived', Level::Warning)]
interface BattleNetOAuthServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
