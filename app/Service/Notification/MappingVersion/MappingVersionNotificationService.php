<?php

namespace App\Service\Notification\MappingVersion;

use App\Models\Mapping\MappingVersion;
use App\Models\Notification\Enums\NotificationType;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\Mapping\MappingVersionRepositoryInterface;
use App\Repositories\Interfaces\Notification\NotificationMessageRepositoryInterface;
use App\Service\Notification\NotificationServiceInterface;
use Illuminate\Support\Carbon;
use Throwable;

class MappingVersionNotificationService implements MappingVersionNotificationServiceInterface
{
    /** Routes not edited for this long are taken to be abandoned; their owners are not notified. */
    public const int RECENTLY_EDITED_MONTHS = 6;

    /**
     * For how long after its message was created a mapping version is delivered again, so a run that
     * stopped halfway is completed by the next deploy. Deliveries are only pruned after 90 days, so
     * within this window a re-delivery skips everyone who already has it.
     */
    public const int RESUME_DAYS = 7;

    /**
     * How many route owners one delivery call takes: each call binds its user ids as placeholders,
     * and MySQL rejects a prepared statement with more than 65,535 of them.
     */
    public const int AUTHOR_CHUNK_SIZE = 5000;

    public function __construct(
        private readonly MappingVersionRepositoryInterface      $mappingVersionRepository,
        private readonly DungeonRouteRepositoryInterface        $dungeonRouteRepository,
        private readonly NotificationMessageRepositoryInterface $notificationMessageRepository,
        private readonly NotificationServiceInterface           $notificationService,
        private readonly int                                    $authorChunkSize = self::AUTHOR_CHUNK_SIZE,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function notifyUpgradableRouteOwners(Carbon $now): array
    {
        $updatedSince = $now->copy()->subMonths(self::RECENTLY_EDITED_MONTHS);
        $resumeSince  = $now->copy()->subDays(self::RESUME_DAYS);

        $notifiedMappingVersionIds = [];
        $firstFailure              = null;

        foreach ($this->mappingVersionRepository->getNewestOfVisibleDungeons() as $mappingVersion) {
            try {
                if ($this->notifyUpgradable($mappingVersion, $updatedSince, $resumeSince)) {
                    $notifiedMappingVersionIds[] = $mappingVersion->id;
                }
            } catch (Throwable $throwable) {
                $firstFailure ??= $throwable;
            }
        }

        // Thrown only after every other dungeon had its turn; the next run retries the failed one
        if ($firstFailure !== null) {
            throw $firstFailure;
        }

        return $notifiedMappingVersionIds;
    }

    private function notifyUpgradable(MappingVersion $mappingVersion, Carbon $updatedSince, Carbon $resumeSince): bool
    {
        $dedupeKey = sprintf(
            'mapping_version_upgradable:%d:%d:%d',
            $mappingVersion->dungeon_id,
            $mappingVersion->game_version_id,
            $mappingVersion->version,
        );

        // The message outlives its pruned deliveries, so it is what remembers this version was announced
        $existingMessage = $this->notificationMessageRepository->findByDedupeKey($dedupeKey);
        if ($existingMessage !== null && $existingMessage->created_at->lessThan($resumeSince)) {
            return false;
        }

        $authorIds = $this->dungeonRouteRepository->getAuthorIdsOnOlderMappingVersion(
            $mappingVersion->dungeon_id,
            $mappingVersion->game_version_id,
            $mappingVersion->version,
            $updatedSince,
        );

        if ($authorIds === []) {
            return false;
        }

        // Every chunk carries the same dedupe key, so they all deliver to the one message
        foreach (array_chunk($authorIds, max(1, $this->authorChunkSize)) as $authorIdsChunk) {
            $this->notificationService->notifyUsers(
                $authorIdsChunk,
                NotificationType::MappingVersionUpgradable,
                [
                    'dungeon_id'      => $mappingVersion->dungeon_id,
                    'game_version_id' => $mappingVersion->game_version_id,
                    'version'         => $mappingVersion->version,
                ],
                route('profile.routes'),
                $dedupeKey,
            );
        }

        return true;
    }
}
