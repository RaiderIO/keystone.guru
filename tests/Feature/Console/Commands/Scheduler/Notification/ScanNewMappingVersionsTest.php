<?php

namespace Tests\Feature\Console\Commands\Scheduler\Notification;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Expansion;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Models\Notification\Enums\NotificationAudience;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\GlobalNotificationRead;
use App\Models\Notification\NotificationMessage;
use App\Models\Notification\NotificationScanState;
use App\Models\Notification\UserNotification;
use App\Models\User;
use App\Service\Notification\MappingVersion\MappingVersionNotificationScanService;
use App\Service\Notification\MappingVersion\MappingVersionNotificationScanServiceInterface;
use App\Service\Notification\NotificationServiceInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;

#[Group('Notification')]
final class ScanNewMappingVersionsTest extends PublicTestCase
{
    use CreatesDungeon;

    private const string COMMAND = 'notification:scannewmappingversions';

    private int $lastNotificationMessageIdBefore;

    /** @var array<string, mixed> */
    private array $originalScanState;

    /** @var array<int, DungeonRoute> */
    private array $dungeonRoutes = [];

    /** @var array<int, User> */
    private array $users = [];

    /** @var array<int, Dungeon> */
    private array $createdDungeonsForTest = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->lastNotificationMessageIdBefore = (int)NotificationMessage::query()->max('id');

        $scanState               = NotificationScanState::query()->firstOrCreate(['key' => MappingVersionNotificationScanService::SCAN_STATE_KEY]);
        $this->originalScanState = $scanState->only(['last_seen_id', 'observed_max_id', 'observed_at', 'last_run_at']);

