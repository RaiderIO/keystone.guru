<?php

namespace Tests\Feature\Service\Notification\AdFreeGiveaway;

use App\Console\Commands\Scheduler\Patreon\RefreshMembershipStatus;
use App\Models\Laratrust\Role;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Models\Notification\UserNotification;
use App\Models\Patreon\PatreonAdFreeGiveaway;
use App\Models\Patreon\PatreonBenefit;
use App\Models\Patreon\PatreonSyncRun;
use App\Models\Patreon\PatreonUserLink;
use App\Models\Telemetry\TelemetryMetric;
use App\Models\User;
use App\Repositories\Database\Patreon\PatreonAdFreeGiveawayRepository;
use App\Repositories\Interfaces\Patreon\PatreonAdFreeGiveawayRepositoryInterface;
use App\Repositories\Interfaces\Patreon\PatreonManualGrantRepositoryInterface;
use App\Service\Notification\AdFreeGiveaway\AdFreeGiveawayNotificationServiceInterface;
use App\Service\Notification\NotificationServiceInterface;
use App\Service\Patreon\Dtos\PatreonCampaignMembers;
use App\Service\Patreon\Logging\PatreonServiceLoggingInterface;
use App\Service\Patreon\PatreonApiServiceInterface;
use App\Service\Patreon\PatreonService;
use App\Service\Patreon\PatreonServiceInterface;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Override;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Fixtures\Traits\GrantsPatreonBenefits;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;
use Throwable;

#[Group('Notification')]
#[Group('Patreon')]
#[Group(Tier::FULL)]
final class AdFreeGiveawayNotificationServiceTest extends PublicTestCase
{
    use GrantsPatreonBenefits;

    private const string SCAN_SIGNATURE = 'notification:scanadfreegiveaways';

    private const string TIER_WITH_BENEFIT = '1';

    private const string UNDESCRIBED_TIER = '2';

    private Carbon $start;

    private User $giver;

    private User $otherGiver;

    private User $receiver;

    private int $lastNotificationMessageId;

    private int $lastPatreonSyncRunId;

