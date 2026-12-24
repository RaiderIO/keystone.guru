<?php

namespace Tests\Feature\Jobs\Notification;

use App\Jobs\Enums\QueueName;
use App\Jobs\Notification\FanOutNotification;
use App\Models\GameVersion\GameVersion;
use App\Models\Laratrust\Role;
use App\Models\Notification\Enums\NotificationChannel;
use App\Models\Notification\NotificationMessage;
use App\Models\Notification\UserNotification;
use App\Models\Patreon\PatreonBenefit;
use App\Models\Patreon\PatreonUserLink;
use App\Models\User;
use App\Service\Notification\Channel\NotificationChannelInterface;
use App\Service\Notification\Dtos\NotificationUserFilter;
use App\Service\Notification\NotificationService;
use App\Service\Notification\NotificationServiceInterface;
use App\Service\Notification\NotificationTarget;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Jobs')]
#[Group('Notification')]
final class FanOutNotificationTest extends PublicTestCase
{
    private const int ADMIN_USER_ID = 1;

    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenRoleTarget_deliversOnlyToUsersWithThatRole(): void
    {
        // Arrange
        $betaTester = null;
        $plainUser  = null;

        try {
            $betaTester          = $this->createUser(Role::ROLE_BETA_TESTER);
            $plainUser           = $this->createUser(Role::ROLE_USER);
            $notificationMessage = NotificationMessage::factory()->create(['created_by' => self::ADMIN_USER_ID]);

            // Act
            app()->call([new FanOutNotification($notificationMessage->id, NotificationTarget::role(Role::ROLE_BETA_TESTER)), 'handle']);

            // Assert
            self::assertSame(1, UserNotification::query()
                ->where('notification_message_id', $notificationMessage->id)
                ->where('user_id', $betaTester->id)
                ->count());
            self::assertSame(0, UserNotification::query()
                ->where('notification_message_id', $notificationMessage->id)
                ->where('user_id', $plainUser->id)
                ->count());
        } finally {
            $this->cleanUp($betaTester, $plainUser);
        }
    }

    /**
     * A failed fan-out is retried from the start, so re-running it must not notify anybody twice.
     */
    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenASecondRun_doesNotDuplicateDeliveries(): void
    {
        // Arrange
        $user = null;

        try {
            $user                = $this->createUser(Role::ROLE_BETA_TESTER);
            $notificationMessage = NotificationMessage::factory()->create(['created_by' => self::ADMIN_USER_ID]);
            $job                 = new FanOutNotification($notificationMessage->id, NotificationTarget::userIds([$user->id]));
            app()->call([$job, 'handle']);

            // Act
            app()->call([$job, 'handle']);

            // Assert
            self::assertSame(1, UserNotification::query()
                ->where('notification_message_id', $notificationMessage->id)
                ->count());
        } finally {
            $this->cleanUp($user);
        }
    }

