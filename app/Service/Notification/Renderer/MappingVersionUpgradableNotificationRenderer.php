<?php

namespace App\Service\Notification\Renderer;

use App\Models\Dungeon;
use App\Models\Mapping\MappingVersion;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Models\User;
use App\Repositories\Interfaces\DungeonRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\Mapping\MappingVersionRepositoryInterface;
use App\Service\Notification\Dtos\NotificationContent;

/**
 * Renders the notice that a dungeon's mapping was updated. The number of the reader's routes that
 * can still be upgraded is counted when the feed is read, so the text stays true while they upgrade.
 */
class MappingVersionUpgradableNotificationRenderer implements ReaderAwareNotificationRendererInterface
{
    private const array SUPPORTED_TYPES = [NotificationType::MappingVersionUpgradable];

    public function __construct(
        private readonly DungeonRepositoryInterface        $dungeonRepository,
        private readonly DungeonRouteRepositoryInterface   $dungeonRouteRepository,
        private readonly MappingVersionRepositoryInterface $mappingVersionRepository,
    ) {
    }

    public function supports(NotificationType $type): bool
    {
        return in_array($type, self::SUPPORTED_TYPES, true);
    }

    public function render(NotificationMessage $notificationMessage, string $locale): NotificationContent
    {
        $type = $notificationMessage->type;

        return new NotificationContent(
            __($type->titleLangKey(), [], $locale),
            __('notifications.mapping_version_upgradable.body_without_reader', [
                'dungeon' => $this->getDungeonName($notificationMessage, $locale),
            ], $locale),
        );
    }

    public function renderForReader(NotificationMessage $notificationMessage, string $locale, User $reader): NotificationContent
    {
        $type   = $notificationMessage->type;
        $params = $notificationMessage->params ?? [];

        $dungeonId     = (int)($params['dungeon_id'] ?? 0);
        $gameVersionId = (int)($params['game_version_id'] ?? 0);

        // Counted against the current mapping version, so an older notice never calls a route that a
        // later version made outdated again up to date
        $currentVersion = $this->mappingVersionRepository->getNewestPerGameVersion($dungeonId)
            ->first(static fn(MappingVersion $mappingVersion): bool => $mappingVersion->game_version_id === $gameVersionId)
            ?->version;

        $upgradableRouteCount = $this->dungeonRouteRepository->countForAuthorOnOlderMappingVersion(
            $reader->id,
            $dungeonId,
            $gameVersionId,
            max((int)($params['version'] ?? 0), (int)$currentVersion),
        );

        return new NotificationContent(
            __($type->titleLangKey(), [], $locale),
            trans_choice($type->bodyLangKey(), $upgradableRouteCount, [
                'dungeon' => $this->getDungeonName($notificationMessage, $locale),
            ], $locale),
        );
    }

    private function getDungeonName(NotificationMessage $notificationMessage, string $locale): string
    {
        /** @var Dungeon|null $dungeon */
        $dungeon = $this->dungeonRepository->getByIds([(int)($notificationMessage->params['dungeon_id'] ?? 0)])->first();

        return $dungeon === null ? '' : __($dungeon->name, [], $locale);
    }
}
