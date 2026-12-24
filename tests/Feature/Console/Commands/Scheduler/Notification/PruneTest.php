<?php

namespace Tests\Feature\Console\Commands\Scheduler\Notification;

use App\Models\Notification\GlobalNotificationRead;
use App\Models\Notification\NotificationMessage;
use App\Models\Notification\UserNotification;
use App\Models\Telemetry\TelemetryMetric;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('Notification')]
#[Group(Tier::FULL)]
final class PruneTest extends PublicTestCase
{
    private const string SIGNATURE = 'notifications:prune';

    /** @var array<int, int> */
    private array $notificationMessageIds = [];

    /** @var array<int, int> */
    private array $userNotificationIds = [];

    /** @var array<int, int> */
    private array $globalNotificationReadIds = [];

    private int $telemetryMetricMaxIdBefore;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->telemetryMetricMaxIdBefore = (int)TelemetryMetric::query()->max('id');
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            UserNotification::query()->whereIn('id', $this->userNotificationIds)->delete();
            GlobalNotificationRead::query()->whereIn('id', $this->globalNotificationReadIds)->delete();
            NotificationMessage::query()->whereIn('id', $this->notificationMessageIds)->delete();

            // Every run records its own duration through trackTime()
            TelemetryMetric::query()
                ->where('id', '>', $this->telemetryMetricMaxIdBefore)
                ->where('measurement', TelemetryMetric::MEASUREMENT_SCHEDULER)
                ->where('name', self::SIGNATURE)
                ->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function handle_givenDeliveriesReadOnBothSidesOfTheReadRetention_deletesOnlyTheOlderOne(): void
    {
        // Arrange
        $readLongAgo  = $this->createDelivery($this->createMessage(), Carbon::now()->subDays(100), Carbon::now()->subDays(91));
        $readRecently = $this->createDelivery($this->createMessage(), Carbon::now()->subDays(100), Carbon::now()->subDays(89));

        // Act
        $this->artisan(self::SIGNATURE)->assertSuccessful();

        // Assert
        $this->assertFalse(UserNotification::query()->whereKey($readLongAgo->id)->exists());
        $this->assertTrue(UserNotification::query()->whereKey($readRecently->id)->exists());
    }

    #[Test]
    public function handle_givenUnreadDeliveriesOnBothSidesOfTheUnreadRetention_deletesOnlyTheOlderOne(): void
    {
        // Arrange
        $unreadLongAgo  = $this->createDelivery($this->createMessage(), Carbon::now()->subDays(366), null);
        $unreadRecently = $this->createDelivery($this->createMessage(), Carbon::now()->subDays(364), null);
        $readRecently   = $this->createDelivery($this->createMessage(), Carbon::now()->subDays(366), Carbon::now()->subDays(10));

        // Act
        $this->artisan(self::SIGNATURE)->assertSuccessful();

        // Assert
        $this->assertFalse(UserNotification::query()->whereKey($unreadLongAgo->id)->exists());
        $this->assertTrue(UserNotification::query()->whereKey($unreadRecently->id)->exists());
        $this->assertTrue(UserNotification::query()->whereKey($readRecently->id)->exists());
    }

    #[Test]
    public function handle_givenAnOldUnreadDeliveryReadBetweenSelectAndDelete_keepsIt(): void
    {
        // Arrange
        $readDuringPrune = $this->createDelivery($this->createMessage(), Carbon::now()->subDays(366), null);
        $untouched       = $this->createDelivery($this->createMessage(), Carbon::now()->subDays(366), null);

        $listening = true;
        DB::listen(static function (QueryExecuted $query) use ($readDuringPrune, &$listening): void {
            if (!$listening
                || !str_starts_with($query->sql, 'select')
                || !str_contains($query->sql, 'from `user_notifications` where `read_at` is null and `created_at` <')) {
                return;
            }

            // Once only: the update below fires this listener again
            $listening = false;
            UserNotification::query()->whereKey($readDuringPrune->id)->update(['read_at' => Carbon::now()]);
        });

        try {
            // Act
            $this->artisan(self::SIGNATURE)->assertSuccessful();
        } finally {
            $listening = false;
        }

        // Assert
        $this->assertTrue(UserNotification::query()->whereKey($readDuringPrune->id)->exists());
        $this->assertFalse(UserNotification::query()->whereKey($untouched->id)->exists());
    }

    #[Test]
    public function handle_givenMessagesExpiringOnBothSidesOfNow_deletesOnlyTheExpiredOne(): void
    {
        // Arrange
        $expired      = $this->createMessage(Carbon::now()->subDay());
        $expiresLater = $this->createMessage(Carbon::now()->addDay());
        $neverExpires = $this->createMessage();

        // Act
        $this->artisan(self::SIGNATURE)->assertSuccessful();

        // Assert
        $this->assertFalse(NotificationMessage::query()->whereKey($expired->id)->exists());
        $this->assertTrue(NotificationMessage::query()->whereKey($expiresLater->id)->exists());
        $this->assertTrue(NotificationMessage::query()->whereKey($neverExpires->id)->exists());
    }

