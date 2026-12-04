<?php

namespace App\Service\Notification\Renderer;

use App\Models\Dungeon;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Repositories\Interfaces\DungeonRepositoryInterface;
use App\Service\Notification\Dtos\NotificationContent;

/**
 * Renders the announcement of one or more new dungeons, naming them in the reader's language and
 * joining the names with that language's own separators.
 */
class NewDungeonNotificationRenderer implements NotificationRendererInterface
{
    private const array SUPPORTED_TYPES = [NotificationType::NewDungeon];

    public function __construct(
        private readonly DungeonRepositoryInterface $dungeonRepository,
    ) {
    }

    public function supports(NotificationType $type): bool
    {
        return in_array($type, self::SUPPORTED_TYPES, true);
    }

    public function render(NotificationMessage $notificationMessage, string $locale): NotificationContent
    {
        $type = $notificationMessage->type;

        $dungeonIds = array_values(array_map('intval', $notificationMessage->params['dungeon_ids'] ?? []));

        $dungeonNames = $this->dungeonRepository->getByIds($dungeonIds)
            ->sortBy(static fn(Dungeon $dungeon): int|false => array_search($dungeon->id, $dungeonIds, true))
            ->map(static fn(Dungeon $dungeon): string => __($dungeon->name, [], $locale))
            ->values();

        $bodyLangKey = $dungeonNames->count() > 1 ? 'notifications.new_dungeons.body' : $type->bodyLangKey();

        return new NotificationContent(
            __($type->titleLangKey(), [], $locale),
            __($bodyLangKey, [
                'dungeons' => $dungeonNames->join(
                    __('notifications.new_dungeons.separator', [], $locale),
                    __('notifications.new_dungeons.last_separator', [], $locale),
                ),
            ], $locale),
        );
    }
}
