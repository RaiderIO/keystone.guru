<?php

namespace Tests\Feature\Service\Notification\Renderer;

use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Service\Notification\Renderer\FavoriteRouteChangedNotificationRenderer;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Notification')]
final class FavoriteRouteChangedNotificationRendererTest extends PublicTestCase
{
    #[Test]
    public function render_givenFavoriteRouteChangedMessage_namesTheRouteInTheBody(): void
    {
        // Arrange
        $notificationMessage = new NotificationMessage([
            'type'   => NotificationType::FavoriteRouteChanged,
            'params' => ['dungeon_route_id' => 123, 'title' => 'Fortified push route'],
        ]);

        // Act
        $content = new FavoriteRouteChangedNotificationRenderer()->render($notificationMessage, 'en_US');

        // Assert
        self::assertSame(__('notifications.favorite_route_changed.title', [], 'en_US'), $content->title);
        self::assertNotSame('notifications.favorite_route_changed.title', $content->title);
        self::assertSame('Fortified push route was changed by its author.', $content->body);
    }
}
