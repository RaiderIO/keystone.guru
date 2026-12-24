<?php

namespace Tests\Feature\Service\Notification\Renderer;

use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Service\Notification\Renderer\AdFreeGiveawayChangedNotificationRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Notification')]
final class AdFreeGiveawayChangedNotificationRendererTest extends PublicTestCase
{
    #[Test]
    #[DataProvider('render_givenAdFreeGiveawayChangedMessage_saysWhichWayItChanged_dataProvider')]
    public function render_givenAdFreeGiveawayChangedMessage_saysWhichWayItChanged(bool $active, string $expectedTitle, string $expectedBody): void
    {
        // Arrange
        $notificationMessage = new NotificationMessage([
            'type'   => NotificationType::AdFreeGiveawayChanged,
            'params' => ['active' => $active],
        ]);

        // Act
        $content = new AdFreeGiveawayChangedNotificationRenderer()->render($notificationMessage, 'en_US');

        // Assert
        self::assertSame($expectedTitle, $content->title);
        self::assertSame($expectedBody, $content->body);
    }

    /**
     * @return array<string, array{0: bool, 1: string, 2: string}>
     */
    public static function render_givenAdFreeGiveawayChangedMessage_saysWhichWayItChanged_dataProvider(): array
    {
        return [
            'paused'       => [false, 'Your ad-free giveaway has paused', 'The ad-free giveaway you received has paused, so you see ads again.'],
            'active again' => [true, 'Your ad-free giveaway is active again', 'The ad-free giveaway you received is active again, so you no longer see ads.'],
        ];
    }
}
