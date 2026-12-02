<?php

namespace Tests\Feature\Service\Notification\Renderer;

use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Service\Notification\Renderer\CreatorRouteChangedNotificationRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Notification')]
final class CreatorRouteChangedNotificationRendererTest extends PublicTestCase
{
    #[Test]
    #[DataProvider('routeCountProvider')]
    public function render_givenCreatorRouteChangedMessage_namesTheCreatorAndCountsTheRoutes(int $routeCount, string $expectedBody): void
    {
        // Arrange
        $notificationMessage = new NotificationMessage([
            'type'   => NotificationType::CreatorRouteChanged,
            'params' => ['creator_user_id' => 123, 'name' => 'Wotuu', 'route_count' => $routeCount],
        ]);

        // Act
        $content = new CreatorRouteChangedNotificationRenderer()->render($notificationMessage, 'en_US');

        // Assert
        self::assertSame(__('notifications.creator_route_changed.title', [], 'en_US'), $content->title);
        self::assertNotSame('notifications.creator_route_changed.title', $content->title);
        self::assertSame($expectedBody, $content->body);
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function routeCountProvider(): array
    {
        return [
            'one route'  => [1, 'Wotuu published or updated a route.'],
            'ten routes' => [10, 'Wotuu published or updated 10 routes.'],
        ];
    }
}
