<?php

namespace Tests\Feature\Service\Notification\Renderer;

use App\Models\Notification\Enums\FavoriteRouteUnavailableReason;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Service\Notification\Renderer\FavoriteRouteUnavailableNotificationRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Notification')]
final class FavoriteRouteUnavailableNotificationRendererTest extends PublicTestCase
{
    #[Test]
    #[DataProvider('render_givenFavoriteRouteUnavailableMessage_namesTheRouteInTheBodyForItsReason_dataProvider')]
    public function render_givenFavoriteRouteUnavailableMessage_namesTheRouteInTheBodyForItsReason(FavoriteRouteUnavailableReason $reason, string $expectedBody): void
    {
        // Arrange
        $notificationMessage = new NotificationMessage([
            'type'   => NotificationType::FavoriteRouteUnavailable,
            'params' => ['dungeon_route_id' => 123, 'title' => 'Fortified push route', 'reason' => $reason->value],
        ]);

        // Act
        $content = new FavoriteRouteUnavailableNotificationRenderer()->render($notificationMessage, 'en_US');

        // Assert
        self::assertSame(__('notifications.favorite_route_unavailable.title', [], 'en_US'), $content->title);
        self::assertNotSame('notifications.favorite_route_unavailable.title', $content->title);
        self::assertSame($expectedBody, $content->body);
    }

    /**
     * @return array<string, array{0: FavoriteRouteUnavailableReason, 1: string}>
     */
    public static function render_givenFavoriteRouteUnavailableMessage_namesTheRouteInTheBodyForItsReason_dataProvider(): array
    {
        return [
            'deleted'     => [FavoriteRouteUnavailableReason::Deleted, 'Fortified push route was deleted.'],
            'unpublished' => [FavoriteRouteUnavailableReason::Unpublished, 'Fortified push route is no longer shared with you.'],
        ];
    }
}
