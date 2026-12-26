<?php

namespace Tests\Feature\Console\Commands\Scheduler\Notification;

use App\Console\Commands\Scheduler\Notification\ScanRouteChanges;
use App\Features\Notifications;
use App\Jobs\Notification\FanOutNotification;
use App\Models\Creator\CreatorFollow;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteFavorite;
use App\Models\Laratrust\Role;
use App\Models\Notification\Enums\NotificationChannel;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Models\Notification\UserNotification;
use App\Models\Notification\UserNotificationPreference;
use App\Models\PublishedState;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Notification')]
#[Group(Tier::FULL)]
final class ScanCreatorRouteChangesTest extends PublicTestCase
{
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

        Carbon::setTestNow(Carbon::now()->setTime(12, 0));
    }

    #[Test]
    public function handle_givenTenRoutesByOneCreatorOnOneDay_sendsOneMessageCountingThem(): void
    {
        try {
            // Arrange
            $creator  = $this->createUser();
            $follower = $this->createFollower($creator);
            for ($i = 0; $i < 10; $i++) {
                $this->createRoute($creator, Carbon::now()->subHours(2)->subMinutes($i));
            }

            // Act
            $this->runScan();

            // Assert
            $notificationMessages = $this->getMessagesForCreator($creator);
            self::assertCount(1, $notificationMessages);
            $notificationMessage = $notificationMessages->firstOrFail();
            self::assertSame(10, $notificationMessage->params['route_count'] ?? null);
            self::assertSame($creator->name, $notificationMessage->params['name'] ?? null);
            self::assertSame(route('profile.view', ['user' => $creator], false), $notificationMessage->url);
            self::assertSame(
                sprintf('creator_route_changed:%d:%s', $creator->id, Carbon::now()->format('Y-m-d')),
                $notificationMessage->dedupe_key,
            );
            self::assertSame([$follower->id], $this->getRecipientIds($notificationMessage));
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function go_givenCreatorRouteChangedNotification_redirectsToTheCreatorsProfile(): void
    {
        try {
            // Arrange
            $creator  = $this->createUser();
            $follower = $this->createFollower($creator);
            $this->allowNotifications($follower);
            $this->createRoute($creator, Carbon::now()->subHours(2));
            $this->runScan();
            $notificationMessage = $this->getMessagesForCreator($creator)->firstOrFail();
            $this->be($follower);

            // Act
            $response = $this->post(route('notifications.go', ['notificationMessage' => $notificationMessage->id]));

            // Assert
            $response->assertRedirect(route('profile.view', ['user' => $creator]));
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenTwoFollowedCreators_sendsOneMessagePerCreator(): void
    {
        try {
            // Arrange
            $creator      = $this->createUser();
            $otherCreator = $this->createUser();
            $follower     = $this->createFollower($creator);
            $this->createFollow($follower, $otherCreator);
            $this->createRoute($creator, Carbon::now()->subHours(2));
            $this->createRoute($creator, Carbon::now()->subHours(3));
            $this->createRoute($otherCreator, Carbon::now()->subHours(2));

            // Act
            $this->runScan();

            // Assert
            $creatorMessages      = $this->getMessagesForCreator($creator);
            $otherCreatorMessages = $this->getMessagesForCreator($otherCreator);
            self::assertCount(1, $creatorMessages);
            self::assertSame(2, $creatorMessages->firstOrFail()->params['route_count'] ?? null);
            self::assertCount(1, $otherCreatorMessages);
            self::assertSame(1, $otherCreatorMessages->firstOrFail()->params['route_count'] ?? null);
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenCreatorChangesMoreRoutesLaterThatDay_waitsForTheNextDay(): void
    {
        try {
            // Arrange
            $creator = $this->createUser();
            $this->createFollower($creator);
            $this->createRoute($creator, Carbon::now()->subHours(2));
            $this->runScan();
            $lateFollower = $this->createFollower($creator);
            $this->createRoute($creator, Carbon::now()->addHours(1));
            $this->createRoute($creator, Carbon::now()->addHours(2));

            // Act
            Carbon::setTestNow(Carbon::now()->addHours(4));
            $this->runScan();
            $messagesThatDay          = $this->getMessagesForCreator($creator);
            $lateFollowerCountThatDay = $this->countNotificationsFor($lateFollower);

            Carbon::setTestNow(Carbon::now()->addDay()->setTime(0, 30));
            $this->runScan();

            // Assert
            $messagesNextDay = $this->getMessagesForCreator($creator);
            self::assertCount(1, $messagesThatDay, 'A creator must notify at most once per day');
            self::assertSame(0, $lateFollowerCountThatDay, 'Nothing is sent to anybody for that creator until the next day');
            self::assertCount(2, $messagesNextDay);
            self::assertSame(2, self::itemAt($messagesNextDay, 1)->params['route_count'] ?? null, 'The next day only counts the routes changed since');
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * The once-a-day limit runs from when the followers got the message: yesterday's message
     * delivered today holds back today's changes until tomorrow.
     */
    #[Test]
    public function handle_givenYesterdaysMessageResumedToday_holdsTodaysChangesUntilTomorrow(): void
    {
        try {
            // Arrange
            $creator  = $this->createUser();
            $follower = $this->createFollower($creator);
            $this->createRoute($creator, Carbon::now()->subHours(2));
            $this->runScan();
            $yesterdaysMessage = $this->getMessagesForCreator($creator)->sole();
            UserNotification::query()->where('notification_message_id', $yesterdaysMessage->id)->delete();
            NotificationMessage::query()->whereKey($yesterdaysMessage->id)->update(['delivered_at' => null]);

            Carbon::setTestNow(Carbon::now()->addDay()->setTime(0, 30));
            $this->runScan();
            $this->createRoute($creator, Carbon::now()->addMinutes(10));

            // Act
            Carbon::setTestNow(Carbon::now()->addHour());
            $this->runScan();

            // Assert
            self::assertSame([$yesterdaysMessage->id], $this->getMessagesForCreator($creator)->pluck('id')->all());
            self::assertSame([$follower->id], $this->getRecipientIds($yesterdaysMessage));
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * A change still settling when the creator's message went out must not count as covered by it.
     */
    #[Test]
    public function handle_givenARouteStillSettlingWhenTheCreatorNotified_announcesItTheNextDay(): void
    {
        try {
            // Arrange
            Carbon::setTestNow(Carbon::now()->setTime(11, 0));
            $creator = $this->createUser();
            $this->createFollower($creator);
            $this->createRoute($creator, Carbon::now()->subHour());
            $this->createRoute($creator, Carbon::now()->subMinutes(10));

            // Act
            $this->runScan();
            Carbon::setTestNow(Carbon::now()->setTime(15, 0));
            $this->runScan();
            $messagesThatDay = $this->getMessagesForCreator($creator);
            Carbon::setTestNow(Carbon::now()->addDay()->setTime(0, 30));
            $this->runScan();

            // Assert
            $messagesNextDay = $this->getMessagesForCreator($creator);
            self::assertCount(1, $messagesThatDay);
            self::assertSame(1, $messagesThatDay->firstOrFail()->params['route_count'] ?? null);
            self::assertCount(2, $messagesNextDay, 'The route that was still settling must be announced the next day');
            self::assertSame(1, self::itemAt($messagesNextDay, 1)->params['route_count'] ?? null);
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenFollowerAlsoFavoritedTheRouteOverTwoPasses_sendsThemOneNotification(): void
    {
        try {
            // Arrange
            $creator  = $this->createUser();
            $follower = $this->createFollower($creator);
            $route    = $this->createRoute($creator, Carbon::now()->subHours(2));
            $this->createFavorite($route->id, $follower->id);

            // Act
            $this->runScan();
            Carbon::setTestNow(Carbon::now()->addMinutes(30));
            $this->runScan();

            // Assert
            self::assertSame(1, $this->countNotificationsFor($follower));
            self::assertCount(1, $this->getFavoriteMessagesForRoute($route));
            self::assertCount(0, $this->getMessagesForCreator($creator));
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * Above the inline threshold the favorite message is delivered by a queued job, which may not have run yet.
     */
    #[Test]
    public function handle_givenFavoriteMessageStillQueuedForFanOut_leavesTheFavoritingFollowerOutOfTheCreatorMessage(): void
    {
        $otherFavoriterIds = collect();

        try {
            // Arrange
            Queue::fake([FanOutNotification::class]);
            $creator            = $this->createUser();
            $favoritingFollower = $this->createFollower($creator);
            $otherFollower      = $this->createFollower($creator);
            $route              = $this->createRoute($creator, Carbon::now()->subHours(2));
            $this->createFavorite($route->id, $favoritingFollower->id);
            $otherFavoriterIds = $this->insertFavoriters($route->id, 200);

            // Act
            $this->runScan();

            // Assert
            Queue::assertPushed(FanOutNotification::class, 1);
            self::assertCount(1, $this->getFavoriteMessagesForRoute($route));
            self::assertSame([$otherFollower->id], $this->getRecipientIds($this->getMessagesForCreator($creator)->firstOrFail()));
        } finally {
            $this->cleanUp();
            User::query()->whereIn('id', $otherFavoriterIds)->toBase()->delete();
        }
    }

    /**
     * A favorite message covers the changes made before its settle cutoff, not those made before it was sent.
     */
    #[Test]
    public function handle_givenRouteChangedInTheSettleWindowOfTheFavoriteMessage_sendsTheFollowerTheCreatorMessage(): void
    {
        try {
            // Arrange
            $creator  = $this->createUser();
            $follower = $this->createFollower($creator);
            $route    = $this->createRoute($creator, Carbon::now()->subHours(2)->subMinutes(10));
            $this->createFavorite($route->id, $follower->id);
            $this->createDeliveredFavoriteMessage($route, $follower, Carbon::now()->subHours(2), Carbon::now()->subHours(2)->subMinutes(30));

            // Act
            $this->runScan();

            // Assert
            self::assertCount(1, $this->getFavoriteMessagesForRoute($route), 'The favorite scan is still in its cooldown');
            $creatorMessages = $this->getMessagesForCreator($creator);
            self::assertCount(1, $creatorMessages);
            self::assertSame([$follower->id], $this->getRecipientIds($creatorMessages->firstOrFail()));
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * The favorite message's settle cutoff lies after the change, so it announced it.
     */
    #[Test]
    public function handle_givenRouteChangedBeforeTheCutoffOfTheFavoriteMessage_leavesTheFollowerOut(): void
    {
        try {
            // Arrange
            $creator       = $this->createUser();
            $follower      = $this->createFollower($creator);
            $otherFollower = $this->createFollower($creator);
            $route         = $this->createRoute($creator, Carbon::now()->subHours(3));
            $this->createFavorite($route->id, $follower->id);
            $this->createDeliveredFavoriteMessage($route, $follower, Carbon::now()->subHours(2), Carbon::now()->subHours(2)->subMinutes(30));

            // Act
            $this->runScan();

            // Assert
            self::assertSame([$otherFollower->id], $this->getRecipientIds($this->getMessagesForCreator($creator)->firstOrFail()));
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * A favorite notification about an earlier change of the route says nothing about this one.
     */
    #[Test]
    public function handle_givenFollowerGotAFavoriteNotificationAboutAnEarlierChange_sendsThemTheCreatorMessage(): void
    {
        try {
            // Arrange
            $creator  = $this->createUser();
            $follower = $this->createFollower($creator);
            $route    = $this->createRoute($creator, Carbon::now()->subHours(2));
            $this->createRoute($creator, Carbon::now()->subHours(40));
            $this->createFavorite($route->id, $follower->id);
            $this->createDeliveredFavoriteMessage($route, $follower, Carbon::now()->subHours(30));

            // Act
            $this->runScan();

            // Assert
            $creatorMessages = $this->getMessagesForCreator($creator);
            self::assertCount(1, $creatorMessages);
            self::assertSame([$follower->id], $this->getRecipientIds($creatorMessages->firstOrFail()));
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * The favorite message only told them about one of the routes the creator message covers.
     */
    #[Test]
    public function handle_givenFollowerAlsoFavoritedOneOfTheRoutes_sendsThemTheCreatorMessageToo(): void
    {
        try {
            // Arrange
            $creator            = $this->createUser();
            $favoritingFollower = $this->createFollower($creator);
            $otherFollower      = $this->createFollower($creator);
            $favoritedRoute     = $this->createRoute($creator, Carbon::now()->subHours(2));
            $this->createRoute($creator, Carbon::now()->subHours(3));
            $this->createFavorite($favoritedRoute->id, $favoritingFollower->id);

            // Act
            $this->runScan();

            // Assert
            self::assertSame([$favoritingFollower->id], $this->getRecipientIds($this->getFavoriteMessagesForRoute($favoritedRoute)->firstOrFail()));
            self::assertEqualsCanonicalizing(
                [$favoritingFollower->id, $otherFollower->id],
                $this->getRecipientIds($this->getMessagesForCreator($creator)->firstOrFail()),
            );
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenFollowerFavoritedEveryRouteTheMessageCovers_sendsThemOnlyTheFavoriteMessages(): void
    {
        try {
            // Arrange
            $creator            = $this->createUser();
            $favoritingFollower = $this->createFollower($creator);
            $otherFollower      = $this->createFollower($creator);
            foreach ([2, 3] as $hoursAgo) {
                $route = $this->createRoute($creator, Carbon::now()->subHours($hoursAgo));
                $this->createFavorite($route->id, $favoritingFollower->id);
            }

            // Act
            $this->runScan();

            // Assert
            self::assertSame(2, $this->countNotificationsFor($favoritingFollower));
            self::assertSame([$otherFollower->id], $this->getRecipientIds($this->getMessagesForCreator($creator)->firstOrFail()));
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenFollowerWhoFollowedAfterEveryChange_leavesThemOut(): void
    {
        try {
            // Arrange
            $creator     = $this->createUser();
            $oldFollower = $this->createFollower($creator);
            $this->createFollower($creator, Carbon::now()->subHour());
            $this->createRoute($creator, Carbon::now()->subHours(2));

            // Act
            $this->runScan();

            // Assert
            self::assertSame([$oldFollower->id], $this->getRecipientIds($this->getMessagesForCreator($creator)->firstOrFail()));
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenFollowerWhoFollowedBetweenTwoChanges_sendsThemTheMessage(): void
    {
        try {
            // Arrange
            $creator     = $this->createUser();
            $newFollower = $this->createFollower($creator, Carbon::now()->subHours(2));
            $this->createRoute($creator, Carbon::now()->subHours(3));
            $this->createRoute($creator, Carbon::now()->subHour());

            // Act
            $this->runScan();

            // Assert
            $creatorMessages = $this->getMessagesForCreator($creator);
            self::assertCount(1, $creatorMessages);
            self::assertSame([$newFollower->id], $this->getRecipientIds($creatorMessages->firstOrFail()));
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenRouteWhoseAuthorRowIsGone_stillNotifiesForTheOtherCreators(): void
    {
        try {
            // Arrange
            $goneCreator = $this->createUser();
            $creator     = $this->createUser();
            $follower    = $this->createFollower($goneCreator);
            $this->createFollow($follower, $creator);
            $this->createRoute($goneCreator, Carbon::now()->subHours(2));
            $this->createRoute($creator, Carbon::now()->subHours(2));
            User::query()->whereKey($goneCreator->id)->toBase()->delete();

            // Act
            $this->runScan();

            // Assert
            self::assertCount(0, $this->getMessagesForCreator($goneCreator));
            $creatorMessages = $this->getMessagesForCreator($creator);
            self::assertCount(1, $creatorMessages);
            self::assertSame([$follower->id], $this->getRecipientIds($creatorMessages->firstOrFail()));
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * Leaving them out of the creator's message too would mean they hear about neither.
     */
    #[Test]
    public function handle_givenFollowerFavoritedARouteButSwitchedFavoriteNotificationsOff_stillSendsThemTheCreatorMessage(): void
    {
        try {
            // Arrange
            $creator  = $this->createUser();
            $follower = $this->createFollower($creator);
            $route    = $this->createRoute($creator, Carbon::now()->subHours(2));
            $this->createFavorite($route->id, $follower->id);
            UserNotificationPreference::factory()->create([
                'user_id' => $follower->id,
                'type'    => NotificationType::FavoriteRouteChanged,
                'channel' => NotificationChannel::Internal,
                'enabled' => false,
            ]);

            // Act
            $this->runScan();

            // Assert
            $creatorMessages = $this->getMessagesForCreator($creator);
            self::assertSame([], $this->getRecipientIds($this->getFavoriteMessagesForRoute($route)->firstOrFail()));
            self::assertCount(1, $creatorMessages);
            self::assertSame([$follower->id], $this->getRecipientIds($creatorMessages->firstOrFail()));
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenCreatorFollowingThemself_doesNotNotifyThem(): void
    {
        try {
            // Arrange
            $creator  = $this->createUser();
            $follower = $this->createFollower($creator);
            $this->createFollow($creator, $creator);
            $this->createRoute($creator, Carbon::now()->subHours(2));

            // Act
            $this->runScan();

            // Assert
            self::assertSame([$follower->id], $this->getRecipientIds($this->getMessagesForCreator($creator)->firstOrFail()));
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * dungeonroute:touch, a team change or an enemy forces refresh moves updated_at without anyone editing the route.
     */
    #[Test]
    public function handle_givenRouteWhoseUpdatedAtMovedWithoutAnEdit_leavesItOut(): void
    {
        try {
            // Arrange
            $creator = $this->createUser();
            $this->createFollower($creator);
            $untouchedRoute = $this->createRoute($creator, Carbon::now()->subDays(10));
            $editedRoute    = $this->createRoute($creator, Carbon::now()->subHours(2));
            DungeonRoute::query()
                ->whereKey([$untouchedRoute->id, $editedRoute->id])
                ->toBase()
                ->update(['updated_at' => Carbon::now()->subHours(2)->toDateTimeString()]);

            // Act
            $this->runScan();

            // Assert
            $notificationMessages = $this->getMessagesForCreator($creator);
            self::assertCount(1, $notificationMessages);
            self::assertSame(1, $notificationMessages->firstOrFail()->params['route_count'] ?? null);
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * @param array<string, mixed> $attributes
     */
    #[Test]
    #[DataProvider('notPubliclyListedRouteProvider')]
    public function handle_givenRouteThatIsNotPubliclyListed_leavesItOut(array $attributes): void
    {
        try {
            // Arrange
            $creator = $this->createUser();
            $this->createFollower($creator);
            $this->createRoute($creator, Carbon::now()->subHours(2), $attributes);
            $this->createRoute($creator, Carbon::now()->subHours(2));

            // Act
            $this->runScan();

            // Assert
            $notificationMessages = $this->getMessagesForCreator($creator);
            self::assertCount(1, $notificationMessages);
            self::assertSame(1, $notificationMessages->firstOrFail()->params['route_count'] ?? null);
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function notPubliclyListedRouteProvider(): array
    {
        return [
            'unpublished'     => [['published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED]]],
            'team'            => [['published_state_id' => PublishedState::ALL[PublishedState::TEAM]]],
            'world with link' => [['published_state_id' => PublishedState::ALL[PublishedState::WORLD_WITH_LINK]]],
            'sandbox'         => [['expires_at' => Carbon::now()->addHours(2)]],
            'demo'            => [['demo' => 1]],
        ];
    }

    #[Test]
    public function handle_givenCreatorNobodyFollows_sendsNothing(): void
    {
        try {
            // Arrange
            $creator = $this->createUser();
            $this->createRoute($creator, Carbon::now()->subHours(2));

            // Act
            $this->runScan();

            // Assert
            self::assertCount(0, $this->getMessagesForCreator($creator));
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * Favorited well before any change the test makes, so the favorite scan addresses the user.
     */
    private function createFavorite(int $dungeonRouteId, int $userId): void
    {
        (new DungeonRouteFavorite())->forceFill([
            'dungeon_route_id' => $dungeonRouteId,
            'user_id'          => $userId,
            'created_at'       => Carbon::now()->subDays(30),
        ])->save();
    }

    /**
     * Bare rows: they only have to push the favorite message over the inline delivery threshold.
     *
     * @return Collection<int, int> The ids of the created users
     */
    private function insertFavoriters(int $dungeonRouteId, int $count): Collection
    {
        $attributes = User::factory()->raw();
        $prefix     = Str::random(10);
        User::query()->toBase()->insert(array_map(static fn(int $index): array => [
            ...$attributes,
            'email'      => sprintf('%s_%d@example.com', $prefix, $index),
            'public_key' => sprintf('%s%d', $prefix, $index),
        ], range(1, $count)));

        /** @var Collection<int, int> $userIds */
        $userIds = User::query()->where('email', 'like', sprintf('%s\\_%%', $prefix))->pluck('id');
        DungeonRouteFavorite::query()->toBase()->insert($userIds->map(static fn(int $userId): array => [
            'dungeon_route_id' => $dungeonRouteId,
            'user_id'          => $userId,
            'created_at'       => Carbon::now()->subDays(30),
        ])->all());

        return $userIds;
    }

    private function runScan(): void
    {
        $this->artisan(ScanRouteChanges::class)->assertSuccessful();
    }

    private function createUser(): User
    {
        $user          = User::factory()->create();
        $this->users[] = $user;

        return $user;
    }

    private function allowNotifications(User $user): void
    {
        $user->addRole(Role::query()->where('name', Role::ROLE_USER)->firstOrFail());
        Feature::for($user)->activate(Notifications::class);
    }

    /**
     * @param Carbon|null $followedAt Defaults to well before any route a test changes.
     */
    private function createFollower(User $creator, ?Carbon $followedAt = null): User
    {
        $follower = $this->createUser();
        $this->createFollow($follower, $creator, $followedAt);

        return $follower;
    }

    private function createFollow(User $follower, User $creator, ?Carbon $followedAt = null): void
    {
        $creatorFollow = CreatorFollow::factory()->forFollower($follower)->forCreator($creator)->create();
        CreatorFollow::query()
            ->whereKey($creatorFollow->id)
            ->toBase()
            ->update(['created_at' => ($followedAt ?? Carbon::now()->subDays(7))->toDateTimeString()]);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createRoute(User $author, Carbon $contentUpdatedAt, array $attributes = []): DungeonRoute
    {
        $dungeonRoute = DungeonRoute::factory()->create([
            'author_id'          => $author->id,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            'expires_at'         => null,
            ...$attributes,
        ]);
        $this->dungeonRoutes[] = $dungeonRoute;

        DungeonRoute::query()->whereKey($dungeonRoute->id)->toBase()->update(['content_updated_at' => $contentUpdatedAt->toDateTimeString()]);

        return $dungeonRoute;
    }

    private function createDeliveredFavoriteMessage(DungeonRoute $dungeonRoute, User $recipient, Carbon $createdAt, ?Carbon $changedBefore = null): void
    {
        $params = ['dungeon_route_id' => $dungeonRoute->id, 'title' => $dungeonRoute->title];
        if ($changedBefore !== null) {
            $params['changed_before'] = $changedBefore->toIso8601String();
        }

        $notificationMessage = NotificationMessage::factory()->create([
            'type'       => NotificationType::FavoriteRouteChanged,
            'body'       => null,
            'params'     => $params,
            'created_by' => null,
        ]);
        NotificationMessage::query()->whereKey($notificationMessage->id)->toBase()->update(['created_at' => $createdAt->toDateTimeString()]);

        UserNotification::query()->create([
            'user_id'                 => $recipient->id,
            'notification_message_id' => $notificationMessage->id,
        ]);
    }

    /**
     * @return EloquentCollection<int, NotificationMessage>
     */
    private function getMessagesForCreator(User $creator): EloquentCollection
    {
        return NotificationMessage::query()
            ->where('type', NotificationType::CreatorRouteChanged)
            ->where('params->creator_user_id', $creator->id)
            ->orderBy('id')
            ->get();
    }

    /**
     * @return EloquentCollection<int, NotificationMessage>
     */
    private function getFavoriteMessagesForRoute(DungeonRoute $dungeonRoute): EloquentCollection
    {
        return NotificationMessage::query()
            ->where('type', NotificationType::FavoriteRouteChanged)
            ->where('params->dungeon_route_id', $dungeonRoute->id)
            ->get();
    }

    private function countNotificationsFor(User $user): int
    {
        return UserNotification::query()->where('user_id', $user->id)->count();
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
            ->map(static fn($userId): int => (int)$userId)
            ->all();
    }

    private function cleanUp(): void
    {
        Carbon::setTestNow();

        NotificationMessage::query()
            ->where('id', '>', $this->lastNotificationMessageIdBefore)
            ->whereIn('type', [NotificationType::CreatorRouteChanged, NotificationType::FavoriteRouteChanged])
            ->get()
            ->each(static function (NotificationMessage $notificationMessage): void {
                UserNotification::query()->where('notification_message_id', $notificationMessage->id)->delete();
                $notificationMessage->delete();
            });

        foreach ($this->dungeonRoutes as $dungeonRoute) {
            DungeonRouteFavorite::query()->where('dungeon_route_id', $dungeonRoute->id)->delete();
            $dungeonRoute->delete();
        }

        foreach ($this->users as $user) {
            CreatorFollow::query()->where('user_id', $user->id)->orWhere('creator_user_id', $user->id)->delete();
            UserNotificationPreference::query()->where('user_id', $user->id)->delete();
            UserNotification::query()->where('user_id', $user->id)->delete();
            Feature::for($user)->forget(Notifications::class);
            $user->delete();
        }
    }
}
