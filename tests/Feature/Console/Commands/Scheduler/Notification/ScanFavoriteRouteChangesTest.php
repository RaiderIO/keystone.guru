<?php

namespace Tests\Feature\Console\Commands\Scheduler\Notification;

use App\Console\Commands\Scheduler\DungeonRoute\Touch;
use App\Console\Commands\Scheduler\Notification\ScanRouteChanges;
use App\Features\Notifications;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteFavorite;
use App\Models\Laratrust\Role;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Models\Notification\UserNotification;
use App\Models\PublishedState;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Notification')]
#[Group(Tier::FULL)]
final class ScanFavoriteRouteChangesTest extends PublicTestCase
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
    public function handle_givenRouteTouched20MinutesAgo_skipsItUntilItSettles(): void
    {
        try {
            // Arrange
            $favoriter    = $this->createUser();
            $dungeonRoute = $this->createFavoritedRoute(Carbon::now()->subMinutes(20), [$favoriter]);

            // Act
            $this->runScan();
            $messagesWhileEditing = $this->getMessagesForRoute($dungeonRoute);

            Carbon::setTestNow(Carbon::now()->addMinutes(15));
            $this->runScan();

            // Assert
            $messagesAfterSettling = $this->getMessagesForRoute($dungeonRoute);
            self::assertCount(0, $messagesWhileEditing, 'A route changed inside the settle window must not notify yet');
            self::assertCount(1, $messagesAfterSettling, 'A settled route must notify on the next run');
            self::assertSame([$favoriter->id], $this->getRecipientIds($messagesAfterSettling->firstOrFail()));
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenRouteNotified3DaysAgo_skipsIt(): void
    {
        try {
            // Arrange
            $dungeonRoute = $this->createFavoritedRoute(Carbon::now()->subHours(2), [$this->createUser()]);
            $this->createPreviousMessage($dungeonRoute, Carbon::now()->subDays(3));

            // Act
            $this->runScan();

            // Assert
            self::assertCount(1, $this->getMessagesForRoute($dungeonRoute));
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * A message whose fan-out never finished must not hold the route back for the cooldown: the
     * next run picks up the same day's message and delivers it.
     */
    #[Test]
    public function handle_givenTodaysMessageForTheRouteWasNeverDelivered_deliversItOnTheNextRun(): void
    {
        try {
            // Arrange
            $favoriter       = $this->createUser();
            $dungeonRoute    = $this->createFavoritedRoute(Carbon::now()->subHours(2), [$favoriter]);
            $previousMessage = $this->createPreviousMessage(
                $dungeonRoute,
                Carbon::now()->subHour(),
                false,
                sprintf('%s:%d:%s', NotificationType::FavoriteRouteChanged->value, $dungeonRoute->id, Carbon::now()->format('Y-m-d')),
            );

            // Act
            $this->runScan();

            // Assert
            $notificationMessages = $this->getMessagesForRoute($dungeonRoute);
            self::assertSame([$previousMessage->id], $notificationMessages->pluck('id')->all());
            self::assertSame([$favoriter->id], $this->getRecipientIds($previousMessage));
            self::assertNotNull(self::freshModel($previousMessage)->delivered_at);
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * A fan-out still pending at midnight must be resumed under its own key: a second day's message
     * would reach its partial recipients twice.
     */
    #[Test]
    public function handle_givenYesterdaysMessageForTheRouteWasPartlyDelivered_resumesItInsteadOfSendingANewOne(): void
    {
        try {
            // Arrange
            $partialRecipient = $this->createUser();
            $missedRecipient  = $this->createUser();
            $dungeonRoute     = $this->createFavoritedRoute(Carbon::now()->subHours(20), [$partialRecipient, $missedRecipient]);
            $previousMessage  = $this->createPreviousMessage(
                $dungeonRoute,
                Carbon::now()->subHours(19),
                false,
                sprintf('%s:%d:%s', NotificationType::FavoriteRouteChanged->value, $dungeonRoute->id, Carbon::now()->subDay()->format('Y-m-d')),
            );
            UserNotification::query()->insert([
                'notification_message_id' => $previousMessage->id,
                'user_id'                 => $partialRecipient->id,
                'created_at'              => Carbon::now()->subHours(19),
            ]);

            // Act
            $this->runScan();

            // Assert
            self::assertSame([$previousMessage->id], $this->getMessagesForRoute($dungeonRoute)->pluck('id')->all());
            self::assertEqualsCanonicalizing([$partialRecipient->id, $missedRecipient->id], $this->getRecipientIds($previousMessage));
            self::assertNotNull(self::freshModel($previousMessage)->delivered_at);
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenRouteNotified8DaysAgo_notifiesAgain(): void
    {
        try {
            // Arrange
            $dungeonRoute = $this->createFavoritedRoute(Carbon::now()->subHours(2), [$this->createUser()]);
            $this->createPreviousMessage($dungeonRoute, Carbon::now()->subDays(8));

            // Act
            $this->runScan();

            // Assert
            self::assertCount(2, $this->getMessagesForRoute($dungeonRoute));
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * A cooldown shorter than the lookback must not announce the same change twice.
     */
    #[Test]
    public function handle_givenRouteNotifiedAfterItsLastChangeOutsideTheCooldown_skipsIt(): void
    {
        try {
            // Arrange
            config(['keystoneguru.notifications.favorite_route_cooldown_days' => 1]);
            $dungeonRoute = $this->createFavoritedRoute(Carbon::now()->subHours(40), [$this->createUser()]);
            $this->createPreviousMessage($dungeonRoute, Carbon::now()->subHours(30));

            // Act
            $this->runScan();

            // Assert
            self::assertCount(1, $this->getMessagesForRoute($dungeonRoute));
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenRouteWithSeveralFavoriters_sendsOneMessageToAllOfThem(): void
    {
        try {
            // Arrange
            $favoriters   = [$this->createUser(), $this->createUser(), $this->createUser()];
            $dungeonRoute = $this->createFavoritedRoute(Carbon::now()->subHours(2), $favoriters);

            // Act
            $this->runScan();

            // Assert
            $notificationMessages = $this->getMessagesForRoute($dungeonRoute);
            self::assertCount(1, $notificationMessages);
            $notificationMessage = $notificationMessages->firstOrFail();
            self::assertEqualsCanonicalizing(
                array_map(static fn(User $user): int => $user->id, $favoriters),
                $this->getRecipientIds($notificationMessage),
            );
            self::assertSame($dungeonRoute->title, $notificationMessage->params['title'] ?? null);
            self::assertStringContainsString($dungeonRoute->public_key, (string)$notificationMessage->url);
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function go_givenFavoriteRouteChangedNotification_redirectsToTheRoute(): void
    {
        try {
            // Arrange
            $favoriter = $this->createUser();
            $this->allowNotifications($favoriter);
            $dungeonRoute = $this->createFavoritedRoute(Carbon::now()->subHours(2), [$favoriter]);
            $this->runScan();
            $notificationMessage = $this->getMessagesForRoute($dungeonRoute)->firstOrFail();
            $this->be($favoriter);

            // Act
            $response = $this->post(route('notifications.go', ['notificationMessage' => $notificationMessage->id]));

            // Assert
            $response->assertRedirect(route('dungeonroute.view', [
                'dungeon'      => $dungeonRoute->dungeon,
                'dungeonroute' => $dungeonRoute,
                'title'        => $dungeonRoute->getTitleSlug(),
            ]));
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenAuthorFavoritedTheirOwnRoute_doesNotNotifyTheAuthor(): void
    {
        try {
            // Arrange
            $author          = $this->createUser();
            $favoriter       = $this->createUser();
            $sharedRoute     = $this->createFavoritedRoute(Carbon::now()->subHours(2), [$author, $favoriter], ['author_id' => $author->id]);
            $authorOnlyRoute = $this->createFavoritedRoute(Carbon::now()->subHours(2), [$author], ['author_id' => $author->id]);

            // Act
            $this->runScan();

            // Assert
            $sharedRouteMessages = $this->getMessagesForRoute($sharedRoute);
            self::assertCount(1, $sharedRouteMessages);
            self::assertSame([$favoriter->id], $this->getRecipientIds($sharedRouteMessages->firstOrFail()));
            self::assertCount(0, $this->getMessagesForRoute($authorOnlyRoute));
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * @param array<string, mixed> $attributes
     */
    #[Test]
    #[DataProvider('notPubliclyListedRouteProvider')]
    public function handle_givenRouteThatIsNotPubliclyListed_notifiesNobody(array $attributes): void
    {
        try {
            // Arrange
            $favoriter   = $this->createUser();
            $hiddenRoute = $this->createFavoritedRoute(Carbon::now()->subHours(2), [$favoriter], $attributes);
            $publicRoute = $this->createFavoritedRoute(Carbon::now()->subHours(2), [$favoriter]);

            // Act
            $this->runScan();

            // Assert
            self::assertCount(0, $this->getMessagesForRoute($hiddenRoute));
            self::assertCount(1, $this->getMessagesForRoute($publicRoute));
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
    public function handle_givenChangesAroundTheLookbackBeforeTheCooldown_notifiesOnlyTheChangeInsideIt(): void
    {
        try {
            // Arrange
            $favoriter   = $this->createUser();
            $insideRoute = $this->createFavoritedRoute(Carbon::now()->subDays(7)->subHours(47), [$favoriter]);
            $beforeRoute = $this->createFavoritedRoute(Carbon::now()->subDays(7)->subHours(49), [$favoriter]);

            // Act
            $this->runScan();

            // Assert
            self::assertCount(1, $this->getMessagesForRoute($insideRoute));
            self::assertCount(0, $this->getMessagesForRoute($beforeRoute));
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * The route notified a little over 7 days ago and was edited two days later, inside its cooldown
     * and long before the lookback of the run that ends the cooldown.
     */
    #[Test]
    public function handle_givenRouteEditedDuringItsCooldown_announcesTheEditOnceTheCooldownEnds(): void
    {
        try {
            // Arrange
            $favoriter    = $this->createUser();
            $dungeonRoute = $this->createFavoritedRoute(Carbon::now()->subDays(5), [$favoriter]);
            $this->createPreviousMessage($dungeonRoute, Carbon::now()->subDays(7)->subHour());
            $now = Carbon::now();

            // Act
            Carbon::setTestNow($now->copy()->subHours(2));
            $this->runScan();
            $messagesDuringCooldown = $this->getMessagesForRoute($dungeonRoute);

            Carbon::setTestNow($now);
            $this->runScan();

            // Assert
            $messagesAfterCooldown = $this->getMessagesForRoute($dungeonRoute);
            self::assertCount(1, $messagesDuringCooldown, 'The route is still cooling down');
            self::assertCount(2, $messagesAfterCooldown, 'The edit made during the cooldown must be announced once it ends');
            $newMessage = $messagesAfterCooldown->sortByDesc('id')->firstOrFail();
            self::assertSame([$favoriter->id], $this->getRecipientIds($newMessage));
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * A favorite without a timestamp was made before favorites were timestamped, so before any change
     * the scan can still see.
     */
    #[Test]
    public function handle_givenFavoritesMadeBeforeAndAfterTheChange_notifiesOnlyThoseFromBeforeIt(): void
    {
        try {
            // Arrange
            $earlyFavoriter     = $this->createUser();
            $lateFavoriter      = $this->createUser();
            $untimedFavoriter   = $this->createUser();
            $dungeonRoute       = $this->createFavoritedRoute(Carbon::now()->subHours(2), []);
            $lateFavoritedRoute = $this->createFavoritedRoute(Carbon::now()->subHours(2), []);
            $this->createFavorite($dungeonRoute, $earlyFavoriter, Carbon::now()->subHours(3));
            $this->createFavorite($dungeonRoute, $lateFavoriter, Carbon::now()->subHour());
            $this->createFavorite($dungeonRoute, $untimedFavoriter, null);
            $this->createFavorite($lateFavoritedRoute, $lateFavoriter, Carbon::now()->subHour());

            // Act
            $this->runScan();

            // Assert
            $notificationMessages = $this->getMessagesForRoute($dungeonRoute);
            self::assertCount(1, $notificationMessages);
            self::assertEqualsCanonicalizing(
                [$earlyFavoriter->id, $untimedFavoriter->id],
                $this->getRecipientIds($notificationMessages->firstOrFail()),
            );
            self::assertCount(0, $this->getMessagesForRoute($lateFavoritedRoute));
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function favorite_givenRouteFavorited_recordsWhenItWasFavorited(): void
    {
        try {
            // Arrange
            $favoriter    = $this->createUser();
            $dungeonRoute = $this->createFavoritedRoute(Carbon::now()->subHours(2), []);
            $favoriter->addRole(Role::query()->where('name', Role::ROLE_USER)->firstOrFail());

            // Act
            $response = $this->actingAs($favoriter)->post(route('api.dungeonroute.favorite', ['dungeonRoute' => $dungeonRoute]), [], ['X-Requested-With' => 'XMLHttpRequest']);

            // Assert
            $response->assertNoContent();
            self::assertSame(
                Carbon::now()->toDateTimeString(),
                DungeonRouteFavorite::query()
                    ->where('dungeon_route_id', $dungeonRoute->id)
                    ->where('user_id', $favoriter->id)
                    ->firstOrFail()
                    ->created_at
                    ?->toDateTimeString(),
            );
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenSecondRunOnTheSameDayWithoutCooldown_createsNoSecondMessage(): void
    {
        try {
            // Arrange - without a cooldown, a change after the first run passes every lookup guard
            config(['keystoneguru.notifications.favorite_route_cooldown_days' => 0]);
            $dungeonRoute = $this->createFavoritedRoute(Carbon::now()->subHours(1), [$this->createUser()]);
            $this->runScan();
            $this->setContentUpdatedAt($dungeonRoute, Carbon::now()->addMinutes(5));
            Carbon::setTestNow(Carbon::now()->addMinutes(40));

            // Act
            $this->runScan();

            // Assert
            $notificationMessages = $this->getMessagesForRoute($dungeonRoute);
            self::assertCount(1, $notificationMessages);
            self::assertSame(
                sprintf('favorite_route_changed:%d:%s', $dungeonRoute->id, Carbon::now()->format('Y-m-d')),
                $notificationMessages->firstOrFail()->dedupe_key,
            );
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * dungeonroute:touch moves updated_at of every route of a team each week without anyone editing them.
     */
    #[Test]
    public function handle_givenRouteOnlyTouchedForItsTeam_skipsIt(): void
    {
        try {
            // Arrange
            $teamId       = (int)Team::query()->max('id') + 1000;
            $favoriter    = $this->createUser();
            $touchedRoute = $this->createFavoritedRoute(Carbon::now()->subDays(10), [$favoriter], ['team_id' => $teamId]);
            $editedRoute  = $this->createFavoritedRoute(Carbon::now()->subHours(2), [$favoriter]);
            Carbon::setTestNow(Carbon::now()->subHours(2));
            $this->artisan(Touch::class, ['teamId' => $teamId])->assertSuccessful();
            Carbon::setTestNow(Carbon::now()->addHours(2));

            // Act
            $this->runScan();

            // Assert
            self::assertSame(
                Carbon::now()->subHours(2)->toDateTimeString(),
                DungeonRoute::query()->findOrFail($touchedRoute->id)->updated_at->toDateTimeString(),
                'The touch must have moved updated_at into the scanned window',
            );
            self::assertCount(0, $this->getMessagesForRoute($touchedRoute));
            self::assertCount(1, $this->getMessagesForRoute($editedRoute));
        } finally {
            $this->cleanUp();
        }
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
     * @param array<int, User>     $favoriters
     * @param array<string, mixed> $attributes
     */
    private function createFavoritedRoute(Carbon $contentUpdatedAt, array $favoriters, array $attributes = []): DungeonRoute
    {
        if (!isset($attributes['author_id'])) {
            $attributes['author_id'] = $this->createUser()->id;
        }

        $dungeonRoute = DungeonRoute::factory()->create([
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            'expires_at'         => null,
            ...$attributes,
        ]);
        $this->dungeonRoutes[] = $dungeonRoute;

        foreach ($favoriters as $favoriter) {
            $this->createFavorite($dungeonRoute, $favoriter, Carbon::now()->subDays(30));
        }

        $this->setContentUpdatedAt($dungeonRoute, $contentUpdatedAt);

        return $dungeonRoute;
    }

    private function createFavorite(DungeonRoute $dungeonRoute, User $user, ?Carbon $favoritedAt): void
    {
        $dungeonRouteFavorite = DungeonRouteFavorite::create([
            'dungeon_route_id' => $dungeonRoute->id,
            'user_id'          => $user->id,
        ]);

        DungeonRouteFavorite::query()->whereKey($dungeonRouteFavorite->id)->toBase()->update([
            'created_at' => $favoritedAt?->toDateTimeString(),
            'updated_at' => $favoritedAt?->toDateTimeString(),
        ]);
    }

    private function setContentUpdatedAt(DungeonRoute $dungeonRoute, Carbon $contentUpdatedAt): void
    {
        DungeonRoute::query()->whereKey($dungeonRoute->id)->toBase()->update(['content_updated_at' => $contentUpdatedAt->toDateTimeString()]);
    }

    private function createPreviousMessage(
        DungeonRoute $dungeonRoute,
        Carbon       $createdAt,
        bool         $delivered = true,
        ?string      $dedupeKey = null,
    ): NotificationMessage {
        $notificationMessage = NotificationMessage::factory()->create([
            'type'         => NotificationType::FavoriteRouteChanged,
            'body'         => null,
            'params'       => ['dungeon_route_id' => $dungeonRoute->id, 'title' => $dungeonRoute->title],
            'created_by'   => null,
            'dedupe_key'   => $dedupeKey,
            'delivered_at' => $delivered ? $createdAt : null,
        ]);

        NotificationMessage::query()->whereKey($notificationMessage->id)->toBase()->update(['created_at' => $createdAt->toDateTimeString()]);

        return $notificationMessage;
    }

    /**
     * @return EloquentCollection<int, NotificationMessage>
     */
    private function getMessagesForRoute(DungeonRoute $dungeonRoute): EloquentCollection
    {
        return NotificationMessage::query()
            ->where('type', NotificationType::FavoriteRouteChanged)
            ->where('params->dungeon_route_id', $dungeonRoute->id)
            ->get();
    }

    /**
     * @return array<int, int>
     */
    private function getRecipientIds(NotificationMessage $notificationMessage): array
    {
        return UserNotification::query()
            ->where('notification_message_id', $notificationMessage->id)
            ->pluck('user_id')
            ->map(static fn($userId): int => (int)$userId)
            ->all();
    }

    private function cleanUp(): void
    {
        Carbon::setTestNow();

        NotificationMessage::query()
            ->where('id', '>', $this->lastNotificationMessageIdBefore)
            ->where('type', NotificationType::FavoriteRouteChanged)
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
            UserNotification::query()->where('user_id', $user->id)->delete();
            Feature::for($user)->forget(Notifications::class);
            $user->delete();
        }
    }
}
