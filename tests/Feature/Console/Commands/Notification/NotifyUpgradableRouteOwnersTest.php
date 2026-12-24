<?php

namespace Tests\Feature\Console\Commands\Notification;

use App\Features\Notifications;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Expansion;
use App\Models\Laratrust\Role;
use App\Models\Mapping\MappingVersion;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Models\Notification\UserNotification;
use App\Models\User;
use App\Service\Notification\MappingVersion\MappingVersionNotificationService;
use App\Service\Notification\MappingVersion\MappingVersionNotificationServiceInterface;
use App\Service\Notification\NotificationServiceInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Notification')]
#[Group(Tier::FULL)]
final class NotifyUpgradableRouteOwnersTest extends PublicTestCase
{
    use CreatesDungeon;

    private const string COMMAND = 'notification:notifyupgradablerouteowners';

    private int $lastNotificationMessageIdBefore;

    /** @var array<int, DungeonRoute> */
    private array $dungeonRoutes = [];

    /** @var array<int, User> */
    private array $users = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->lastNotificationMessageIdBefore = (int)NotificationMessage::query()->max('id');

        Carbon::setTestNow(Carbon::now()->startOfMinute());
    }

    #[Test]
    public function handle_givenNewerMappingVersion_notifiesOwnersOfOutdatedRoutesOnly(): void
    {
        try {
            // Arrange
            $dungeon      = $this->createDungeon(['active' => true]);
            $otherDungeon = $this->createDungeon(['active' => true]);

            $owner         = $this->createUser();
            $sandboxOwner  = $this->createUser();
            $demoOwner     = $this->createUser();
            $draftOwner    = $this->createUser();
            $otherOwner    = $this->createUser();
            $outdatedRoute = $this->createRoute($dungeon, $owner);
            $this->createRoute($dungeon, $sandboxOwner, ['expires_at' => Carbon::now()->addHours(2)]);
            $this->createRoute($dungeon, $demoOwner, ['demo' => true]);
            $this->createRoute($dungeon, $draftOwner, ['upgrade_of_dungeon_route_id' => $outdatedRoute->id]);
            $this->createRoute($otherDungeon, $otherOwner);
            $newMappingVersion = $this->createNextMappingVersion($dungeon);

            // Act
            $this->notify();

            // Assert
            $messages = $this->getNewMessages([$dungeon, $otherDungeon]);
            self::assertCount(1, $messages, 'A dungeon without a newer mapping version notifies nobody');
            self::assertSame(
                sprintf('mapping_version_upgradable:%d:%d:%d', $dungeon->id, $newMappingVersion->game_version_id, $newMappingVersion->version),
                $messages->firstOrFail()->dedupe_key,
            );
            self::assertSame([$owner->id], $this->getRecipientIds($messages->firstOrFail()));
            self::assertSame(route('profile.routes', [], false), $messages->firstOrFail()->url);
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function go_givenMappingVersionUpgradableNotification_redirectsToTheOwnersRoutes(): void
    {
        try {
            // Arrange
            $dungeon = $this->createDungeon(['active' => true]);
            $owner   = $this->createUser();
            $owner->addRole(Role::query()->where('name', Role::ROLE_USER)->firstOrFail());
            Feature::for($owner)->activate(Notifications::class);
            $this->createRoute($dungeon, $owner);
            $this->createNextMappingVersion($dungeon);
            $this->notify();
            $notificationMessage = $this->getNewMessages([$dungeon])->firstOrFail();
            $this->be($owner);

            // Act
            $response = $this->post(route('notifications.go', ['notificationMessage' => $notificationMessage->id]));

            // Assert
            $response->assertRedirect(route('profile.routes'));
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenRouteNotEditedForSixMonths_skipsItsOwner(): void
    {
        try {
            // Arrange
            $dungeon     = $this->createDungeon(['active' => true]);
            $activeOwner = $this->createUser();
            $staleOwner  = $this->createUser();
            $this->createRoute($dungeon, $activeOwner, updatedAt: Carbon::now()->subMonths(6));
            $this->createRoute($dungeon, $staleOwner, updatedAt: Carbon::now()->subMonths(6)->subDay());
            $this->createNextMappingVersion($dungeon);

            // Act
            $this->notify();

            // Assert
            $messages = $this->getNewMessages([$dungeon]);
            self::assertCount(1, $messages);
            self::assertSame([$activeOwner->id], $this->getRecipientIds($messages->firstOrFail()));
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenVersionAnnouncedOverAWeekAgoAndItsDeliveriesPruned_notifiesNobodyAgain(): void
    {
        try {
            // Arrange
            $dungeon = $this->createDungeon(['active' => true]);
            $owner   = $this->createUser();
            $this->createRoute($dungeon, $owner);
            $this->createNextMappingVersion($dungeon);
            $this->notify();
            $firstMessage = $this->getNewMessages([$dungeon])->firstOrFail();
            UserNotification::query()->where('notification_message_id', $firstMessage->id)->delete();
            Carbon::setTestNow(Carbon::now()->addDays(MappingVersionNotificationService::RESUME_DAYS)->addMinute());

            // Act
            $this->notify();

            // Assert
            self::assertCount(1, $this->getNewMessages([$dungeon]));
            self::assertSame([], $this->getRecipientIds($firstMessage), 'A later deploy must not deliver the same version again');
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenEarlierRunStoppedHalfway_nextRunDeliversTheRestOnce(): void
    {
        try {
            // Arrange
            $dungeon  = $this->createDungeon(['active' => true]);
            $ownerIds = [];
            for ($i = 0; $i < 3; $i++) {
                $owner      = $this->createUser();
                $ownerIds[] = $owner->id;
                $this->createRoute($dungeon, $owner);
            }
            sort($ownerIds);
            $this->createNextMappingVersion($dungeon);
            $this->app->bind(
                MappingVersionNotificationServiceInterface::class,
                static fn($app) => $app->make(MappingVersionNotificationService::class, ['authorChunkSize' => 2]),
            );
            $this->recordNotifyUsersChunkSizes($ownerIds, $ownerIds[2]);
            $this->notify(expectFailure: true);
            $recipientsAfterFailure = $this->getRecipientIds($this->getNewMessages([$dungeon])->firstOrFail());
            $this->app->forgetInstance(NotificationServiceInterface::class);
            Carbon::setTestNow(Carbon::now()->addDays(MappingVersionNotificationService::RESUME_DAYS)->subMinute());

            // Act
            $this->notify();

            // Assert
            $messages = $this->getNewMessages([$dungeon]);
            self::assertSame([$ownerIds[0], $ownerIds[1]], $recipientsAfterFailure);
            self::assertCount(1, $messages);
            self::assertSame($ownerIds, $this->getRecipientIds($messages->firstOrFail()));
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenAnotherNewerMappingVersionLater_notifiesAgain(): void
    {
        try {
            // Arrange
            $dungeon = $this->createDungeon(['active' => true]);
            $owner   = $this->createUser();
            $this->createRoute($dungeon, $owner);
            $this->createNextMappingVersion($dungeon);
            $this->notify();
            $this->createNextMappingVersion($dungeon);

            // Act
            $this->notify();

            // Assert
            $messages = $this->getNewMessages([$dungeon]);
            self::assertCount(2, $messages);
            self::assertSame([$owner->id], $this->getRecipientIds(self::itemAt($messages, 1)));
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenTwoNewerMappingVersionsInOneRelease_notifiesOnceForTheNewest(): void
    {
        try {
            // Arrange
            $dungeon = $this->createDungeon(['active' => true]);
            $owner   = $this->createUser();
            $this->createRoute($dungeon, $owner);
            $this->createNextMappingVersion($dungeon);
            $newestMappingVersion = $this->createNextMappingVersion($dungeon);

            // Act
            $this->notify();

            // Assert
            $messages = $this->getNewMessages([$dungeon]);
            self::assertCount(1, $messages);
            self::assertSame($newestMappingVersion->version, $messages->firstOrFail()->params['version'] ?? null);
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenInactiveDungeonOrExpansion_notifiesOnlyTheVisibleDungeonsOwners(): void
    {
        try {
            // Arrange
            $inactiveDungeon          = $this->createDungeon(['active' => false]);
            $inactiveExpansionDungeon = $this->createDungeon(['active' => true, 'expansion_id' => Expansion::query()->where('active', false)->firstOrFail()->id]);
            $visibleDungeon           = $this->createDungeon(['active' => true]);

            $visibleOwner = $this->createUser();
            $this->createRoute($inactiveDungeon, $this->createUser());
            $this->createRoute($inactiveExpansionDungeon, $this->createUser());
            $this->createRoute($visibleDungeon, $visibleOwner);
            $this->createNextMappingVersion($inactiveDungeon);
            $this->createNextMappingVersion($inactiveExpansionDungeon);
            $this->createNextMappingVersion($visibleDungeon);

            // Act
            $this->notify();

            // Assert
            $messages = $this->getNewMessages([$inactiveDungeon, $inactiveExpansionDungeon, $visibleDungeon]);
            self::assertCount(1, $messages);
            self::assertSame([$visibleOwner->id], $this->getRecipientIds($messages->firstOrFail()));
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenMoreAuthorsThanOneChunk_notifiesEveryAuthorExactlyOnceInChunks(): void
    {
        try {
            // Arrange
            $dungeon  = $this->createDungeon(['active' => true]);
            $ownerIds = [];
            for ($i = 0; $i < 5; $i++) {
                $owner      = $this->createUser();
                $ownerIds[] = $owner->id;
                $this->createRoute($dungeon, $owner);
            }
            sort($ownerIds);
            $this->createNextMappingVersion($dungeon);

            $chunkSizes = $this->recordNotifyUsersChunkSizes($ownerIds);
            $this->app->bind(
                MappingVersionNotificationServiceInterface::class,
                static fn($app) => $app->make(MappingVersionNotificationService::class, ['authorChunkSize' => 2]),
            );

            // Act
            $this->notify();

            // Assert
            $messages = $this->getNewMessages([$dungeon]);
            self::assertSame([2, 2, 1], $chunkSizes->all());
            self::assertCount(1, $messages, 'Every chunk must deliver to the same message');
            self::assertSame($ownerIds, $this->getRecipientIds($messages->firstOrFail()));
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenOneDungeonFails_notifiesTheOtherAndTheNextRunRetriesTheFailedOne(): void
    {
        try {
            // Arrange
            $failingDungeon = $this->createDungeon(['active' => true]);
            $otherDungeon   = $this->createDungeon(['active' => true]);
            $failingOwner   = $this->createUser();
            $otherOwner     = $this->createUser();
            $this->createRoute($failingDungeon, $failingOwner);
            $this->createRoute($otherDungeon, $otherOwner);
            $this->createNextMappingVersion($failingDungeon);
            $this->createNextMappingVersion($otherDungeon);
            $this->recordNotifyUsersChunkSizes([$failingOwner->id, $otherOwner->id], $failingOwner->id);

            // Act
            $this->notify(expectFailure: true);
            $messagesAfterFailure = $this->getNewMessages([$failingDungeon, $otherDungeon]);
            $this->app->forgetInstance(NotificationServiceInterface::class);
            $this->notify();

            // Assert
            self::assertCount(1, $messagesAfterFailure, 'The dungeon after the failing one must still be notified');
            self::assertSame([$otherOwner->id], $this->getRecipientIds($messagesAfterFailure->firstOrFail()));
            self::assertCount(1, $this->getNewMessages([$failingDungeon]), 'The next run must notify the dungeon that failed');
            self::assertCount(1, $this->getNewMessages([$otherDungeon]));
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * Wraps the notification service to record how many of the given users each notifyUsers call was
     * given. Calls for other users - routes in the seeded test database - pass through unrecorded.
     *
     * @param  array<int, int>      $userIds
     * @param  int|null             $failingUserId A call naming this user throws instead of delivering.
     * @return Collection<int, int>
     */
    private function recordNotifyUsersChunkSizes(array $userIds, ?int $failingUserId = null): Collection
    {
        $chunkSizes = new Collection();

        /** @var NotificationServiceInterface $notificationService */
        $notificationService = $this->app->make(NotificationServiceInterface::class);

        $recordingNotificationService = $this->createStub(NotificationServiceInterface::class);
        $recordingNotificationService->method('notifyUsers')->willReturnCallback(
            static function (array $chunkUserIds, mixed ...$arguments) use ($chunkSizes, $notificationService, $userIds, $failingUserId): NotificationMessage {
                if ($failingUserId !== null && in_array($failingUserId, $chunkUserIds, true)) {
                    throw new RuntimeException('Delivery failed');
                }

                if (array_intersect($chunkUserIds, $userIds) !== []) {
                    $chunkSizes->push(count($chunkUserIds));
                }

                return $notificationService->notifyUsers($chunkUserIds, ...$arguments);
            },
        );
        $this->app->instance(NotificationServiceInterface::class, $recordingNotificationService);

        return $chunkSizes;
    }

    private function notify(bool $expectFailure = false): void
    {
        if (!$expectFailure) {
            self::assertSame(0, Artisan::call(self::COMMAND));

            return;
        }

        try {
            Artisan::call(self::COMMAND);
            self::fail('The command was expected to fail');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('Delivery failed', $runtimeException->getMessage());
        }
    }

    private function createNextMappingVersion(Dungeon $dungeon): MappingVersion
    {
        /** @var MappingVersion $currentMappingVersion */
        $currentMappingVersion = MappingVersion::query()->where('dungeon_id', $dungeon->id)->orderByDesc('version')->firstOrFail();

        return MappingVersion::create([
            'game_version_id'                 => $currentMappingVersion->game_version_id,
            'dungeon_id'                      => $dungeon->id,
            'version'                         => $currentMappingVersion->version + 1,
            'enemy_forces_required'           => 100,
            'enemy_forces_required_teeming'   => null,
            'enemy_forces_shrouded'           => 0,
            'enemy_forces_shrouded_zul_gamux' => 0,
            'timer_max_seconds'               => 1800,
            'facade_enabled'                  => false,
            'mdt_mapping_hash'                => null,
            'mdt_changes_pending'             => false,
        ]);
    }

    private function createUser(): User
    {
        return $this->users[] = User::factory()->create();
    }

    /**
     * A route on the dungeon's current mapping version.
     *
     * @param array<string, mixed> $attributes
     */
    private function createRoute(Dungeon $dungeon, User $author, array $attributes = [], ?Carbon $updatedAt = null): DungeonRoute
    {
        /** @var MappingVersion $mappingVersion */
        $mappingVersion = MappingVersion::query()->where('dungeon_id', $dungeon->id)->orderByDesc('version')->firstOrFail();

        $dungeonRoute = DungeonRoute::factory()->create(array_merge([
            'author_id'          => $author->id,
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'season_id'          => null,
            'expires_at'         => null,
        ], $attributes));

        if ($updatedAt !== null) {
            DungeonRoute::query()->whereKey($dungeonRoute->id)->toBase()->update(['updated_at' => $updatedAt]);
        }

        return $this->dungeonRoutes[] = $dungeonRoute;
    }

    /**
     * @param  array<int, Dungeon>                          $dungeons
     * @return EloquentCollection<int, NotificationMessage>
     */
    private function getNewMessages(array $dungeons): EloquentCollection
    {
        $dungeonIds = array_map(static fn(Dungeon $dungeon): int => $dungeon->id, $dungeons);

        return NotificationMessage::query()
            ->where('id', '>', $this->lastNotificationMessageIdBefore)
            ->where('type', NotificationType::MappingVersionUpgradable)
            ->orderBy('id')
            ->get()
            ->filter(static fn(NotificationMessage $message): bool => in_array((int)($message->params['dungeon_id'] ?? 0), $dungeonIds, true))
            ->values();
    }

    /**
     * @return array<int, int>
     */
    private function getRecipientIds(NotificationMessage $notificationMessage): array
    {
        return UserNotification::query()
            ->where('notification_message_id', $notificationMessage->id)
            ->orderBy('user_id')
            ->pluck('user_id')
            ->all();
    }

    private function cleanUp(): void
    {
        NotificationMessage::query()->where('id', '>', $this->lastNotificationMessageIdBefore)->get()
            ->each(static function (NotificationMessage $notificationMessage): void {
                UserNotification::query()->where('notification_message_id', $notificationMessage->id)->delete();
                $notificationMessage->delete();
            });

        foreach (array_reverse($this->dungeonRoutes) as $dungeonRoute) {
            $dungeonRoute->delete();
        }

        foreach ($this->users as $user) {
            UserNotification::query()->where('user_id', $user->id)->delete();
            Feature::for($user)->forget(Notifications::class);
            $user->delete();
        }
    }
}
