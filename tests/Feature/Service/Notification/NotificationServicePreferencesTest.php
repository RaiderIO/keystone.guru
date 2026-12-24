<?php

namespace Tests\Feature\Service\Notification;

use App\Models\Laratrust\Role;
use App\Models\Notification\Enums\NotificationChannel;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\GlobalNotificationRead;
use App\Models\Notification\NotificationMessage;
use App\Models\Notification\UserNotification;
use App\Models\Notification\UserNotificationPreference;
use App\Models\User;
use App\Service\Cache\CacheService;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Notification\NotificationServiceInterface;
use App\Service\Notification\NotificationTarget;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Notification')]
#[Group(Tier::FULL)]
final class NotificationServicePreferencesTest extends PublicTestCase
{
    private const int ADMIN_USER_ID = 1;

    private NotificationServiceInterface $notificationService;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->notificationService = app(NotificationServiceInterface::class);
    }

    #[Test]
    public function getPreferences_givenNoStoredPreferences_returnsTheChannelDefaults(): void
    {
        // Arrange
        $user = null;

        try {
            $user = $this->createRecipient();

            // Act
            $preferences = $this->notificationService->getPreferences($user);

            // Assert
            $expected = [];
            foreach (NotificationType::cases() as $type) {
                foreach ($type->supportedChannels() as $channel) {
                    $expected[$type->value][$channel->value] = $channel->isEnabledByDefault();
                }
            }

            self::assertSame($expected, $preferences);
            self::assertSame([NotificationChannel::Internal->value => true], $preferences[NotificationType::AdminCustom->value] ?? null);
        } finally {
            $this->cleanUp($user);
        }
    }

    #[Test]
    public function getPreferences_givenStoredOptOut_returnsTheStoredValue(): void
    {
        // Arrange
        $user = null;

        try {
            $user = $this->createRecipient();
            $this->optOut($user);

            // Act
            $preferences = $this->notificationService->getPreferences($user);

            // Assert
            self::assertFalse($preferences[NotificationType::AdminCustom->value][NotificationChannel::Internal->value]);
        } finally {
            $this->cleanUp($user);
        }
    }

    #[Test]
    public function sendCustom_givenUserWhoSwitchedTheTypeOff_createsNoDeliveryForThem(): void
    {
        // Arrange
        $optedOutUser = null;
        $otherUser    = null;

        try {
            $optedOutUser = $this->createRecipient();
            $otherUser    = $this->createRecipient();
            $this->optOut($optedOutUser);

            // Act
            $notificationMessage = $this->notificationService->sendCustom(
                'A targeted message',
                NotificationTarget::userIds([$optedOutUser->id, $otherUser->id]),
                self::ADMIN_USER_ID,
            );

            // Assert
            self::assertSame(
                [$otherUser->id],
                UserNotification::query()->where('notification_message_id', $notificationMessage->id)->pluck('user_id')->map(static fn($id): int => (int)$id)->all(),
            );
        } finally {
            $this->cleanUp($optedOutUser, $otherUser);
        }
    }

    #[Test]
    public function getUnreadCount_givenGlobalMessageOfASwitchedOffType_neitherCountsNorListsIt(): void
    {
        // Arrange
        $optedOutUser = null;
        $otherUser    = null;

        try {
            $optedOutUser = $this->createRecipient();
            $otherUser    = $this->createRecipient();
            $this->optOut($optedOutUser);
            $this->notificationService->sendCustom('A site-wide message', NotificationTarget::everyone(), self::ADMIN_USER_ID);

            // Act
            $optedOutCount = $this->notificationService->getUnreadCount(self::freshModel($optedOutUser));
            $optedOutFeed  = $this->notificationService->getFeed(self::freshModel($optedOutUser));

            // Assert
            self::assertSame(0, $optedOutCount);
            self::assertCount(0, $optedOutFeed);
            self::assertSame(1, $this->notificationService->getUnreadCount(self::freshModel($otherUser)));
            self::assertCount(1, $this->notificationService->getFeed(self::freshModel($otherUser)));
        } finally {
            $this->cleanUp($optedOutUser, $otherUser);
        }
    }

    /**
     * A preference is a filter on the feed, not only on future fan-outs: switching a type off hides
     * what was already delivered, and the cached badge count follows straight away.
     */
    #[Test]
    public function updatePreferences_givenTypeSwitchedOffAfterDelivery_hidesTheDeliveryUntilSwitchedBackOn(): void
    {
        // Arrange
        $user = null;

        try {
            $user = $this->createRecipient();
            $this->notificationService->sendCustom('A targeted message', NotificationTarget::user($user), self::ADMIN_USER_ID);
            self::assertSame(1, $this->notificationService->getUnreadCount(self::freshModel($user)));

            // Act
            $this->notificationService->updatePreferences(self::freshModel($user), true, $this->adminCustomInternal(false));
            $countWhileOff = $this->notificationService->getUnreadCount(self::freshModel($user));
            $feedWhileOff  = $this->notificationService->getFeed(self::freshModel($user));
            $this->notificationService->updatePreferences(self::freshModel($user), true, $this->adminCustomInternal(true));

            // Assert
            self::assertSame(0, $countWhileOff);
            self::assertCount(0, $feedWhileOff);
            self::assertSame(1, $this->notificationService->getUnreadCount(self::freshModel($user)));
            self::assertCount(1, $this->notificationService->getFeed(self::freshModel($user)));
        } finally {
            $this->cleanUp($user);
        }
    }

    /**
     * The targeted unread count is cached per user for minutes; a preference change must not leave
     * the badge counting what the feed now hides.
     */
    #[Test]
    public function updatePreferences_givenCachedUnreadCount_refreshesTheCount(): void
    {
        // Arrange
        $user = null;

        try {
            // The dev/test binding never writes remember() results, which would hide a stale count
            app()->bind(CacheServiceInterface::class, CacheService::class);
            $notificationService = app(NotificationServiceInterface::class);

            $user = $this->createRecipient();
            $notificationService->sendCustom('A targeted message', NotificationTarget::user($user), self::ADMIN_USER_ID);
            self::assertSame(1, $notificationService->getUnreadCount(self::freshModel($user)));

            // Act
            $notificationService->updatePreferences(self::freshModel($user), true, $this->adminCustomInternal(false));
            $unreadCount = $notificationService->getUnreadCount(self::freshModel($user));

            // Assert
            self::assertSame(0, $unreadCount);
        } finally {
            $this->cleanUp($user);
        }
    }

    #[Test]
    public function getFeed_givenNotificationsSwitchedOff_hidesGlobalMessages(): void
    {
        // Arrange
        $disabledUser = null;
        $otherUser    = null;

        try {
            $disabledUser = $this->createRecipient(['notifications_enabled' => false]);
            $otherUser    = $this->createRecipient();
            $this->notificationService->sendCustom('A site-wide message', NotificationTarget::everyone(), self::ADMIN_USER_ID);

            // Act
            $disabledFeed  = $this->notificationService->getFeed(self::freshModel($disabledUser));
            $disabledCount = $this->notificationService->getUnreadCount(self::freshModel($disabledUser));

            // Assert
            self::assertCount(0, $disabledFeed);
            self::assertSame(0, $disabledCount);
            self::assertCount(1, $this->notificationService->getFeed(self::freshModel($otherUser)));
        } finally {
            $this->cleanUp($disabledUser, $otherUser);
        }
    }

    #[Test]
    public function deliverToUserIds_givenMessageBypassingPreferences_reachesOptedOutAndDisabledUsers(): void
    {
        // Arrange
        $optedOutUser = null;
        $disabledUser = null;

        try {
            $optedOutUser = $this->createRecipient();
            $disabledUser = $this->createRecipient(['notifications_enabled' => false]);
            $this->optOut($optedOutUser);
            $notificationMessage = NotificationMessage::factory()->create(['bypasses_preferences' => true]);

            // Act
            $this->notificationService->deliverToUserIds($notificationMessage, [$optedOutUser->id, $disabledUser->id]);

            // Assert
            foreach ([$optedOutUser, $disabledUser] as $user) {
                self::assertSame(1, $this->notificationService->getUnreadCount(self::freshModel($user)), sprintf('User %d', $user->id));
                self::assertCount(1, $this->notificationService->getFeed(self::freshModel($user)), sprintf('User %d', $user->id));
            }
        } finally {
            $this->cleanUp($optedOutUser, $disabledUser);
        }
    }

    #[Test]
    public function getUnreadCount_givenGlobalMessageBypassingPreferences_countsAndListsItForOptedOutAndDisabledUsers(): void
    {
        // Arrange
        $optedOutUser = null;
        $disabledUser = null;

        try {
            $optedOutUser = $this->createRecipient();
            $disabledUser = $this->createRecipient(['notifications_enabled' => false]);
            $this->optOut($optedOutUser);
            NotificationMessage::factory()->globalAudience()->create(['bypasses_preferences' => true]);

            foreach ([$optedOutUser, $disabledUser] as $user) {
                // Act
                $unreadCount = $this->notificationService->getUnreadCount(self::freshModel($user));
                $feed        = $this->notificationService->getFeed(self::freshModel($user));

                // Assert
                self::assertSame(1, $unreadCount, sprintf('User %d', $user->id));
                self::assertCount(1, $feed, sprintf('User %d', $user->id));
            }
        } finally {
            $this->cleanUp($optedOutUser, $disabledUser);
        }
    }

    #[Test]
    public function updatePreferences_givenDivergenceThenDefault_storesOnlyTheDivergence(): void
    {
        // Arrange
        $user = null;

        try {
            $user = $this->createRecipient();

            // Act
            $this->notificationService->updatePreferences($user, false, $this->adminCustomInternal(false));
            $rowsWhileDiverging    = $this->preferenceRows($user);
            $enabledWhileDiverging = self::freshModel($user)->notifications_enabled;
            $this->notificationService->updatePreferences($user, true, $this->adminCustomInternal(true));

            // Assert
            self::assertSame([[NotificationType::AdminCustom->value, NotificationChannel::Internal->value, false]], $rowsWhileDiverging);
            self::assertFalse($enabledWhileDiverging);
            self::assertSame([], $this->preferenceRows($user));
            self::assertTrue(self::freshModel($user)->notifications_enabled);
        } finally {
            $this->cleanUp($user);
        }
    }

    /**
     * Admin announcements never go out by mail, so the form cannot store a mail opt-in for them.
     */
    #[Test]
    public function updatePreferences_givenChannelTheTypeDoesNotSupport_storesNothing(): void
    {
        // Arrange
        $user = null;

        try {
            $user = $this->createRecipient();

            // Act
            $this->notificationService->updatePreferences($user, true, [
                NotificationType::AdminCustom->value => [NotificationChannel::Email->value => true],
            ]);

            // Assert
            self::assertSame([], $this->preferenceRows($user));
        } finally {
            $this->cleanUp($user);
        }
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createRecipient(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->addRole(Role::query()->where('name', Role::ROLE_USER)->firstOrFail());

        return $user;
    }

    private function optOut(User $user): void
    {
        UserNotificationPreference::factory()->create(['user_id' => $user->id]);
    }

    /**
     * @return array<string, array<string, bool>>
     */
    private function adminCustomInternal(bool $enabled): array
    {
        return [NotificationType::AdminCustom->value => [NotificationChannel::Internal->value => $enabled]];
    }

    /**
     * @return array<int, array{0: string, 1: string, 2: bool}>
     */
    private function preferenceRows(User $user): array
    {
        return UserNotificationPreference::query()
            ->where('user_id', $user->id)
            ->get()
            ->map(static fn(UserNotificationPreference $preference): array => [$preference->type->value, $preference->channel->value, $preference->enabled])
            ->all();
    }

    private function cleanUp(?User ...$users): void
    {
        NotificationMessage::query()->where('created_by', self::ADMIN_USER_ID)->get()
            ->each(function (NotificationMessage $notificationMessage): void {
                UserNotification::query()->where('notification_message_id', $notificationMessage->id)->delete();
                GlobalNotificationRead::query()->where('notification_message_id', $notificationMessage->id)->delete();
                $notificationMessage->delete();
            });

        foreach ($users as $user) {
            if ($user !== null) {
                UserNotification::query()->where('user_id', $user->id)->delete();
                GlobalNotificationRead::query()->where('user_id', $user->id)->delete();
                $user->delete();
            }
        }
    }
}
