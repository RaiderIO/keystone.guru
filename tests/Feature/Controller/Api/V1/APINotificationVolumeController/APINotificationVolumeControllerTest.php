<?php

namespace Tests\Feature\Controller\Api\V1\APINotificationVolumeController;

use App\Models\GameVersion\GameVersion;
use App\Models\Laratrust\Role;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\GlobalNotificationRead;
use App\Models\Notification\NotificationMessage;
use App\Models\Notification\UserNotification;
use App\Models\User;
use App\Service\User\ApiTokenScope;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Teapot\StatusCode;
use Tests\Feature\Traits\UsesPassportKeys;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Fixtures sit in March 2010, long before any notification the seeded test database can hold, with the
 * requested range being the 10th and 11th and a decoy just outside it on either side.
 */
#[Group('Controller')]
#[Group('API')]
#[Group('Notification')]
#[Group('APINotificationVolume')]
#[Group(Tier::FULL)]
final class APINotificationVolumeControllerTest extends PublicTestCase
{
    use UsesPassportKeys;

    private const string FIRST_DAY = '2010-03-10';

    private const string LAST_DAY = '2010-03-11';

    /** @var array<int, User> */
    private array $createdUsers = [];

    /** @var array<int, int> */
    private array $createdMessageIds = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->usePassportKeys();
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            UserNotification::query()->whereIn('notification_message_id', $this->createdMessageIds)->delete();
            GlobalNotificationRead::query()->whereIn('notification_message_id', $this->createdMessageIds)->delete();
            NotificationMessage::query()->whereIn('id', $this->createdMessageIds)->delete();
            foreach ($this->createdUsers as $user) {
                Passport::token()->newQuery()->where('user_id', $user->id)->delete();
                $user->syncRoles([]);
                $user->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function volume_givenTargetedMessages_returnsTheirMessagesDeliveriesAndReadsPerDayAndType(): void
    {
        // Arrange
        $headers                  = $this->bearerOf();
        [$first, $second, $third] = $this->createRecipients();
        $this->createTargeted(NotificationType::AdminCustom, '2010-03-10 23:59:59', [$first, $second, $third], 2);
        $this->createTargeted(NotificationType::AdminCustom, '2010-03-10 08:00:00', [$first], 0);
        $this->createTargeted(NotificationType::MajorRelease, '2010-03-11 00:00:00', [$first], 1);
        $this->createTargeted(NotificationType::AdminCustom, '2010-03-09 23:59:59', [$first, $second], 1);
        $this->createTargeted(NotificationType::AdminCustom, '2010-03-12 00:00:00', [$first, $second], 1);

        // Act
        $response = $this->getVolume(['from' => self::FIRST_DAY, 'to' => self::LAST_DAY], $headers);

        // Assert
        $response->assertOk();
        $response->assertExactJson(['data' => [
            'from' => self::FIRST_DAY,
            'to'   => self::LAST_DAY,
            'type' => null,
            'days' => [
                $this->figures(self::FIRST_DAY, NotificationType::AdminCustom, targetedMessages: 2, targetedDeliveries: 4, reads: 2),
                $this->figures(self::LAST_DAY, NotificationType::MajorRelease, targetedMessages: 1, targetedDeliveries: 1, reads: 1),
            ],
            'totals'  => $this->figures(null, null, targetedMessages: 3, targetedDeliveries: 5, reads: 3),
            'max_day' => $this->figures(self::FIRST_DAY, null, targetedMessages: 2, targetedDeliveries: 4, reads: 2),
        ]]);
    }

    #[Test]
    public function volume_givenGlobalMessages_returnsTheirAudienceAndReadMarkersPerDayAndType(): void
    {
        // Arrange
        $headers          = $this->bearerOf();
        [$first, $second] = $this->createRecipients();
        $userCount        = User::query()->count();
        $global           = $this->createGlobal(NotificationType::AdminCustom, '2010-03-11 12:00:00');
        $this->createGlobalRead($global, $first, true);
        $this->createGlobalRead($global, $second, false);
        $outside = $this->createGlobal(NotificationType::AdminCustom, '2010-03-12 00:00:00');
        $this->createGlobalRead($outside, $first, true);
        $this->createGlobal(NotificationType::AdminCustom, '2010-03-09 23:59:59');

        // Act
        $response = $this->getVolume(['from' => self::FIRST_DAY, 'to' => self::LAST_DAY], $headers);

        // Assert
        $response->assertOk();
        $expected = $this->figures(self::LAST_DAY, NotificationType::AdminCustom, globalMessages: 1, globalAudience: $userCount, reads: 1);
        $this->assertSame([$expected], $response->json('data.days'));
        $this->assertSame($userCount, $response->json('data.totals.email_upper_bound'));
    }

    #[Test]
    public function volume_givenTargetedAndGlobalOnTheSameDayAndType_returnsOneRowWithBoth(): void
    {
        // Arrange
        $headers          = $this->bearerOf();
        [$first, $second] = $this->createRecipients();
        $userCount        = User::query()->count();
        $this->createTargeted(NotificationType::AdminCustom, '2010-03-10 10:00:00', [$first, $second], 1);
        $global = $this->createGlobal(NotificationType::AdminCustom, '2010-03-10 11:00:00');
        $this->createGlobalRead($global, $first, true);

        // Act
        $response = $this->getVolume(['from' => self::FIRST_DAY, 'to' => self::LAST_DAY], $headers);

        // Assert
        $response->assertOk();
        $expected = $this->figures(
            self::FIRST_DAY,
            NotificationType::AdminCustom,
            targetedMessages: 1,
            targetedDeliveries: 2,
            globalMessages: 1,
            globalAudience: $userCount,
            reads: 2,
        );
        $this->assertSame([$expected], $response->json('data.days'));
    }

    #[Test]
    public function volume_givenGlobalScopedToOneGameVersion_countsOnlyThatVersionsUsers(): void
    {
        // Arrange - a user in each of two versions, so a count ignoring the scope cannot come out the same
        $headers                            = $this->bearerOf();
        [$scopedVersionId, $otherVersionId] = GameVersion::query()->orderBy('id')->limit(2)->pluck('id')->all();
        $this->createUser(['game_version_id' => $scopedVersionId]);
        $this->createUser(['game_version_id' => $otherVersionId]);
        $scopedUserCount = User::query()->where('game_version_id', $scopedVersionId)->count();
        $this->assertNotSame(User::query()->count(), $scopedUserCount);
        $this->createGlobal(NotificationType::MajorRelease, '2010-03-10 12:00:00', $scopedVersionId);

        // Act
        $response = $this->getVolume(['from' => self::FIRST_DAY, 'to' => self::LAST_DAY], $headers);

        // Assert
        $response->assertOk();
        $this->assertSame($scopedUserCount, $response->json('data.days.0.global_audience'));
        $this->assertSame($scopedUserCount, $response->json('data.days.0.email_upper_bound'));
    }

    #[Test]
    public function volume_givenSeveralDays_returnsTheBusiestDayOverAllTypesAsMaxDay(): void
    {
        // Arrange - the last day has the busiest single type, the first day the most mail over both types
        $headers    = $this->bearerOf();
        $recipients = $this->createRecipients();
        $this->createTargeted(NotificationType::AdminCustom, '2010-03-10 10:00:00', array_slice($recipients, 0, 2), 0);
        $this->createTargeted(NotificationType::MajorRelease, '2010-03-10 11:00:00', array_slice($recipients, 0, 2), 0);
        $this->createTargeted(NotificationType::AdminCustom, '2010-03-11 10:00:00', $recipients, 0);

        // Act
        $response = $this->getVolume(['from' => self::FIRST_DAY, 'to' => self::LAST_DAY], $headers);

        // Assert
        $response->assertOk();
        $this->assertSame(
            $this->figures(self::FIRST_DAY, null, targetedMessages: 2, targetedDeliveries: 4),
            $response->json('data.max_day'),
        );
    }

    #[Test]
    public function volume_givenType_returnsOnlyThatTypesVolume(): void
    {
        // Arrange
        $headers          = $this->bearerOf();
        [$first, $second] = $this->createRecipients();
        $this->createTargeted(NotificationType::AdminCustom, '2010-03-10 10:00:00', [$first, $second], 0);
        $this->createTargeted(NotificationType::MajorRelease, '2010-03-10 11:00:00', [$first], 0);
        $this->createGlobal(NotificationType::AdminCustom, '2010-03-10 12:00:00');

        // Act
        $response = $this->getVolume(['from' => self::FIRST_DAY, 'to' => self::LAST_DAY, 'type' => NotificationType::MajorRelease->value], $headers);

        // Assert
        $response->assertOk();
        $expected = $this->figures(self::FIRST_DAY, NotificationType::MajorRelease, targetedMessages: 1, targetedDeliveries: 1);
        $this->assertSame(NotificationType::MajorRelease->value, $response->json('data.type'));
        $this->assertSame([$expected], $response->json('data.days'));
        $this->assertSame(1, $response->json('data.totals.email_upper_bound'));
    }

    #[Test]
    public function volume_givenNoDates_returnsTheLastThirtyDays(): void
    {
        // Arrange
        $headers = $this->bearerOf();

        // Act
        $response = $this->getVolume([], $headers);

        // Assert
        $response->assertOk();
        $this->assertSame(Carbon::today()->subDays(29)->toDateString(), $response->json('data.from'));
        $this->assertSame(Carbon::today()->toDateString(), $response->json('data.to'));
    }

    #[Test]
    public function volume_givenFromAfterTo_returnsUnprocessable(): void
    {
        // Arrange
        $headers = $this->bearerOf();

        // Act
        $response = $this->getVolume(['from' => self::LAST_DAY, 'to' => self::FIRST_DAY], $headers);

        // Assert
        $response->assertUnprocessable();
        $this->assertSame([__('validation.custom.notification_volume.from_after_to')], $response->json('data.from'));
    }

    #[Test]
    public function volume_givenRangeOf181Days_returnsUnprocessable(): void
    {
        // Arrange
        $headers = $this->bearerOf();

        // Act
        $response = $this->getVolume(['from' => '2010-01-01', 'to' => '2010-06-30'], $headers);

        // Assert - 2010-01-01 to 2010-06-30 covers 181 days, one more than the next test
        $response->assertUnprocessable();
        $this->assertSame([__('validation.custom.notification_volume.range_too_long', ['max' => 180])], $response->json('data.to'));
    }

    #[Test]
    public function volume_givenRangeOf180Days_returnsOk(): void
    {
        // Arrange
        $headers = $this->bearerOf();

        // Act
        $response = $this->getVolume(['from' => '2010-01-01', 'to' => '2010-06-29'], $headers);

        // Assert
        $response->assertOk();
    }

    #[Test]
    public function volume_givenNoCredentials_returnsForbidden(): void
    {
        // Act
        $response = $this->getJson(route('api.v1.notifications.volume'));

        // Assert
        $response->assertForbidden();
    }

    #[Test]
    public function volume_givenRegularUser_returnsForbidden(): void
    {
        // Act - the same request passes for an admin and an AI agent below, so only the role can refuse this
        $response = $this->getVolume([], $this->bearerOf(Role::ROLE_USER));

        // Assert
        $response->assertForbidden();
    }

    #[Test]
    public function volume_givenAiAgent_returnsOk(): void
    {
        // Act
        $response = $this->getVolume([], $this->bearerOf(Role::ROLE_AI_AGENT));

        // Assert
        $response->assertOk();
    }

    #[Test]
    public function volume_givenAdminTokenWithoutTheAdminScope_returnsForbidden(): void
    {
        // Act - an admin passes the role gate, so only the missing scope can refuse this
        $response = $this->getVolume([], $this->bearerOf(Role::ROLE_ADMIN, [ApiTokenScope::RoutesRead->value]));

        // Assert
        $response->assertStatus(StatusCode::FORBIDDEN);
        $response->assertJsonFragment(['error' => __('exceptions.handler.missing_scope', ['scopes' => ApiTokenScope::Admin->value])]);
    }

    /**
     * @param  array<string, string>  $query
     * @param  array<string, string>  $headers
     * @return TestResponse<Response>
     */
    private function getVolume(array $query, array $headers): TestResponse
    {
        return $this->getJson(route('api.v1.notifications.volume', $query), $headers);
    }

    /**
     * Creates the caller, so arrange it before counting users.
     *
     * @param  array<int, string>    $scopes
     * @return array<string, string>
     */
    private function bearerOf(string $roleName = Role::ROLE_ADMIN, array $scopes = [ApiTokenScope::Admin->value]): array
    {
        $user = $this->createUser();
        $user->addRole(Role::query()->where('name', $roleName)->firstOrFail());

        $token = $roleName === Role::ROLE_USER
            ? $this->createTokenAsFormerAdmin($user, $scopes)
            : $user->createToken('test', $scopes)->accessToken;

        return ['Authorization' => sprintf('Bearer %s', $token)];
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createUser(array $attributes = []): User
    {
        $user                 = User::factory()->create($attributes);
        $this->createdUsers[] = $user;

        return $user;
    }

    /**
     * @return array<int, User>
     */
    private function createRecipients(): array
    {
        return [$this->createUser(), $this->createUser(), $this->createUser()];
    }

    /**
     * @param array<int, User> $recipients
     */
    private function createTargeted(NotificationType $type, string $createdAt, array $recipients, int $readCount): NotificationMessage
    {
        $message                   = NotificationMessage::factory()->create(['type' => $type, 'created_at' => $createdAt]);
        $this->createdMessageIds[] = $message->id;

        foreach (array_values($recipients) as $index => $recipient) {
            UserNotification::factory()
                ->forMessage($message)
                ->readAt($index < $readCount ? Carbon::parse($createdAt)->addHour() : null)
                ->createdAt(Carbon::parse($createdAt))
                ->create(['user_id' => $recipient->id]);
        }

        return $message;
    }

    private function createGlobal(NotificationType $type, string $createdAt, ?int $gameVersionId = null): NotificationMessage
    {
        $message = NotificationMessage::factory()->globalAudience()->create([
            'type'            => $type,
            'created_at'      => $createdAt,
            'game_version_id' => $gameVersionId,
        ]);
        $this->createdMessageIds[] = $message->id;

        return $message;
    }

    private function createGlobalRead(NotificationMessage $message, User $user, bool $read): void
    {
        GlobalNotificationRead::factory()->forMessage($message)->create([
            'user_id' => $user->id,
            'read_at' => $read ? Carbon::parse('2010-03-13 00:00:00') : null,
        ]);
    }

    /**
     * @return array<string, int|string>
     */
    private function figures(
        ?string           $date,
        ?NotificationType $type,
        int               $targetedMessages = 0,
        int               $targetedDeliveries = 0,
        int               $globalMessages = 0,
        int               $globalAudience = 0,
        int               $reads = 0,
    ): array {
        return [
            ...($date === null ? [] : ['date' => $date]),
            ...($type === null ? [] : ['type' => $type->value]),
            'targeted_messages'   => $targetedMessages,
            'targeted_deliveries' => $targetedDeliveries,
            'global_messages'     => $globalMessages,
            'global_audience'     => $globalAudience,
            'reads'               => $reads,
            'email_upper_bound'   => $targetedDeliveries + $globalAudience,
        ];
    }
}
