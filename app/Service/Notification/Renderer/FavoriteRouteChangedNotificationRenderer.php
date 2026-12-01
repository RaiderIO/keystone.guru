<?php

namespace App\Service\Notification\Renderer;

use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Service\Notification\Dtos\NotificationContent;

/**
 * Renders the notice about edits to a route the reader favorited, naming the route in the body.
 */
class FavoriteRouteChangedNotificationRenderer implements NotificationRendererInterface
{
    private const array SUPPORTED_TYPES = [NotificationType::FavoriteRouteChanged];

    public function supports(NotificationType $type): bool
    {
        return in_array($type, self::SUPPORTED_TYPES, true);
    }

    public function render(NotificationMessage $notificationMessage, string $locale): NotificationContent
    {
        $type = $notificationMessage->type;

        return new NotificationContent(
            __($type->titleLangKey(), [], $locale),
            __($type->bodyLangKey(), ['title' => (string)($notificationMessage->params['title'] ?? '')], $locale),
        );
    }
}
