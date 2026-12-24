<?php

namespace App\Service\Notification\AdFreeGiveaway\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void notifyChangesStart(int $giveawayCount, int $activeCount)
 * @method void notifyChangesNotified(int $giveawayId, int $receiverUserId, bool $active)
 * @method void notifyChangesReceiverAdFreeAnotherWay(int $giveawayId, int $receiverUserId, bool $active)
 * @method void notifyChangesGiveawayException(int $giveawayId, \Throwable $exception)
 * @method void notifyChangesEnd()
 */
#[LogEvent('notifyChangesStart')]
#[LogEvent('notifyChangesNotified', Level::Info)]
#[LogEvent('notifyChangesReceiverAdFreeAnotherWay', Level::Info)]
#[LogEvent('notifyChangesGiveawayException', Level::Error)]
#[LogEvent('notifyChangesEnd')]
interface AdFreeGiveawayNotificationServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
