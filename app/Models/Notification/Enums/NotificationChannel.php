<?php

namespace App\Models\Notification\Enums;

/**
 * A way a notification can reach a user. Which channels a given notification may use is decided by
 * {@see NotificationType::supportedChannels()}, never by configuration.
 */
enum NotificationChannel: string
{
    /** The in-app feed and the unread badge. */
    case Internal = 'internal';

    case Email = 'email';

    /**
     * What a user receives on this channel when they have stored no preference for it. The in-app
     * feed is opt-out - it is the site the user made an account on - while mail is always opt-in.
     */
    public function isEnabledByDefault(): bool
    {
        return match ($this) {
            self::Internal => true,
            self::Email    => false,
        };
    }
}
