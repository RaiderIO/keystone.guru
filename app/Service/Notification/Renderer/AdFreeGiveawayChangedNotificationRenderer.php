<?php

namespace App\Service\Notification\Renderer;

use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Service\Notification\Dtos\NotificationContent;

/**
 * Renders the notice that the reader's ad-free giveaway has paused or is active again. It names neither the giver nor
 * the reason.
 */
class AdFreeGiveawayChangedNotificationRenderer implements NotificationRendererInterface
{
    private const array SUPPORTED_TYPES = [NotificationType::AdFreeGiveawayChanged];

    public function supports(NotificationType $type): bool
    {
        return in_array($type, self::SUPPORTED_TYPES, true);
    }

    public function render(NotificationMessage $notificationMessage, string $locale): NotificationContent
    {
        $type     = $notificationMessage->type;
        $isActive = (bool)($notificationMessage->params['active'] ?? false);

        return new NotificationContent(
            __($isActive ? sprintf('notifications.%s.title_active', $type->value) : $type->titleLangKey(), [], $locale),
            __($isActive ? sprintf('notifications.%s.body_active', $type->value) : $type->bodyLangKey(), [], $locale),
        );
    }
}