        Carbon::setTestNow(Carbon::now()->startOfMinute());
    }

    #[Test]
    public function handle_givenSecondMappingVersion_notifiesOwnersOfOutdatedRoutesOnly(): void
    {
        try {
            // Arrange
            $dungeon      = $this->createDungeon(['active' => true]);
            $otherDungeon = $this->createDungeon(['active' => true]);
            $this->resetWatermark();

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
            $this->settleAndScan();

            // Assert
            $upgradableMessages = $this->getNewMessages(NotificationType::MappingVersionUpgradable);
            self::assertCount(1, $upgradableMessages);
            self::assertSame(
                sprintf('mapping_version_upgradable:%d:%d:2', $dungeon->id, $newMappingVersion->game_version_id),
                $upgradableMessages->first()->dedupe_key,
            );
            self::assertSame([$owner->id], $this->getRecipientIds($upgradableMessages->first()));
            self::assertSame(route('profile.routes'), $upgradableMessages->first()->url);
            self::assertCount(0, $this->getNewMessages(NotificationType::NewDungeon), 'A dungeon that had a mapping version is not new');
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenFirstMappingVersion_announcesANewDungeonToItsGameVersion(): void
    {
        try {
            // Arrange
            $this->resetWatermark();
            $dungeon = $this->createDungeon(['active' => true]);

            // Act
            $this->settleAndScan();

            // Assert
            $newDungeonMessages = $this->getNewMessages(NotificationType::NewDungeon);
            self::assertCount(1, $newDungeonMessages);
            self::assertSame(NotificationAudience::Global, $newDungeonMessages->first()->audience);
            self::assertSame(GameVersion::getDefaultGameVersion()->id, $newDungeonMessages->first()->game_version_id);
            self::assertSame(['dungeon_ids' => [$dungeon->id]], $newDungeonMessages->first()->params);
            self::assertSame(
                sprintf('new_dungeon:%d:%s', GameVersion::getDefaultGameVersion()->id, md5((string)$dungeon->id)),
                $newDungeonMessages->first()->dedupe_key,
            );
            self::assertCount(0, $this->getNewMessages(NotificationType::MappingVersionUpgradable));
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenInactiveDungeon_announcesNothing(): void
    {
        try {
            // Arrange
            $this->resetWatermark();
            $this->createDungeon(['active' => false]);
            $activeDungeon = $this->createDungeon(['active' => true]);

            // Act
            $this->settleAndScan();

            // Assert
            $newDungeonMessages = $this->getNewMessages(NotificationType::NewDungeon);
            self::assertCount(1, $newDungeonMessages);
            self::assertSame(['dungeon_ids' => [$activeDungeon->id]], $newDungeonMessages->first()->params);
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenSecondRun_announcesNothingAgain(): void
    {
        try {
            // Arrange
            $this->resetWatermark();
            $this->createDungeon(['active' => true]);
            $this->settleAndScan();
            $maxMappingVersionId = (int)MappingVersion::query()->max('id');

            // Act - past the merge window, so only the watermark can keep this quiet
            Carbon::setTestNow(Carbon::now()->addHours(7));
            $this->settleAndScan();

            // Assert
            self::assertCount(1, $this->getNewMessages(NotificationType::NewDungeon));
            self::assertSame($maxMappingVersionId, $this->getScanState()->last_seen_id);
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenMappingVersionInsideTheSettleWindow_skipsItUntilItSettles(): void
    {
        try {
            // Arrange
            $watermark = $this->resetWatermark();
            $this->createDungeon(['active' => true]);

            // Act
            $this->scan();
            Carbon::setTestNow(Carbon::now()->addMinutes(MappingVersionNotificationScanService::SETTLE_MINUTES - 1));
            $this->scan();
            $messagesWhileSettling  = $this->getNewMessages(NotificationType::NewDungeon);
            $watermarkWhileSettling = $this->getScanState()->last_seen_id;

            Carbon::setTestNow(Carbon::now()->addMinutes(1));
            $this->scan();

            // Assert
            self::assertCount(0, $messagesWhileSettling, 'A mapping version inside the settle window must not be announced yet');
            self::assertSame($watermark, $watermarkWhileSettling, 'The watermark must not move past a row that was not processed');
            self::assertCount(1, $this->getNewMessages(NotificationType::NewDungeon), 'A settled mapping version must be announced');
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenNewMappingVersionWhileSettling_restartsTheSettleWindowAndKeepsTheWatermark(): void
    {
        try {
            // Arrange
            $watermark    = $this->resetWatermark();
            $firstDungeon = $this->createDungeon(['active' => true]);
            $this->scan();

            // Act - a second row lands after the first was observed, e.g. a seed run still inserting
            $secondDungeon = $this->createDungeon(['active' => true]);
            Carbon::setTestNow(Carbon::now()->addMinutes(15));
            $this->scan();
            $messagesAfterRestart  = $this->getNewMessages(NotificationType::NewDungeon);
            $watermarkAfterRestart = $this->getScanState()->last_seen_id;

            Carbon::setTestNow(Carbon::now()->addMinutes(15));
            $this->scan();

            // Assert
            self::assertCount(0, $messagesAfterRestart, 'A row that arrived since the last scan must restart the settle window');
            self::assertSame($watermark, $watermarkAfterRestart);
            $newDungeonMessages = $this->getNewMessages(NotificationType::NewDungeon);
            self::assertCount(1, $newDungeonMessages);
            self::assertSame(['dungeon_ids' => [$firstDungeon->id, $secondDungeon->id]], $newDungeonMessages->first()->params);
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenFiveNewDungeonsInOnePass_announcesThemInOneMessage(): void
    {
        try {
            // Arrange
            $this->resetWatermark();
            $dungeonIds = [];
            for ($i = 0; $i < 5; $i++) {
                $dungeonIds[] = $this->createDungeon(['active' => true], withDefaultFloor: false)->id;
            }

            // Act
            $this->settleAndScan();

            // Assert
            $newDungeonMessages = $this->getNewMessages(NotificationType::NewDungeon);
            self::assertCount(1, $newDungeonMessages);
            self::assertSame(['dungeon_ids' => $dungeonIds], $newDungeonMessages->first()->params);
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenNewDungeonsInTwoPassesInsideTheMergeWindow_appendsToTheFirstMessage(): void
    {
        try {
            // Arrange
            $this->resetWatermark();
            $firstDungeon = $this->createDungeon(['active' => true]);
            $this->settleAndScan();
            $firstMessage = $this->getNewMessages(NotificationType::NewDungeon)->first();

            // Act
            Carbon::setTestNow(Carbon::now()->addHours(MappingVersionNotificationScanService::NEW_DUNGEON_MERGE_WINDOW_HOURS - 1));
            $secondDungeon = $this->createDungeon(['active' => true]);
            $this->settleAndScan();

            // Assert
            $newDungeonMessages = $this->getNewMessages(NotificationType::NewDungeon);
            self::assertCount(1, $newDungeonMessages);
            self::assertSame(['dungeon_ids' => [$firstDungeon->id, $secondDungeon->id]], $newDungeonMessages->first()->params);
            self::assertTrue($newDungeonMessages->first()->updated_at->greaterThan($firstMessage->updated_at), 'Appending must bump updated_at');
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenNewDungeonsInTwoPassesPastTheMergeWindow_sendsTwoMessages(): void
    {
        try {
            // Arrange
            $this->resetWatermark();
            $firstDungeon = $this->createDungeon(['active' => true]);
            $this->settleAndScan();

            // Act
            Carbon::setTestNow(Carbon::now()->addHours(MappingVersionNotificationScanService::NEW_DUNGEON_MERGE_WINDOW_HOURS + 1));
            $secondDungeon = $this->createDungeon(['active' => true]);
            $this->settleAndScan();

            // Assert
            $newDungeonMessages = $this->getNewMessages(NotificationType::NewDungeon)->sortBy('id')->values();
            self::assertCount(2, $newDungeonMessages);
            self::assertSame(['dungeon_ids' => [$firstDungeon->id]], $newDungeonMessages[0]->params);
            self::assertSame(['dungeon_ids' => [$secondDungeon->id]], $newDungeonMessages[1]->params);
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenNotificationFailsHalfway_keepsTheWatermarkAndTheRerunDelivers(): void
    {
        try {
            // Arrange
            $watermark = $this->resetWatermark();
            $this->createDungeon(['active' => true]);
            $this->scan();
            Carbon::setTestNow(Carbon::now()->addMinutes(15));

            $failingNotificationService = $this->createMock(NotificationServiceInterface::class);
            $failingNotificationService->method('notifyEveryone')->willThrowException(new RuntimeException('Queue is down'));
            $this->app->instance(NotificationServiceInterface::class, $failingNotificationService);

            // Act
            $this->scan(1);
            $watermarkAfterFailure = $this->getScanState()->last_seen_id;

            $this->app->forgetInstance(NotificationServiceInterface::class);
            $this->scan();

            // Assert
            self::assertSame($watermark, $watermarkAfterFailure, 'A failed pass must not move the watermark');
            self::assertCount(1, $this->getNewMessages(NotificationType::NewDungeon), 'The re-run must announce what the failed pass did not');
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenRerunOfAPassThatAlreadyNotified_sendsNothingTwice(): void
    {
        try {
            // Arrange
            $watermark = $this->resetWatermark(withExistingDungeon: true);
            $dungeon   = $this->createdDungeonsForTest[0];
            $owner     = $this->createUser();
            $this->createRoute($dungeon, $owner);
            $this->createNextMappingVersion($dungeon);
            $this->createDungeon(['active' => true]);
            $this->settleAndScan();

            // Act - the notifications went out but the watermark was never saved; the re-run comes
            // past the merge window, so only the dedupe key and the announced ids can stop it
            $this->setWatermark($watermark);
            Carbon::setTestNow(Carbon::now()->addHours(7));
            $this->settleAndScan();

            // Assert
            $upgradableMessages = $this->getNewMessages(NotificationType::MappingVersionUpgradable);
            self::assertCount(1, $upgradableMessages);
            self::assertSame([$owner->id], $this->getRecipientIds($upgradableMessages->first()));
            self::assertCount(1, $this->getNewMessages(NotificationType::NewDungeon));
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * The real DungeonDataSeeder is far too slow for this suite, so this does to the rows what a
     * reseed does: the temp-table swap removes every mapping version and inserts them again from
     * JSON with the same ids. The second half re-inserts the announced ones under new ids, as an id
     * reshuffle would.
     */
    #[Test]
    public function handle_givenReseedReinsertingTheSameMappingVersions_announcesNothing(): void
    {
        try {
            // Arrange
            $this->resetWatermark(withExistingDungeon: true);
            $updatedDungeon = $this->createdDungeonsForTest[0];
            $this->createRoute($updatedDungeon, $this->createUser());
            $updatedDungeonNewMappingVersion = $this->createNextMappingVersion($updatedDungeon);
            $newDungeon                      = $this->createDungeon(['active' => true]);
            $this->settleAndScan();
            $messageIdsAfterFirstScan = $this->getNewMessageIds();

            $reseededIds = MappingVersion::query()
                ->whereIn('dungeon_id', [$updatedDungeon->id, $newDungeon->id])
                ->pluck('id')
                ->all();

            // Act - same ids
            $this->reinsertMappingVersions($reseededIds, keepIds: true);
            Carbon::setTestNow(Carbon::now()->addHours(7));
            $this->settleAndScan();
            $messageIdsAfterSameIdReseed = $this->getNewMessageIds();

            // Act - the mapping versions this scan announced come back under new ids
            $this->reinsertMappingVersions(
                [$updatedDungeonNewMappingVersion->id, $newDungeon->mappingVersions()->firstOrFail()->id],
                keepIds: false,
            );
            Carbon::setTestNow(Carbon::now()->addHours(7));
            $this->settleAndScan();

            // Assert
            self::assertCount(2, $messageIdsAfterFirstScan);
            self::assertSame($messageIdsAfterFirstScan, $messageIdsAfterSameIdReseed, 'Re-inserting the same ids must announce nothing');
            self::assertSame($messageIdsAfterFirstScan, $this->getNewMessageIds(), 'Re-inserting under new ids must announce nothing');
            self::assertSame(1, UserNotification::query()->whereIn('notification_message_id', $messageIdsAfterFirstScan)->count());
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenNoWatermarkYet_adoptsTheNewestMappingVersionWithoutAnnouncing(): void
    {
        try {
            // Arrange
            $this->createDungeon(['active' => true]);
            $this->setWatermark(null);

            // Act
            $this->settleAndScan();

            // Assert
            self::assertCount(0, $this->getNewMessages(NotificationType::NewDungeon));
            self::assertSame((int)MappingVersion::query()->max('id'), $this->getScanState()->last_seen_id);
        } finally {
            $this->cleanUp();
        }
    }

    /**
     * Moves the watermark to the newest mapping version, optionally after giving the test a dungeon
     * whose first mapping version therefore counts as already announced.
     */
    #[Test]
    public function handle_givenMoreAuthorsThanOneChunk_notifiesEveryAuthorExactlyOnceInChunks(): void
    {
        try {
            // Arrange
            $dungeon = $this->createDungeon(['active' => true]);
            $this->resetWatermark();

            $ownerIds = [];
            for ($i = 0; $i < 5; $i++) {
                $owner      = $this->createUser();
                $ownerIds[] = $owner->id;
                $this->createRoute($dungeon, $owner);
            }
            sort($ownerIds);
            $this->createNextMappingVersion($dungeon);

            $chunkSizes = $this->recordNotifyUsersChunkSizes();
            $this->app->bind(
                MappingVersionNotificationScanServiceInterface::class,
                static fn($app) => $app->make(MappingVersionNotificationScanService::class, ['upgradableAuthorChunkSize' => 2]),
            );

            // Act
            $this->settleAndScan();

            // Assert
            $upgradableMessages = $this->getNewMessages(NotificationType::MappingVersionUpgradable);
            self::assertSame([2, 2, 1], $chunkSizes->all());
            self::assertCount(1, $upgradableMessages, 'Every chunk must deliver to the same message');
            self::assertSame($ownerIds, $this->getRecipientIds($upgradableMessages->first()));
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenOneDungeonFails_stillNotifiesTheOtherDungeonAndKeepsTheWatermark(): void
    {
        try {
            // Arrange
            $failingDungeon = $this->createDungeon(['active' => true]);
            $otherDungeon   = $this->createDungeon(['active' => true]);
            $watermark      = $this->resetWatermark();

            $failingOwner = $this->createUser();
            $otherOwner   = $this->createUser();
            $this->createRoute($failingDungeon, $failingOwner);
            $this->createRoute($otherDungeon, $otherOwner);
            $this->createNextMappingVersion($failingDungeon);
            $this->createNextMappingVersion($otherDungeon);
            $this->scan();
            Carbon::setTestNow(Carbon::now()->addMinutes(15));

            $this->recordNotifyUsersChunkSizes($failingOwner->id);

            // Act
            $this->scan(1);

            // Assert
            $upgradableMessages = $this->getNewMessages(NotificationType::MappingVersionUpgradable);
            self::assertCount(1, $upgradableMessages, 'The dungeon after the failing one must still be notified');
            self::assertSame([$otherOwner->id], $this->getRecipientIds($upgradableMessages->first()));
            self::assertSame($watermark, $this->getScanState()->last_seen_id, 'A pass with a failed dungeon must not move the watermark');
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenNewDungeonInInactiveExpansion_announcesOnlyTheVisibleDungeon(): void
    {
        try {
            // Arrange
            $this->resetWatermark();
            $this->createDungeon(['active' => true, 'expansion_id' => $this->getInactiveExpansionId()]);
            $visibleDungeon = $this->createDungeon(['active' => true]);

            // Act
            $this->settleAndScan();

            // Assert
            $newDungeonMessages = $this->getNewMessages(NotificationType::NewDungeon);
            self::assertCount(1, $newDungeonMessages);
            self::assertSame(['dungeon_ids' => [$visibleDungeon->id]], $newDungeonMessages->first()->params);
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function handle_givenMappingUpdateOfDungeonInInactiveExpansion_notifiesOnlyTheVisibleDungeonsOwners(): void
    {
        try {
            // Arrange
            $hiddenDungeon  = $this->createDungeon(['active' => true, 'expansion_id' => $this->getInactiveExpansionId()]);
            $visibleDungeon = $this->createDungeon(['active' => true]);
            $this->resetWatermark();

            $hiddenOwner  = $this->createUser();
            $visibleOwner = $this->createUser();
            $this->createRoute($hiddenDungeon, $hiddenOwner);
            $this->createRoute($visibleDungeon, $visibleOwner);
            $this->createNextMappingVersion($hiddenDungeon);
            $this->createNextMappingVersion($visibleDungeon);

            // Act
            $this->settleAndScan();

            // Assert
            $upgradableMessages = $this->getNewMessages(NotificationType::MappingVersionUpgradable);
            self::assertCount(1, $upgradableMessages);
            self::assertSame([$visibleOwner->id], $this->getRecipientIds($upgradableMessages->first()));
        } finally {
            $this->cleanUp();
        }
    }

    private function getInactiveExpansionId(): int
    {
        return Expansion::query()->where('active', false)->firstOrFail()->id;
    }

    /**
     * Wraps the notification service to record how many users each notifyUsers call was given.
     *
     * @param  int|null             $failingUserId A call naming this user throws instead of delivering.
     * @return Collection<int, int>
     */
    private function recordNotifyUsersChunkSizes(?int $failingUserId = null): Collection
    {
        $chunkSizes = new Collection();

        /** @var NotificationServiceInterface $notificationService */
        $notificationService = $this->app->make(NotificationServiceInterface::class);

        $recordingNotificationService = $this->createMock(NotificationServiceInterface::class);
        $recordingNotificationService->method('notifyUsers')->willReturnCallback(
            static function (array $userIds, mixed ...$arguments) use ($chunkSizes, $notificationService, $failingUserId): NotificationMessage {
                if ($failingUserId !== null && in_array($failingUserId, $userIds, true)) {
                    throw new RuntimeException('Delivery failed');
                }

                $chunkSizes->push(count($userIds));

                return $notificationService->notifyUsers($userIds, ...$arguments);
            },
        );
        $this->app->instance(NotificationServiceInterface::class, $recordingNotificationService);

        return $chunkSizes;
    }

    private function resetWatermark(bool $withExistingDungeon = false): int
    {
        if ($withExistingDungeon) {
            $this->createdDungeonsForTest[] = $this->createDungeon(['active' => true]);
        }

        $watermark = (int)MappingVersion::query()->max('id');
        $this->setWatermark($watermark);

        return $watermark;
    }

    private function setWatermark(?int $lastSeenId): void
    {
        NotificationScanState::query()
            ->where('key', MappingVersionNotificationScanService::SCAN_STATE_KEY)
            ->update(['last_seen_id' => $lastSeenId, 'observed_max_id' => null, 'observed_at' => null]);
    }

    private function getScanState(): NotificationScanState
    {
        return NotificationScanState::query()->where('key', MappingVersionNotificationScanService::SCAN_STATE_KEY)->firstOrFail();
    }

    private function scan(int $expectedExitCode = 0): void
    {
        self::assertSame($expectedExitCode, Artisan::call(self::COMMAND));
    }

    /**
     * One scan to observe the newest mapping version, and one a scheduler interval later to announce it.
     */
    private function settleAndScan(): void
    {
        $this->scan();
        Carbon::setTestNow(Carbon::now()->addMinutes(15));
        $this->scan();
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

    /**
     * @param array<int, int> $mappingVersionIds
     */
    private function reinsertMappingVersions(array $mappingVersionIds, bool $keepIds): void
    {
        $rows = MappingVersion::query()->whereIn('id', $mappingVersionIds)->toBase()->get()
            ->map(static function (object $row) use ($keepIds): array {
                $row = (array)$row;
                if (!$keepIds) {
                    unset($row['id']);
                }

                return $row;
            })
            ->all();

        MappingVersion::query()->whereIn('id', $mappingVersionIds)->delete();
        MappingVersion::query()->insert($rows);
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
    private function createRoute(Dungeon $dungeon, User $author, array $attributes = []): DungeonRoute
    {
        /** @var MappingVersion $mappingVersion */
        $mappingVersion = MappingVersion::query()->where('dungeon_id', $dungeon->id)->orderByDesc('version')->firstOrFail();

        return $this->dungeonRoutes[] = DungeonRoute::factory()->create(array_merge([
            'author_id'          => $author->id,
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'season_id'          => null,
            'expires_at'         => null,
        ], $attributes));
    }

    /**
     * @return EloquentCollection<int, NotificationMessage>
     */
    private function getNewMessages(NotificationType $type): EloquentCollection
    {
        return NotificationMessage::query()
            ->where('id', '>', $this->lastNotificationMessageIdBefore)
            ->where('type', $type)
            ->get();
    }

    /**
     * @return array<int, int>
     */
    private function getNewMessageIds(): array
    {
        return NotificationMessage::query()
            ->where('id', '>', $this->lastNotificationMessageIdBefore)
            ->orderBy('id')
            ->pluck('id')
            ->all();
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
                GlobalNotificationRead::query()->where('notification_message_id', $notificationMessage->id)->delete();
                $notificationMessage->delete();
            });

        foreach (array_reverse($this->dungeonRoutes) as $dungeonRoute) {
            $dungeonRoute->delete();
        }

        foreach ($this->users as $user) {
            UserNotification::query()->where('user_id', $user->id)->delete();
            $user->delete();
        }

        NotificationScanState::query()
            ->where('key', MappingVersionNotificationScanService::SCAN_STATE_KEY)
            ->update($this->originalScanState);
    }
}