    private int $lastTelemetryMetricId;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['keystoneguru.notifications.ad_free_giveaway_settle_hours' => 6]);

        $this->lastNotificationMessageId = (int)NotificationMessage::query()->max('id');
        $this->lastPatreonSyncRunId      = (int)PatreonSyncRun::query()->max('id');
        $this->lastTelemetryMetricId     = (int)TelemetryMetric::query()->max('id');

        $this->start      = Carbon::now()->startOfHour();
        $this->giver      = User::factory()->create();
        $this->otherGiver = User::factory()->create();
        $this->receiver   = User::factory()->create();
        $this->grantPatreonBenefit($this->giver, PatreonBenefit::AD_FREE_TEAM_MEMBERS);
        $this->grantPatreonBenefit($this->otherGiver, PatreonBenefit::AD_FREE_TEAM_MEMBERS);
    }

    #[Override]
    protected function tearDown(): void
    {
        try {
            $userIds = [$this->giver->id, $this->otherGiver->id, $this->receiver->id];

            $messageIds = NotificationMessage::query()
                ->where('id', '>', $this->lastNotificationMessageId)
                ->where('type', NotificationType::AdFreeGiveawayChanged)
                ->pluck('id');
            UserNotification::query()->whereIn('notification_message_id', $messageIds)->delete();
            NotificationMessage::query()->whereKey($messageIds)->delete();

            PatreonSyncRun::query()->where('id', '>', $this->lastPatreonSyncRunId)->delete();
            TelemetryMetric::query()
                ->where('id', '>', $this->lastTelemetryMetricId)
                ->where('measurement', TelemetryMetric::MEASUREMENT_SCHEDULER)
                ->whereIn('name', [self::SCAN_SIGNATURE, 'patreon:refreshmembers'])
                ->delete();

            PatreonAdFreeGiveaway::query()->whereIn('receiver_user_id', $userIds)->delete();
            PatreonUserLink::query()->whereIn('user_id', $userIds)->get()->each->delete();
            foreach ($userIds as $userId) {
                User::query()->find($userId)?->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function notifyChanges_givenGiverWhoLostTheBenefit_notifiesTheReceiverOnceAfterTheSettlePeriod(): void
    {
        // Arrange
        $this->giveAdFree($this->giver);
        $this->scanHours(0, 1);
        $this->loseBenefit($this->giver);

        // Act
        $this->scanHours(2, 7);
        $beforeTheSettlePeriod = $this->getNotifiedStates();
        $this->scanHours(8, 24);

        // Assert
        $this->assertSame([], $beforeTheSettlePeriod);
        $this->assertSame([false], $this->getNotifiedStates());
    }

    #[Test]
    public function notifyChanges_givenPausedGiveaway_storesNeitherTheGiverNorTheReason(): void
    {
        // Arrange
        $this->giveAdFree($this->giver);
        $this->loseBenefit($this->giver);

        // Act
        $this->scanHours(0, 6);

        // Assert
        $message = $this->getMessages()->sole();
        $this->assertSame(['active' => false], $message->params);
        $this->assertNull($message->created_by);
        $this->assertStringEndsWith('#patreon', (string)$message->url);
    }

    #[Test]
    public function notifyChanges_givenGiverWhoReturns_notifiesThatTheGiveawayIsActiveAgainOnce(): void
    {
        // Arrange
        $this->giveAdFree($this->giver);
        $this->loseBenefit($this->giver);
        $this->scanHours(0, 6);
        $this->grantPatreonBenefit($this->giver, PatreonBenefit::AD_FREE_TEAM_MEMBERS);

        // Act
        $this->scanHours(7, 24);

        // Assert
        $this->assertSame([false, true], $this->getNotifiedStates());
    }

    #[Test]
    public function notifyChanges_givenGiverWhoPausesTwice_notifiesEachPause(): void
    {
        // Arrange
        $this->giveAdFree($this->giver);
        $this->loseBenefit($this->giver);
        $this->scanHours(0, 6);
        $this->grantPatreonBenefit($this->giver, PatreonBenefit::AD_FREE_TEAM_MEMBERS);
        $this->scanHours(7, 13);
        $this->loseBenefit($this->giver);

        // Act
        $this->scanHours(14, 24);

        // Assert
        $this->assertSame([false, true, false], $this->getNotifiedStates());
    }

    #[Test]
    public function notifyChanges_givenBenefitThatIsBackWithinTheSettlePeriod_startsTheSettlePeriodAnew(): void
    {
        // Arrange
        $this->giveAdFree($this->giver);
        $this->loseBenefit($this->giver);
        $this->scanHours(0, 3);
        $this->grantPatreonBenefit($this->giver, PatreonBenefit::AD_FREE_TEAM_MEMBERS);
        $this->scanHours(4, 4);
        $this->loseBenefit($this->giver);

        // Act
        $this->scanHours(5, 10);
        $afterTheFlicker = $this->getNotifiedStates();
        $this->scanHours(11, 11);

        // Assert
        $this->assertSame([], $afterTheFlicker);
        $this->assertSame([false], $this->getNotifiedStates());
    }

    #[Test]
    public function notifyChanges_givenGiveawayPausedBeforeTheFirstScan_notifiesOnlyWhenItIsActiveAgain(): void
    {
        // Arrange - a row from before the state was recorded
        PatreonAdFreeGiveaway::create(['giver_user_id' => $this->giver->id, 'receiver_user_id' => $this->receiver->id]);
        $this->loseBenefit($this->giver);

        // Act
        $this->scanHours(0, 24);
        $whilePaused = $this->getNotifiedStates();
        $this->grantPatreonBenefit($this->giver, PatreonBenefit::AD_FREE_TEAM_MEMBERS);
        $this->scanHours(25, 31);

        // Assert
        $this->assertSame([], $whilePaused);
        $this->assertSame([true], $this->getNotifiedStates());
    }

    #[Test]
    public function notifyChanges_givenSyncThatSeesNoEntitledTier_notifiesThePause(): void
    {
        // Arrange
        $this->giveAdFree($this->giver);
        $this->scanHours(0, 0);

        // Act
        $this->syncHours(1, 8, null, Command::SUCCESS);

        // Assert
        $this->assertSame([false], $this->getNotifiedStates());
    }

    #[Test]
    public function notifyChanges_givenSyncThatFails_notifiesNobody(): void
    {
        // Arrange - the member's tier is missing from the campaign answer, which says nothing about their benefits
        $this->giveAdFree($this->giver);
        $this->scanHours(0, 0);

        // Act
        $this->syncHours(1, 8, self::UNDESCRIBED_TIER, Command::FAILURE);

        // Assert
        $this->assertSame([], $this->getNotifiedStates());
    }

    #[Test]
    public function notifyChanges_givenRepeatedSyncWithoutAChange_notifiesNobody(): void
    {
        // Arrange
        $this->giveAdFree($this->giver);
        $this->scanHours(0, 0);

        // Act
        $this->syncHours(1, 8, self::TIER_WITH_BENEFIT, Command::SUCCESS);

        // Assert
        $this->assertSame([], $this->getNotifiedStates());
    }

    #[Test]
    public function notifyChanges_givenReceiverWithTheirOwnAdFree_notifiesNobody(): void
    {
        // Arrange
        $this->giveAdFree($this->giver);
        $this->grantPatreonBenefit($this->receiver, PatreonBenefit::AD_FREE);
        $this->loseBenefit($this->giver);

        // Act
        $this->scanHours(0, 12);

        // Assert
        $this->assertSame([], $this->getNotifiedStates());
        $this->assertFalse($this->getGiveaway($this->giver)->settled_active);
    }

    #[Test]
    public function notifyChanges_givenReceiverWithAnotherActiveGiveaway_notifiesNobody(): void
    {
        // Arrange
        $this->giveAdFree($this->giver);
        PatreonAdFreeGiveaway::create(['giver_user_id' => $this->otherGiver->id, 'receiver_user_id' => $this->receiver->id]);
        $this->loseBenefit($this->giver);

        // Act
        $this->scanHours(0, 12);
        $this->grantPatreonBenefit($this->giver, PatreonBenefit::AD_FREE_TEAM_MEMBERS);
        $this->scanHours(13, 24);

        // Assert
        $this->assertSame([], $this->getNotifiedStates());
        $this->assertTrue($this->getGiveaway($this->giver)->settled_active);
    }

    #[Test]
    public function notifyChanges_givenTwoGiveawaysOfOneReceiverThatChangeTogether_notifiesOncePerChange(): void
    {
        // Arrange
        $this->giveAdFree($this->giver);
        PatreonAdFreeGiveaway::create(['giver_user_id' => $this->otherGiver->id, 'receiver_user_id' => $this->receiver->id]);
        $this->scanHours(0, 0);
        $this->loseBenefit($this->giver);
        $this->loseBenefit($this->otherGiver);

        // Act
        $this->scanHours(1, 7);
        $this->grantPatreonBenefit($this->giver, PatreonBenefit::AD_FREE_TEAM_MEMBERS);
        $this->grantPatreonBenefit($this->otherGiver, PatreonBenefit::AD_FREE_TEAM_MEMBERS);
        $this->scanHours(8, 14);

        // Assert
        $this->assertSame([false, true], $this->getNotifiedStates());
    }

    #[Test]
    public function notifyChanges_givenSomebodyElseGaveAdFreeDuringThePause_notifiesNothingAfterThePause(): void
    {
        // Arrange
        $this->giveAdFree($this->giver);
        $this->loseBenefit($this->giver);
        $this->scanHours(0, 6);
        $this->giveAdFree($this->otherGiver);

        // Act
        $this->grantPatreonBenefit($this->giver, PatreonBenefit::AD_FREE_TEAM_MEMBERS);
        $this->scanHours(7, 24);

        // Assert
        $this->assertSame([false], $this->getNotifiedStates());
        $this->assertSame($this->otherGiver->id, PatreonAdFreeGiveaway::query()->where('receiver_user_id', $this->receiver->id)->sole()->giver_user_id);
    }

    #[Test]
    public function notifyChanges_givenGiverWhoRemovedTheGiveaway_notifiesNobody(): void
    {
        // Arrange
        $this->giver->addRole(Role::ROLE_USER);
        $this->giveAdFree($this->giver);
        $this->scanHours(0, 0);

        // Act
        $this->actingAs($this->giver)
            ->deleteJson(sprintf('/ajax/profile/adfree/%s', $this->receiver->public_key), [], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertNoContent();
        $this->loseBenefit($this->giver);
        $this->scanHours(1, 12);

        // Assert
        $this->assertSame([], $this->getNotifiedStates());
    }

    #[Test]
    public function notifyChanges_givenDeletedGiver_notifiesNobody(): void
    {
        // Arrange - a query delete leaves the giveaway behind, as accounts deleted in the past did
        $this->giveAdFree($this->giver);
        $this->scanHours(0, 0);
        User::query()->whereKey($this->giver->id)->delete();

        // Act
        $this->scanHours(1, 12);

        // Assert
        $this->assertTrue($this->getGiveaway($this->giver)->exists);
        $this->assertSame([], $this->getNotifiedStates());
    }

    #[Test]
    public function notifyChanges_givenDeletedReceiver_leavesTheGiveawayAlone(): void
    {
        // Arrange
        $this->giveAdFree($this->giver);
        $this->loseBenefit($this->giver);
        $this->scanHours(0, 0);
        User::query()->whereKey($this->receiver->id)->delete();

        // Act
        $notifiedCount = $this->scanHours(1, 12);

        // Assert
        $this->assertSame(0, $notifiedCount);
        $this->assertCount(0, $this->getMessages());
        $this->assertTrue($this->getGiveaway($this->giver)->settled_active);
    }

    #[Test]
    public function scanCommand_givenGiveawayPausedForTheSettlePeriod_notifiesTheReceiver(): void
    {
        // Arrange
        $this->giveAdFree($this->giver);
        $this->loseBenefit($this->giver);
        $this->getGiveaway($this->giver)->update(['unsettled_since' => Carbon::now()->subHours(7)]);

        // Act
        $this->artisan(self::SCAN_SIGNATURE)->assertSuccessful();

        // Assert
        $this->assertSame([false], $this->getNotifiedStates());
    }

    #[Test]
    public function scanCommand_givenTheSchedule_neverRunsTwiceAtOnce(): void
    {
        // Act
        $event = collect(app(Schedule::class)->events())
            ->sole(static fn(Event $event): bool => str_contains((string)$event->command, self::SCAN_SIGNATURE));

        // Assert
        $this->assertTrue($event->withoutOverlapping);
        $this->assertTrue($event->onOneServer);
    }

    #[Test]
    public function notifyChanges_givenGiveawayThatFails_stillNotifiesTheOtherReceivers(): void
    {
        // Arrange - the failing giveaway is the oldest, so it is compared first
        PatreonAdFreeGiveaway::create([
            'giver_user_id'    => $this->giver->id,
            'receiver_user_id' => $this->otherGiver->id,
            'settled_active'   => true,
        ]);
        $this->giveAdFree($this->giver);
        $this->loseBenefit($this->giver);
        $this->loseBenefit($this->otherGiver);
        $this->scanHours(0, 5);

        $notificationService        = app(NotificationServiceInterface::class);
        $failingNotificationService = $this->createStubPublic(NotificationServiceInterface::class);
        $failingNotificationService->method('notifyUser')->willReturnCallback(
            fn(User $user, NotificationType $type, array $params, ?string $url, ?string $dedupeKey): NotificationMessage => $user->id === $this->otherGiver->id ?
                throw new RuntimeException('Delivery failed') :
                $notificationService->notifyUser($user, $type, $params, $url, $dedupeKey),
        );
        $this->app->instance(NotificationServiceInterface::class, $failingNotificationService);

        // Act
        $failure = $this->catchThrowable(fn() => $this->scanHours(6, 6));

        // Assert
        $this->assertSame([false], $this->getNotifiedStates());
        $this->assertSame('Delivery failed', $failure?->getMessage());
    }

    #[Test]
    public function notifyChanges_givenReceiverDeletedDuringTheRun_doesNotFail(): void
    {
        // Arrange
        $this->giveAdFree($this->giver);
        $this->loseBenefit($this->giver);
        $this->scanHours(0, 5);

        $loadedGiveaways = PatreonAdFreeGiveaway::query()->where('receiver_user_id', $this->receiver->id)->get();
        $repository      = $this->getStubBuilderPublic(PatreonAdFreeGiveawayRepository::class)->onlyMethods(['getWithExistingUsers'])->getStub();
        $repository->method('getWithExistingUsers')->willReturn($loadedGiveaways);
        $this->app->instance(PatreonAdFreeGiveawayRepositoryInterface::class, $repository);
        self::freshModel($this->receiver)->delete();

        // Act
        $failure = $this->catchThrowable(fn() => $this->scanHours(6, 6));

        // Assert
        $this->assertNull($failure);
        $this->assertCount(1, $loadedGiveaways);
        $this->assertCount(0, $this->getMessages());
    }

    #[Test]
    public function notifyChanges_givenTwoGiveawaysOfOneReceiverThatPauseHoursApart_notifiesOnceForTheLastOne(): void
    {
        // Arrange
        $this->giveAdFree($this->giver);
        PatreonAdFreeGiveaway::create(['giver_user_id' => $this->otherGiver->id, 'receiver_user_id' => $this->receiver->id]);
        $this->scanHours(0, 0);
        $this->loseBenefit($this->giver);
        $this->scanHours(1, 3);
        $this->loseBenefit($this->otherGiver);

        // Act
        $this->scanHours(4, 9);
        $afterTheFirstPause = $this->getNotifiedStates();
        $this->scanHours(10, 24);

        // Assert
        $this->assertSame([], $afterTheFirstPause);
        $this->assertSame([false], $this->getNotifiedStates());
    }

    #[Test]
    public function notifyChanges_givenAnotherGiveawayOfADeletedGiver_stillNotifiesThePause(): void
    {
        // Arrange
        $this->giveAdFree($this->giver);
        PatreonAdFreeGiveaway::create(['giver_user_id' => $this->otherGiver->id, 'receiver_user_id' => $this->receiver->id]);
        $this->scanHours(0, 0);
        User::query()->whereKey($this->otherGiver->id)->delete();
        $this->loseBenefit($this->giver);

        // Act
        $this->scanHours(1, 12);

        // Assert
        $this->assertTrue($this->getGiveaway($this->otherGiver)->settled_active);
        $this->assertSame([false], $this->getNotifiedStates());
    }

    private function giveAdFree(User $giver): void
    {
        app(PatreonServiceInterface::class)->grantAdFreeGiveaway(self::freshModel($giver), self::freshModel($this->receiver));
    }

    private function loseBenefit(User $giver): void
    {
        PatreonUserLink::query()->where('user_id', $giver->id)->sole()->delete();
    }

    /**
     * Scans once an hour, from $fromHour up to and including $toHour after the start.
     *
     * @return int The number of giveaways a notification was sent for.
     */
    private function scanHours(int $fromHour, int $toHour): int
    {
        $service       = app(AdFreeGiveawayNotificationServiceInterface::class);
        $notifiedCount = 0;
        for ($hour = $fromHour; $hour <= $toHour; $hour++) {
            $notifiedCount += $service->notifyChanges($this->start->copy()->addHours($hour));
        }

        return $notifiedCount;
    }

    /**
     * Runs the real Patreon sync before every hourly scan, with the giver as the campaign's only member. Only the
     * campaign loaders are replaced.
     */
    private function syncHours(int $fromHour, int $toHour, ?string $entitledTierId, int $expectedExitCode): void
    {
        $patreonUserLink = PatreonUserLink::query()->where('user_id', $this->giver->id)->sole();
        // A manually granted link is left alone by the sync
        PatreonUserLink::query()->whereKey($patreonUserLink->id)->update(['refresh_token' => fake()->sha256()]);

        $patreonService = $this->getStubBuilderPublic(PatreonService::class)
            ->setConstructorArgs([
                $this->createStubPublic(PatreonApiServiceInterface::class),
                app(PatreonManualGrantRepositoryInterface::class),
                $this->createStubPublic(PatreonServiceLoggingInterface::class),
            ])
            ->onlyMethods(['loadCampaignBenefits', 'loadCampaignTiers', 'loadCampaignMembers'])
            ->getStub();
        $patreonService->method('loadCampaignBenefits')->willReturn([
            ['id' => '10', 'type' => 'benefit', 'attributes' => ['title' => PatreonBenefit::AD_FREE_TEAM_MEMBERS]],
        ]);
        $patreonService->method('loadCampaignTiers')->willReturn([
            ['id' => self::TIER_WITH_BENEFIT, 'type' => 'tier', 'relationships' => ['benefits' => ['data' => [['id' => '10']]]]],
        ]);
        $patreonService->method('loadCampaignMembers')->willReturn(new PatreonCampaignMembers([[
            'id'            => 'member-1',
            'type'          => 'member',
            'attributes'    => ['email' => $patreonUserLink->email],
            'relationships' => ['currently_entitled_tiers' => ['data' => $entitledTierId === null ? [] : [['id' => $entitledTierId, 'type' => 'tier']]]],
        ]], 1, 1, truncated: false));
        $this->app->instance(PatreonServiceInterface::class, $patreonService);

        for ($hour = $fromHour; $hour <= $toHour; $hour++) {
            $this->artisan(RefreshMembershipStatus::class)->assertExitCode($expectedExitCode);
            $this->scanHours($hour, $hour);
        }
    }

    private function catchThrowable(Closure $callback): ?Throwable
    {
        try {
            $callback();
        } catch (Throwable $throwable) {
            return $throwable;
        }

        return null;
    }

    private function getGiveaway(User $giver): PatreonAdFreeGiveaway
    {
        return PatreonAdFreeGiveaway::query()
            ->where('giver_user_id', $giver->id)
            ->where('receiver_user_id', $this->receiver->id)
            ->sole();
    }

    /**
     * @return EloquentCollection<int, NotificationMessage>
     */
    private function getMessages(): EloquentCollection
    {
        return NotificationMessage::query()
            ->where('id', '>', $this->lastNotificationMessageId)
            ->where('type', NotificationType::AdFreeGiveawayChanged)
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array<int, bool> Whether each notification the receiver got said the giveaway is active, oldest first.
     */
    private function getNotifiedStates(): array
    {
        return UserNotification::query()
            ->where('user_id', $this->receiver->id)
            ->whereIn('notification_message_id', $this->getMessages()->modelKeys())
            ->orderBy('id')
            ->with('notificationMessage')
            ->get()
            ->map(static fn(UserNotification $userNotification): bool => (bool)($userNotification->notificationMessage->params['active'] ?? null))
            ->all();
    }
}