    #[Test]
    public function handle_givenExpiredMessagesWithDeliveriesAndReadMarkers_deletesThemInTheSameRun(): void
    {
        // Arrange
        $expiredTargeted   = $this->createMessage(Carbon::now()->subDay());
        $expiredDelivery   = $this->createDelivery($expiredTargeted, Carbon::now()->subDays(2), null);
        $expiredGlobal     = $this->createMessage(Carbon::now()->subDay(), true);
        $expiredReadMarker = $this->createGlobalRead($expiredGlobal);
        $liveTargeted      = $this->createMessage(Carbon::now()->addDay());
        $liveDelivery      = $this->createDelivery($liveTargeted, Carbon::now()->subDays(2), null);
        $liveGlobal        = $this->createMessage(Carbon::now()->addDay(), true);
        $liveReadMarker    = $this->createGlobalRead($liveGlobal);

        // Act
        $this->artisan(self::SIGNATURE)->assertSuccessful();

        // Assert
        $this->assertFalse(UserNotification::query()->whereKey($expiredDelivery->id)->exists());
        $this->assertFalse(GlobalNotificationRead::query()->whereKey($expiredReadMarker->id)->exists());
        $this->assertTrue(UserNotification::query()->whereKey($liveDelivery->id)->exists());
        $this->assertTrue(GlobalNotificationRead::query()->whereKey($liveReadMarker->id)->exists());
    }

    #[Test]
    public function handle_givenDeliveriesAndReadMarkersOfADeletedMessage_deletesThem(): void
    {
        // Arrange
        $retractedTargeted = $this->createMessage();
        $orphanedDelivery  = $this->createDelivery($retractedTargeted, Carbon::now()->subMinute(), null);
        $retractedGlobal   = $this->createMessage(null, true);
        $orphanedMarker    = $this->createGlobalRead($retractedGlobal);
        NotificationMessage::query()->whereIn('id', [$retractedTargeted->id, $retractedGlobal->id])->delete();

        $liveDelivery   = $this->createDelivery($this->createMessage(), Carbon::now()->subMinute(), null);
        $liveReadMarker = $this->createGlobalRead($this->createMessage(null, true));

        // Act
        $this->artisan(self::SIGNATURE)->assertSuccessful();

        // Assert
        $this->assertFalse(UserNotification::query()->whereKey($orphanedDelivery->id)->exists());
        $this->assertFalse(GlobalNotificationRead::query()->whereKey($orphanedMarker->id)->exists());
        $this->assertTrue(UserNotification::query()->whereKey($liveDelivery->id)->exists());
        $this->assertTrue(GlobalNotificationRead::query()->whereKey($liveReadMarker->id)->exists());
    }

    #[Test]
    public function handle_givenASecondRun_deletesNothing(): void
    {
        // Arrange
        $expiredGlobal = $this->createMessage(Carbon::now()->subDay(), true);
        $this->createGlobalRead($expiredGlobal);
        $this->createDelivery($this->createMessage(Carbon::now()->subDay()), Carbon::now()->subDays(2), null);
        $this->createDelivery($this->createMessage(), Carbon::now()->subDays(100), Carbon::now()->subDays(91));
        $this->createDelivery($this->createMessage(), Carbon::now()->subDays(366), null);
        $survivor = $this->createDelivery($this->createMessage(), Carbon::now()->subDays(10), null);

        $this->artisan(self::SIGNATURE)->assertSuccessful();

        // Act
        $secondRun = $this->artisan(self::SIGNATURE);

        // Assert
        $secondRun
            ->expectsOutputToContain('Pruned 0 expired notification messages, 0 orphaned deliveries, 0 orphaned global read markers, 0 deliveries read more than 90 days ago and 0 unread deliveries older than 365 days.')
            ->assertSuccessful();
        $secondRun->run();
        $this->assertTrue(UserNotification::query()->whereKey($survivor->id)->exists());
    }

    private function createMessage(?Carbon $expiresAt = null, bool $global = false): NotificationMessage
    {
        $factory = NotificationMessage::factory()->expiresAt($expiresAt);
        if ($global) {
            $factory = $factory->globalAudience();
        }

        $notificationMessage = $factory->create();

        $this->notificationMessageIds[] = $notificationMessage->id;

        return $notificationMessage;
    }

    private function createDelivery(NotificationMessage $notificationMessage, Carbon $createdAt, ?Carbon $readAt): UserNotification
    {
        $userNotification = UserNotification::factory()
            ->forMessage($notificationMessage)
            ->createdAt($createdAt)
            ->readAt($readAt)
            ->create();

        $this->userNotificationIds[] = $userNotification->id;

        return $userNotification;
    }

    private function createGlobalRead(NotificationMessage $notificationMessage): GlobalNotificationRead
    {
        $globalNotificationRead = GlobalNotificationRead::factory()
            ->forMessage($notificationMessage)
            ->create();

        $this->globalNotificationReadIds[] = $globalNotificationRead->id;

        return $globalNotificationRead;
    }
}
