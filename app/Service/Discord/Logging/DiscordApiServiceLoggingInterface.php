<?php

namespace App\Service\Discord\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * Every event stays below the `error` level of the `discord` log channel: an error about Discord being unreachable
 * would call Discord again.
 *
 * @method void postWithoutWebhookUrl()
 * @method void postRejected(int $status, string $body)
 * @method void postFailed(string $exceptionClass, ?string $transportError)
 */
#[LogEvent('postWithoutWebhookUrl', Level::Warning)]
#[LogEvent('postRejected', Level::Warning)]
#[LogEvent('postFailed', Level::Warning)]
interface DiscordApiServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
