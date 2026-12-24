<?php

namespace Tests\Feature\Controller\AdminTools;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameVersion\GameVersion;
use App\Models\Laratrust\Role;
use App\Models\Notification\Enums\NotificationAudience;
use App\Models\Notification\GlobalNotificationRead;
use App\Models\Notification\NotificationMessage;
use App\Models\Notification\UserNotification;
use App\Models\Patreon\PatreonBenefit;
use App\Models\Patreon\PatreonUserLink;
use App\Models\PublishedState;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('AdminTools')]
#[Group('Notification')]
#[Group(Tier::FULL)]
final class AdminToolsNotificationControllerTest extends PublicTestCase
{
    private const int ADMIN_USER_ID     = 1;
    private const int NON_ADMIN_USER_ID = 4;

    #[Test]
    public function index_givenAdmin_returnsOk(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        $notificationMessage = null;

        try {
            $notificationMessage = NotificationMessage::factory()->create([
                'body'       => 'Rendered by test',
                'created_by' => self::ADMIN_USER_ID,
            ]);

            // Act
            $response = $this->get(route('admin.tools.notifications.view'));

            // Assert
            $response->assertOk();
            $response->assertSee('Rendered by test');
            $response->assertSee(route('admin.tools.notifications.store'), false);
        } finally {
            $this->cleanUpMessages();
            self::assertNotNull($notificationMessage);
        }
    }