    /**
     * The job is queued, so the filter has to survive serialisation, and the number of deliveries has
     * to equal the count the admin was shown for the same target.
     */
    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenSerializedFilterTarget_deliversToExactlyTheCountedUsers(): void
    {
        // Arrange
        $firstMatch  = null;
        $secondMatch = null;
        $nonMatch    = null;

        try {
            $firstMatch          = $this->createSodPatron([PatreonBenefit::ALL[PatreonBenefit::AD_FREE_TEAM_MEMBERS]]);
            $secondMatch         = $this->createSodPatron([PatreonBenefit::ALL[PatreonBenefit::AD_FREE_TEAM_MEMBERS], PatreonBenefit::ALL[PatreonBenefit::AD_FREE]]);
            $nonMatch            = $this->createSodPatron([PatreonBenefit::ALL[PatreonBenefit::AD_FREE]]);
            $notificationMessage = NotificationMessage::factory()->create(['created_by' => self::ADMIN_USER_ID]);
            $target              = $this->createSodTeamAdFreeTarget();
            $countedUsers        = app(NotificationServiceInterface::class)->countTargetedUsers($target);
            /** @var FanOutNotification $job */
            $job = unserialize(serialize(new FanOutNotification($notificationMessage->id, $target)));

            // Act
            app()->call([$job, 'handle']);

            // Assert
            $deliveredUserIds = UserNotification::query()
                ->where('notification_message_id', $notificationMessage->id)
                ->pluck('user_id')
                ->map(static fn($id): int => (int)$id)
                ->all();
            self::assertCount($countedUsers, $deliveredUserIds);
            self::assertContains($firstMatch->id, $deliveredUserIds);
            self::assertContains($secondMatch->id, $deliveredUserIds);
            self::assertNotContains($nonMatch->id, $deliveredUserIds);
        } finally {
            $this->cleanUp($firstMatch, $secondMatch, $nonMatch);
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenFilterTargetOnASecondRun_doesNotDuplicateDeliveries(): void
    {
        // Arrange
        $user = null;

        try {
            $user                = $this->createSodPatron([PatreonBenefit::ALL[PatreonBenefit::AD_FREE_TEAM_MEMBERS]]);
            $notificationMessage = NotificationMessage::factory()->create(['created_by' => self::ADMIN_USER_ID]);
            $job                 = new FanOutNotification($notificationMessage->id, $this->createSodTeamAdFreeTarget());
            app()->call([$job, 'handle']);
            $deliveriesAfterFirstRun = UserNotification::query()->where('notification_message_id', $notificationMessage->id)->count();

            // Act
            app()->call([$job, 'handle']);

            // Assert
            self::assertSame(1, UserNotification::query()
                ->where('notification_message_id', $notificationMessage->id)
                ->where('user_id', $user->id)
                ->count());
            self::assertSame($deliveriesAfterFirstRun, UserNotification::query()->where('notification_message_id', $notificationMessage->id)->count());
        } finally {
            $this->cleanUp($user);
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenEveryChunkWritten_marksTheMessageDelivered(): void
    {
        // Arrange
        $user = null;

        try {
            $user                = $this->createUser(Role::ROLE_USER);
            $notificationMessage = NotificationMessage::factory()->undelivered()->create(['created_by' => self::ADMIN_USER_ID]);

            // Act
            app()->call([new FanOutNotification($notificationMessage->id, NotificationTarget::userIds([$user->id])), 'handle']);

            // Assert
            self::assertNotNull(self::freshModel($notificationMessage)->delivered_at);
        } finally {
            $this->cleanUp($user);
        }
    }

    /**
     * A fan-out that dies part-way must not count as sent, or a consumer that cools down on "already
     * notified" never retries it.
     */
    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenADeliveryThatFails_leavesTheMessageUndelivered(): void
    {
        // Arrange
        $user = null;

        try {
            $user                = $this->createUser(Role::ROLE_USER);
            $notificationMessage = NotificationMessage::factory()->undelivered()->create(['created_by' => self::ADMIN_USER_ID]);
            $this->app->instance(
                NotificationServiceInterface::class,
                $this->app->make(NotificationService::class, ['channels' => [$this->createFailingChannel()]]),
            );

            // Act
            try {
                app()->call([new FanOutNotification($notificationMessage->id, NotificationTarget::userIds([$user->id])), 'handle']);
                self::fail('The failing channel should have thrown');
            } catch (RuntimeException) {
            }

            // Assert
            self::assertNull(self::freshModel($notificationMessage)->delivered_at);
        } finally {
            $this->cleanUp($user);
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenADeletedMessage_doesNothing(): void
    {
        // Arrange
        $user = null;

        try {
            $user                  = $this->createUser(Role::ROLE_USER);
            $notificationMessage   = NotificationMessage::factory()->create(['created_by' => self::ADMIN_USER_ID]);
            $notificationMessageId = $notificationMessage->id;
            $notificationMessage->delete();

            // Act
            app()->call([new FanOutNotification($notificationMessageId, NotificationTarget::userIds([$user->id])), 'handle']);

            // Assert
            self::assertSame(0, UserNotification::query()->where('notification_message_id', $notificationMessageId)->count());
        } finally {
            $this->cleanUp($user);
        }
    }

    /**
     * Reusing an existing queue is deliberate: every QueueName case is its own SQS queue and ECS
     * worker in the infrastructure repository.
     */
    #[Test]
    public function construct_putsTheJobOnTheLongRunningQueue(): void
    {
        // Act
        $job = new FanOutNotification(1, NotificationTarget::everyone());

        // Assert
        self::assertSame(QueueName::LongRunning->queueName(), $job->queue);
    }

    private function createUser(string $role): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::query()->where('name', $role)->firstOrFail());

        return $user;
    }

    /**
     * @param array<int, int> $patreonBenefitIds
     */
    private function createSodPatron(array $patreonBenefitIds): User
    {
        $user = User::factory()->create(['game_version_id' => GameVersion::ALL[GameVersion::GAME_VERSION_SOD]]);
        PatreonUserLink::factory()->create(['user_id' => $user->id, 'email' => $user->email])
            ->patreonBenefits()
            ->attach($patreonBenefitIds);

        return $user;
    }

    private function createSodTeamAdFreeTarget(): NotificationTarget
    {
        return NotificationTarget::filter(new NotificationUserFilter(
            patreonBenefitId: PatreonBenefit::ALL[PatreonBenefit::AD_FREE_TEAM_MEMBERS],
            gameVersionId: GameVersion::ALL[GameVersion::GAME_VERSION_SOD],
        ));
    }

    private function createFailingChannel(): NotificationChannelInterface
    {
        return new class implements NotificationChannelInterface {
            public function channel(): NotificationChannel
            {
                return NotificationChannel::Internal;
            }

            public function deliver(NotificationMessage $notificationMessage, array $userIds): void
            {
                throw new RuntimeException('Delivery failed');
            }
        };
    }

    private function cleanUp(?User ...$users): void
    {
        NotificationMessage::query()->where('created_by', self::ADMIN_USER_ID)->get()
            ->each(function (NotificationMessage $notificationMessage): void {
                UserNotification::query()->where('notification_message_id', $notificationMessage->id)->delete();
                $notificationMessage->delete();
            });

        foreach ($users as $user) {
            if ($user !== null) {
                UserNotification::query()->where('user_id', $user->id)->delete();
                $user->delete();
            }
        }
    }
}
