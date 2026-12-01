<?php

namespace App\Service\Notification\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void createMessageDeduplicated(string $dedupeKey, int $notificationMessageId)
 * @method void deliverDispatchedToQueue(int $notificationMessageId, int $userCount)
 * @method void deliverInline(int $notificationMessageId, int $userCount)
 * @method void markReadNotVisible(int $notificationMessageId, int $userId)
 * @method void retract(int $notificationMessageId, int $deliveryCount)
 */
#[LogEvent('createMessageDeduplicated', Level::Debug)]
#[LogEvent('deliverDispatchedToQueue', Level::Info)]
#[LogEvent('deliverInline', Level::Debug)]
#[LogEvent('markReadNotVisible', Level::Warning)]
#[LogEvent('retract', Level::Info)]
interface NotificationServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
