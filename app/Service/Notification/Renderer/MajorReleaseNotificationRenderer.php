<?php

namespace App\Service\Notification\Renderer;

use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Service\Notification\Dtos\NotificationContent;

/**
 * Renders the announcement of a new major Keystone.guru release, naming the version in the title.
 */
class MajorReleaseNotificationRenderer implements NotificationRendererInterface
{
    private const array SUPPORTED_TYPES = [NotificationType::MajorRelease];

    public function supports(NotificationType $type): bool
    {
        return in_array($type, self::SUPPORTED_TYPES, true);
    }

    public function render(NotificationMessage $notificationMessage, string $locale): NotificationContent
    {
        $type = $notificationMessage->type;

        return new NotificationContent(
            __($type->titleLangKey(), ['version' => (string)($notificationMessage->params['version'] ?? '')], $locale),
            __($type->bodyLangKey(), [], $locale),
        );
    }
}
