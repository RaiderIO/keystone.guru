<?php

namespace App\Service\Notification\Renderer;

use App\Models\Notification\Enums\FavoriteRouteUnavailableReason;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Service\Notification\Dtos\NotificationContent;

/**
 * Renders the notice that a route the reader favorited was deleted or unpublished, naming the route in the body.
 */
class FavoriteRouteUnavailableNotificationRenderer implements NotificationRendererInterface
{
    private const array SUPPORTED_TYPES = [NotificationType::FavoriteRouteUnavailable];

    public function supports(NotificationType $type): bool
    {
        return in_array($type, self::SUPPORTED_TYPES, true);
    }

    public function render(NotificationMessage $notificationMessage, string $locale): NotificationContent
    {
        $type    = $notificationMessage->type;
        $reason  = FavoriteRouteUnavailableReason::tryFrom((string)($notificationMessage->params['reason'] ?? ''));
        $bodyKey = $reason === FavoriteRouteUnavailableReason::Unpublished ?
            sprintf('notifications.%s.body_unpublished', $type->value) :
            $type->bodyLangKey();

        return new NotificationContent(
            __($type->titleLangKey(), [], $locale),
            __($bodyKey, ['title' => (string)($notificationMessage->params['title'] ?? '')], $locale),
        );
    }
}
