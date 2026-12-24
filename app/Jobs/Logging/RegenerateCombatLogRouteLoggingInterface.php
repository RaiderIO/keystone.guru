<?php

namespace App\Jobs\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void handleStart(int $dungeonRouteId)
 * @method void handleDungeonRouteNotFound()
 * @method void handleChallengeModeRunNotSet()
 * @method void handleSuccess()
 * @method void handleCredentialsNotConfigured()
 * @method void handleRequestError(string $message)
 * @method void handleEnd(bool $result)
 */
#[LogEvent('handleStart')]
#[LogEvent('handleDungeonRouteNotFound', Level::Error)]
#[LogEvent('handleChallengeModeRunNotSet', Level::Error)]
#[LogEvent('handleSuccess')]
#[LogEvent('handleCredentialsNotConfigured', Level::Error)]
#[LogEvent('handleRequestError', Level::Error)]
#[LogEvent('handleEnd')]
interface RegenerateCombatLogRouteLoggingInterface extends EventStructuredLoggingInterface
{
}
