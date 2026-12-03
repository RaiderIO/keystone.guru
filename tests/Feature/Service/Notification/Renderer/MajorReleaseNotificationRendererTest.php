<?php

namespace Tests\Feature\Service\Notification\Renderer;

use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Service\Notification\Renderer\MajorReleaseNotificationRenderer;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Notification')]
final class MajorReleaseNotificationRendererTest extends PublicTestCase
{
    #[Test]
    public function render_givenMajorReleaseMessage_namesTheVersionInTheTitle(): void
    {
        // Arrange
        $notificationMessage = new NotificationMessage([
            'type'   => NotificationType::MajorRelease,
            'params' => ['version' => 'v17.0.0'],
        ]);

        // Act
        $content = new MajorReleaseNotificationRenderer()->render($notificationMessage, 'en_US');

        // Assert
        self::assertSame('Keystone.guru v17.0.0 is out', $content->title);
        self::assertSame(__('notifications.major_release.body', [], 'en_US'), $content->body);
        self::assertNotSame('notifications.major_release.body', $content->body);
    }
}
