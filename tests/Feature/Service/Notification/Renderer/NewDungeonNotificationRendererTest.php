<?php

namespace Tests\Feature\Service\Notification\Renderer;

use App\Models\Dungeon;
use App\Models\Notification\Enums\NotificationAudience;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Service\Notification\Renderer\NewDungeonNotificationRenderer;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Notification')]
final class NewDungeonNotificationRendererTest extends PublicTestCase
{
    private const string LOCALE = 'en_US';

    #[Test]
    public function render_givenOneDungeon_namesItInTheSingular(): void
    {
        // Arrange
        $dungeon             = Dungeon::query()->orderBy('id')->firstOrFail();
        $notificationMessage = $this->makeMessage([$dungeon->id]);

        // Act
        $content = app(NewDungeonNotificationRenderer::class)->render($notificationMessage, self::LOCALE);

        // Assert
        self::assertSame(__('notifications.new_dungeon.title', [], self::LOCALE), $content->title);
        self::assertSame(sprintf('%s has been added to Keystone.guru.', __($dungeon->name, [], self::LOCALE)), $content->body);
    }

    #[Test]
    public function render_givenThreeDungeons_listsThemInTheGivenOrderWithTheLocaleConjunction(): void
    {
        // Arrange
        $dungeons            = Dungeon::query()->orderBy('id')->limit(3)->get();
        $notificationMessage = $this->makeMessage([$dungeons[2]->id, $dungeons[0]->id, $dungeons[1]->id]);

        // Act
        $content = app(NewDungeonNotificationRenderer::class)->render($notificationMessage, self::LOCALE);

        // Assert
        self::assertSame(sprintf(
            '%s, %s and %s have been added to Keystone.guru.',
            __($dungeons[2]->name, [], self::LOCALE),
            __($dungeons[0]->name, [], self::LOCALE),
            __($dungeons[1]->name, [], self::LOCALE),
        ), $content->body);
    }

    /**
     * @param array<int, int> $dungeonIds
     */
    private function makeMessage(array $dungeonIds): NotificationMessage
    {
        return NotificationMessage::factory()->make([
            'type'     => NotificationType::NewDungeon,
            'audience' => NotificationAudience::Global,
            'body'     => null,
            'params'   => ['dungeon_ids' => $dungeonIds],
        ]);
    }
}
