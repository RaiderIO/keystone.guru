<?php

namespace App\Service\Notification\Renderer;

use App\Models\Notification\NotificationMessage;
use App\Models\User;
use App\Service\Notification\Dtos\NotificationContent;

/**
 * A renderer whose text depends on who reads the notification, such as a count of the reader's own
 * routes. The feed passes the reader to {@see self::renderForReader()}; {@see self::render()} stays
 * the reader-independent fallback.
 */
interface ReaderAwareNotificationRendererInterface extends NotificationRendererInterface
{
    public function renderForReader(NotificationMessage $notificationMessage, string $locale, User $reader): NotificationContent;
}
