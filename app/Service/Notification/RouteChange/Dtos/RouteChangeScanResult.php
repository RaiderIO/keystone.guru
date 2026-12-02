<?php

namespace App\Service\Notification\RouteChange\Dtos;

use App\Models\Notification\Enums\NotificationType;

/**
 * What one route-change scan sent: how many messages, and to whom about which route.
 */
readonly class RouteChangeScanResult
{
    /**
     * @param array<int, array<int, int>> $recipientUserIdsByDungeonRouteId The users each sent message was
     *                                                                      addressed to, keyed by every route it covered.
     */
    public function __construct(
        public NotificationType $type,
        public int              $notifiedSubjectCount,
        public array            $recipientUserIdsByDungeonRouteId,
    ) {
    }

    /**
     * The users a message of this scan was addressed to about any of these routes.
     *
     * @param  array<int, int> $dungeonRouteIds
     * @return array<int, int>
     */
    public function getRecipientUserIds(array $dungeonRouteIds): array
    {
        $recipientUserIds = [];
        foreach ($dungeonRouteIds as $dungeonRouteId) {
            $recipientUserIds = [...$recipientUserIds, ...($this->recipientUserIdsByDungeonRouteId[$dungeonRouteId] ?? [])];
        }

        return array_values(array_unique($recipientUserIds));
    }
}