    #[Test]
    public function index_givenNonAdmin_returnsForbidden(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::NON_ADMIN_USER_ID));

        // Act
        $response = $this->get(route('admin.tools.notifications.view'));

        // Assert
        $response->assertForbidden();
    }

    #[Test]
    public function store_givenNonAdmin_returnsForbidden(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::NON_ADMIN_USER_ID));

        // Act
        $response = $this->post(route('admin.tools.notifications.store'), [
            'body'     => 'Should never be sent',
            'audience' => 'everyone',
        ]);

        // Assert
        try {
            $response->assertForbidden();
            self::assertSame(0, NotificationMessage::query()->where('body', 'Should never be sent')->count());
        } finally {
            NotificationMessage::query()->where('body', 'Should never be sent')->delete();
        }
    }

    /**
     * The hybrid storage in one assertion: a site-wide announcement is one row and no deliveries,
     * however many accounts exist.
     */
    #[Test]
    public function store_givenEveryoneAudience_createsOneGlobalMessageWithoutDeliveries(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));

        try {
            // Act
            $response = $this->post(route('admin.tools.notifications.store'), [
                'body'     => 'A site-wide announcement',
                'audience' => 'everyone',
            ]);

            // Assert
            $response->assertRedirect(route('admin.tools.notifications.view'));
            $notificationMessage = NotificationMessage::query()->where('body', 'A site-wide announcement')->sole();
            self::assertSame(NotificationAudience::Global, $notificationMessage->audience);
            self::assertSame(0, UserNotification::query()->where('notification_message_id', $notificationMessage->id)->count());
        } finally {
            $this->cleanUpMessages();
        }
    }

    #[Test]
    public function store_givenUserNames_createsOneDeliveryPerUser(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        $firstUser  = null;
        $secondUser = null;

        try {
            $firstUser  = $this->createUser();
            $secondUser = $this->createUser();

            // Act
            $response = $this->post(route('admin.tools.notifications.store'), [
                'body'       => 'For two users',
                'audience'   => 'users',
                'user_names' => sprintf('%s, %s', $firstUser->name, $secondUser->name),
            ]);

            // Assert
            $response->assertRedirect(route('admin.tools.notifications.view'));
            $notificationMessage = NotificationMessage::query()->where('body', 'For two users')->sole();
            self::assertSame(NotificationAudience::User, $notificationMessage->audience);
            self::assertSame(2, UserNotification::query()->where('notification_message_id', $notificationMessage->id)->count());
        } finally {
            $this->cleanUpMessages($firstUser, $secondUser);
        }
    }

    #[Test]
    public function store_givenRoleAudience_createsDeliveriesOnlyForThatRole(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        $betaTester = null;
        $plainUser  = null;

        try {
            $betaTester = $this->createUser(Role::ROLE_BETA_TESTER);
            $plainUser  = $this->createUser();

            // Act
            $response = $this->post(route('admin.tools.notifications.store'), [
                'body'     => 'For beta testers',
                'audience' => 'role',
                'role'     => Role::ROLE_BETA_TESTER,
            ]);

            // Assert
            $response->assertRedirect(route('admin.tools.notifications.view'));
            $notificationMessage = NotificationMessage::query()->where('body', 'For beta testers')->sole();
            self::assertSame(1, UserNotification::query()
                ->where('notification_message_id', $notificationMessage->id)
                ->where('user_id', $betaTester->id)
                ->count());
            self::assertSame(0, UserNotification::query()
                ->where('notification_message_id', $notificationMessage->id)
                ->where('user_id', $plainUser->id)
                ->count());
        } finally {
            $this->cleanUpMessages($betaTester, $plainUser);
        }
    }

    #[Test]
    public function store_givenFilterAudienceWithMinimumPublicRoutes_notifiesOnlyMatchingUsers(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        $atMinimum    = null;
        $belowMinimum = null;

        try {
            $atMinimum    = $this->createSodUser();
            $belowMinimum = $this->createSodUser();
            $this->createPublicRoute($atMinimum);
            $this->createPublicRoute($atMinimum);
            $this->createPublicRoute($belowMinimum);

            // Act
            $response = $this->post(route('admin.tools.notifications.store'), [
                'body'                         => 'For prolific SoD authors',
                'audience'                     => 'filter',
                'filter_minimum_public_routes' => 2,
                'filter_game_version_id'       => GameVersion::ALL[GameVersion::GAME_VERSION_SOD],
            ]);

            // Assert
            $response->assertRedirect(route('admin.tools.notifications.view'));
            $notificationMessage = NotificationMessage::query()->where('body', 'For prolific SoD authors')->sole();
            self::assertSame(NotificationAudience::User, $notificationMessage->audience);
            self::assertSame(1, UserNotification::query()
                ->where('notification_message_id', $notificationMessage->id)
                ->where('user_id', $atMinimum->id)
                ->count());
            self::assertSame(0, UserNotification::query()
                ->where('notification_message_id', $notificationMessage->id)
                ->where('user_id', $belowMinimum->id)
                ->count());
        } finally {
            $this->cleanUpMessages($atMinimum, $belowMinimum);
        }
    }

    /**
     * The preview and the send build the same query, so the count an admin is shown is the number of
     * deliveries the send makes - as long as every matched user has notifications on, as these do.
     */
    #[Test]
    public function store_givenFilterAudience_deliversToAsManyUsersAsThePreviewCounted(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        $firstMatch  = null;
        $secondMatch = null;
        $nonMatch    = null;
        $filters     = [
            'filter_patreon_benefit_id' => PatreonBenefit::ALL[PatreonBenefit::AD_FREE_TEAM_MEMBERS],
            'filter_game_version_id'    => GameVersion::ALL[GameVersion::GAME_VERSION_SOD],
        ];

        try {
            $firstMatch      = $this->createSodUser([PatreonBenefit::ALL[PatreonBenefit::AD_FREE_TEAM_MEMBERS]]);
            $secondMatch     = $this->createSodUser([PatreonBenefit::ALL[PatreonBenefit::AD_FREE_TEAM_MEMBERS]]);
            $nonMatch        = $this->createSodUser([PatreonBenefit::ALL[PatreonBenefit::AD_FREE]]);
            $previewResponse = $this->getJson(route('admin.tools.notifications.preview', $filters));
            $previewResponse->assertOk();

            // Act
            $response = $this->post(route('admin.tools.notifications.store'), array_merge([
                'body'     => 'For SoD team patrons',
                'audience' => 'filter',
            ], $filters));

            // Assert
            $response->assertRedirect(route('admin.tools.notifications.view'));
            $notificationMessage = NotificationMessage::query()->where('body', 'For SoD team patrons')->sole();
            $deliveredUserIds    = UserNotification::query()
                ->where('notification_message_id', $notificationMessage->id)
                ->pluck('user_id')
                ->map(static fn($id): int => (int)$id)
                ->all();
            self::assertSame($previewResponse->json('count'), count($deliveredUserIds));
            self::assertContains($firstMatch->id, $deliveredUserIds);
            self::assertContains($secondMatch->id, $deliveredUserIds);
            self::assertNotContains($nonMatch->id, $deliveredUserIds);
        } finally {
            $this->cleanUpMessages($firstMatch, $secondMatch, $nonMatch);
        }
    }

    #[Test]
    public function store_givenFilterAudienceWithoutAnyFilter_returnsValidationErrorAndSendsNothing(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));

        try {
            // Act
            $response = $this->post(route('admin.tools.notifications.store'), [
                'body'     => 'Should not go to everyone',
                'audience' => 'filter',
            ]);

            // Assert
            $response->assertSessionHasErrors('filter');
            self::assertSame(0, NotificationMessage::query()->where('body', 'Should not go to everyone')->count());
        } finally {
            $this->cleanUpMessages();
        }
    }

    #[Test]
    public function preview_givenNonAdmin_returnsForbidden(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::NON_ADMIN_USER_ID));

        // Act
        $response = $this->getJson(route('admin.tools.notifications.preview', ['filter_patrons_only' => 1]));

        // Assert
        $response->assertForbidden();
    }

    #[Test]
    public function preview_givenAdmin_returnsTheMatchedUserCount(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        $match = null;

        try {
            $match         = $this->createSodUser([PatreonBenefit::ALL[PatreonBenefit::AD_FREE_TEAM_MEMBERS]]);
            $expectedCount = User::query()
                ->where('game_version_id', GameVersion::ALL[GameVersion::GAME_VERSION_SOD])
                ->whereHas('patreonUserLink.patreonBenefits', static fn($query) => $query->where('patreon_benefits.id', PatreonBenefit::ALL[PatreonBenefit::AD_FREE_TEAM_MEMBERS]))
                ->count();

            // Act
            $response = $this->getJson(route('admin.tools.notifications.preview', [
                'filter_patreon_benefit_id' => PatreonBenefit::ALL[PatreonBenefit::AD_FREE_TEAM_MEMBERS],
                'filter_game_version_id'    => GameVersion::ALL[GameVersion::GAME_VERSION_SOD],
            ]));

            // Assert
            $response->assertOk();
            self::assertGreaterThanOrEqual(1, $expectedCount);
            $response->assertExactJson(['count' => $expectedCount]);
        } finally {
            $this->cleanUpMessages($match);
        }
    }

    /**
     * @param array<string, mixed> $filters
     */
    #[Test]
    #[DataProvider('invalidFilterProvider')]
    public function preview_givenInvalidFilter_returnsValidationError(array $filters, string $expectedErrorField): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));

        // Act
        $response = $this->getJson(route('admin.tools.notifications.preview', $filters));

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors([$expectedErrorField]);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function invalidFilterProvider(): array
    {
        return [
            'no filter at all'         => [[], 'filter'],
            'zero days'                => [['filter_created_route_days' => 0], 'filter_created_route_days'],
            'more days than a year'    => [['filter_created_route_days' => 366], 'filter_created_route_days'],
            'non numeric days'         => [['filter_created_route_days' => 'abc'], 'filter_created_route_days'],
            'zero public routes'       => [['filter_minimum_public_routes' => 0], 'filter_minimum_public_routes'],
            'too many public routes'   => [['filter_minimum_public_routes' => 1001], 'filter_minimum_public_routes'],
            'unknown patreon benefit'  => [['filter_patreon_benefit_id' => 999999], 'filter_patreon_benefit_id'],
            'unknown game version'     => [['filter_game_version_id' => 999999], 'filter_game_version_id'],
            'non boolean patrons only' => [['filter_patrons_only' => 'maybe'], 'filter_patrons_only'],
        ];
    }

    #[Test]
    public function store_givenUnknownUserName_returnsValidationErrorAndSendsNothing(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));

        try {
            // Act
            $response = $this->post(route('admin.tools.notifications.store'), [
                'body'       => 'Never sent',
                'audience'   => 'users',
                'user_names' => 'ThisUserDoesNotExistAnywhere',
            ]);

            // Assert
            $response->assertSessionHasErrors(['user_names.0']);
            self::assertSame(0, NotificationMessage::query()->where('body', 'Never sent')->count());
        } finally {
            $this->cleanUpMessages();
        }
    }

    #[Test]
    public function store_givenAbsoluteUrl_returnsValidationErrorAndSendsNothing(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));

        try {
            // Act
            $response = $this->post(route('admin.tools.notifications.store'), [
                'body'     => 'Never sent',
                'audience' => 'everyone',
                'url'      => 'https://evil.example.com',
            ]);

            // Assert
            $response->assertSessionHasErrors(['url']);
            self::assertSame(0, NotificationMessage::query()->where('body', 'Never sent')->count());
        } finally {
            $this->cleanUpMessages();
        }
    }

    #[Test]
    public function store_givenProtocolRelativeUrl_returnsValidationErrorAndSendsNothing(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));

        try {
            // Act - a leading slash, but a browser reads this as an off-site authority
            $response = $this->post(route('admin.tools.notifications.store'), [
                'body'     => 'Never sent',
                'audience' => 'everyone',
                'url'      => '//evil.example.com',
            ]);

            // Assert
            $response->assertSessionHasErrors(['url']);
            self::assertSame(0, NotificationMessage::query()->where('body', 'Never sent')->count());
        } finally {
            $this->cleanUpMessages();
        }
    }

    #[Test]
    public function store_givenBodyWithHtml_storesItAsPlainText(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));

        try {
            // Act
            $this->post(route('admin.tools.notifications.store'), [
                'body'     => 'Hello <script>alert(1)</script>world',
                'audience' => 'everyone',
            ]);

            // Assert
            $notificationMessage = NotificationMessage::query()->orderByDesc('id')->firstOrFail();
            self::assertStringNotContainsString('<script>', (string)$notificationMessage->body);
            self::assertStringContainsString('Hello', (string)$notificationMessage->body);
        } finally {
            $this->cleanUpMessages();
        }
    }

    #[Test]
    public function destroy_givenAdmin_retractsTheNotificationAndItsDeliveries(): void
    {
        // Arrange
        $this->be(User::findOrFail(self::ADMIN_USER_ID));
        $user = null;

        try {
            $user                = $this->createUser();
            $notificationMessage = NotificationMessage::factory()->create(['created_by' => self::ADMIN_USER_ID]);
            UserNotification::query()->create([
                'user_id'                 => $user->id,
                'notification_message_id' => $notificationMessage->id,
            ]);
            $notificationMessageId = $notificationMessage->id;

            // Act
            $response = $this->delete(route('admin.tools.notifications.destroy', ['notificationMessage' => $notificationMessageId]));

            // Assert
            $response->assertRedirect(route('admin.tools.notifications.view'));
            self::assertNull(NotificationMessage::query()->find($notificationMessageId));
            self::assertSame(0, UserNotification::query()->where('notification_message_id', $notificationMessageId)->count());
        } finally {
            $this->cleanUpMessages($user);
        }
    }

    private function createUser(?string $role = Role::ROLE_USER): User
    {
        $user = User::factory()->create();

        if ($role !== null) {
            $user->addRole(Role::query()->where('name', $role)->firstOrFail());
        }

        return $user;
    }

    /**
     * @param array<int, int> $patreonBenefitIds
     */
    private function createSodUser(array $patreonBenefitIds = []): User
    {
        $user = $this->createUser();
        $user->update(['game_version_id' => GameVersion::ALL[GameVersion::GAME_VERSION_SOD]]);

        if ($patreonBenefitIds !== []) {
            PatreonUserLink::factory()->create(['user_id' => $user->id, 'email' => $user->email])
                ->patreonBenefits()
                ->attach($patreonBenefitIds);
        }

        return $user;
    }

    private function createPublicRoute(User $author): DungeonRoute
    {
        return DungeonRoute::factory()->create([
            'author_id'          => $author->id,
            'expires_at'         => null,
            'demo'               => false,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
        ]);
    }

    private function cleanUpMessages(?User ...$users): void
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
