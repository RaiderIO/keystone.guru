<?php

namespace Tests\Feature\Service\Notification;

use App\Models\Notification\Enums\NotificationChannel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Notification')]
final class NotificationChannelTest extends PublicTestCase
{
    /**
     * What a user with no stored preference gets: the in-app feed is opt-out, mail is opt-in.
     */
    #[Test]
    #[DataProvider('isEnabledByDefaultDataProvider')]
    public function isEnabledByDefault_givenChannel_returnsItsDefault(NotificationChannel $channel, bool $expected): void
    {
        // Arrange - nothing to arrange beyond the provided channel

        // Act
        $isEnabledByDefault = $channel->isEnabledByDefault();

        // Assert
        self::assertSame($expected, $isEnabledByDefault);
    }

    /**
     * @return array<string, array{0: NotificationChannel, 1: bool}>
     */
    public static function isEnabledByDefaultDataProvider(): array
    {
        return [
            'internal' => [NotificationChannel::Internal, true],
            'email'    => [NotificationChannel::Email, false],
        ];
    }
}
