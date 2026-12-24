<?php

namespace Tests\Feature\Service\Notification\Renderer;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Mapping\MappingVersion;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Models\Notification\UserNotification;
use App\Models\User;
use App\Service\Notification\NotificationServiceInterface;
use App\Service\Notification\Renderer\MappingVersionUpgradableNotificationRenderer;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Notification')]
#[Group(Tier::FULL)]
final class MappingVersionUpgradableNotificationRendererTest extends PublicTestCase
{
    use CreatesDungeon;

    private const string LOCALE = 'en_US';

    private const string DEDUPE_KEY_PREFIX = 'test_dedupe:mapping_version_upgradable:';

    /** @var array<int, DungeonRoute> */
    private array $dungeonRoutes = [];

    #[Test]
    public function renderForReader_givenRoutesBeingUpgraded_countsTheReadersRoutesLive(): void
    {
        $reader = null;

        try {
            // Arrange
            $dungeon           = $this->createDungeon(['name' => 'The Test Vault']);
            $oldMappingVersion = $this->getMappingVersion($dungeon);
            $newMappingVersion = $this->createNextMappingVersion($oldMappingVersion);
            $reader            = User::factory()->create();
            $otherAuthor       = User::factory()->create();
            $firstRoute        = $this->createRoute($reader, $oldMappingVersion);
            $this->createRoute($reader, $oldMappingVersion);
            $this->createRoute($otherAuthor, $oldMappingVersion);
            $notificationMessage = $this->makeMessage($newMappingVersion);
            $renderer            = app(MappingVersionUpgradableNotificationRenderer::class);

            // Act
            $bodyBeforeUpgrade = $renderer->renderForReader($notificationMessage, self::LOCALE, $reader)->body;
            DungeonRoute::query()->whereKey($firstRoute->id)->update(['mapping_version_id' => $newMappingVersion->id]);
            $bodyAfterOneUpgrade = $renderer->renderForReader($notificationMessage, self::LOCALE, $reader)->body;

            // Assert
            self::assertSame('2 of your The Test Vault routes can be upgraded to the latest mapping.', $bodyBeforeUpgrade);
            self::assertSame('1 of your The Test Vault routes can be upgraded to the latest mapping.', $bodyAfterOneUpgrade);
        } finally {
            $this->cleanUp($reader, $otherAuthor ?? null);
        }
    }

    #[Test]
    public function renderForReader_givenNewerMappingVersionSinceTheNotice_countsAgainstTheCurrentVersion(): void
    {
        $reader = null;

        try {
            // Arrange
            $dungeon          = $this->createDungeon(['name' => 'The Test Vault']);
            $announcedVersion = $this->createNextMappingVersion($this->getMappingVersion($dungeon));
            $reader           = User::factory()->create();
            $this->createRoute($reader, $announcedVersion);
            $notificationMessage = $this->makeMessage($announcedVersion);
            $this->createNextMappingVersion($announcedVersion);
            $renderer = app(MappingVersionUpgradableNotificationRenderer::class);

            // Act
            $body = $renderer->renderForReader($notificationMessage, self::LOCALE, $reader)->body;

            // Assert
            self::assertSame('1 of your The Test Vault routes can be upgraded to the latest mapping.', $body);
        } finally {
            $this->cleanUp($reader);
        }
    }

    #[Test]
    public function renderForReader_givenNoOutdatedRoutesLeft_saysTheyAreUpToDate(): void
    {
        $reader = null;

        try {
            // Arrange
            $dungeon           = $this->createDungeon(['name' => 'The Test Vault']);
            $newMappingVersion = $this->createNextMappingVersion($this->getMappingVersion($dungeon));
            $reader            = User::factory()->create();
            $this->createRoute($reader, $newMappingVersion);
            $notificationMessage = $this->makeMessage($newMappingVersion);

            // Act
            $content = app(MappingVersionUpgradableNotificationRenderer::class)->renderForReader($notificationMessage, self::LOCALE, $reader);

            // Assert
            self::assertSame('All your The Test Vault routes are on the latest mapping.', $content->body);
        } finally {
            $this->cleanUp($reader);
        }
    }

    #[Test]
    public function getFeed_givenMappingVersionUpgradableMessage_rendersItForTheReader(): void
    {
        $reader = null;

        try {
            // Arrange
            $dungeon           = $this->createDungeon(['name' => 'The Test Vault']);
            $oldMappingVersion = $this->getMappingVersion($dungeon);
            $newMappingVersion = $this->createNextMappingVersion($oldMappingVersion);
            $reader            = User::factory()->create();
            $this->createRoute($reader, $oldMappingVersion);
            $notificationService = app(NotificationServiceInterface::class);
            $notificationService->notifyUser(
                $reader,
                NotificationType::MappingVersionUpgradable,
                $this->makeMessage($newMappingVersion)->params ?? [],
                dedupeKey: sprintf('%s%d', self::DEDUPE_KEY_PREFIX, $newMappingVersion->id),
            );

            // Act
            $feed = $notificationService->getFeed($reader);

            // Assert
            self::assertCount(1, $feed);
            self::assertSame('1 of your The Test Vault routes can be upgraded to the latest mapping.', $feed->firstOrFail()->body);
        } finally {
            $this->cleanUp($reader);
        }
    }

    private function getMappingVersion(Dungeon $dungeon): MappingVersion
    {
        return MappingVersion::query()->where('dungeon_id', $dungeon->id)->orderByDesc('version')->firstOrFail();
    }

    private function createNextMappingVersion(MappingVersion $mappingVersion): MappingVersion
    {
        return MappingVersion::create([
            'game_version_id'                 => $mappingVersion->game_version_id,
            'dungeon_id'                      => $mappingVersion->dungeon_id,
            'version'                         => $mappingVersion->version + 1,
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

    private function createRoute(User $author, MappingVersion $mappingVersion): DungeonRoute
    {
        return $this->dungeonRoutes[] = DungeonRoute::factory()->create([
            'author_id'          => $author->id,
            'dungeon_id'         => $mappingVersion->dungeon_id,
            'mapping_version_id' => $mappingVersion->id,
            'season_id'          => null,
            'expires_at'         => null,
        ]);
    }

    private function makeMessage(MappingVersion $mappingVersion): NotificationMessage
    {
        return NotificationMessage::factory()->make([
            'type'   => NotificationType::MappingVersionUpgradable,
            'body'   => null,
            'params' => [
                'dungeon_id'      => $mappingVersion->dungeon_id,
                'game_version_id' => $mappingVersion->game_version_id,
                'version'         => $mappingVersion->version,
            ],
        ]);
    }

    private function cleanUp(?User ...$users): void
    {
        NotificationMessage::query()->where('dedupe_key', 'like', sprintf('%s%%', self::DEDUPE_KEY_PREFIX))->get()
            ->each(static function (NotificationMessage $notificationMessage): void {
                UserNotification::query()->where('notification_message_id', $notificationMessage->id)->delete();
                $notificationMessage->delete();
            });

        foreach ($this->dungeonRoutes as $dungeonRoute) {
            $dungeonRoute->delete();
        }

        foreach ($users as $user) {
            $user?->delete();
        }
    }
}
