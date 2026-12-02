<?php

namespace App\Service\Notification\Renderer;

use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Service\Notification\Dtos\NotificationContent;

/**
 * Renders the notice about a followed creator's route changes, naming the creator and counting the
 * routes in the body.
 */
class CreatorRouteChangedNotificationRenderer implements NotificationRendererInterface
{
    private const array SUPPORTED_TYPES = [NotificationType::CreatorRouteChanged];

    public function supports(NotificationType $type): bool
    {
        return in_array($type, self::SUPPORTED_TYPES, true);
    }

    public function render(NotificationMessage $notificationMessage, string $locale): NotificationContent
    {
        $type       = $notificationMessage->type;
        $routeCount = max(1, (int)($notificationMessage->params['route_count'] ?? 1));

        return new NotificationContent(
            __($type->titleLangKey(), [], $locale),
            trans_choice($type->bodyLangKey(), $routeCount, [
                'name'  => (string)($notificationMessage->params['name'] ?? ''),
                'count' => $routeCount,
            ], $locale),
        );
    }
}
