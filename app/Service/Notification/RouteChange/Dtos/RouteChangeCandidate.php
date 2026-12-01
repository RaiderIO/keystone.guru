<?php

namespace App\Service\Notification\RouteChange\Dtos;

use App\Models\DungeonRoute\DungeonRoute;

/**
 * A changed route together with the users who should hear about the change.
 */
readonly class RouteChangeCandidate
{
    /**
     * @param array<int, int> $recipientUserIds
     */
    public function __construct(
        public DungeonRoute $dungeonRoute,
        public array        $recipientUserIds,
    ) {
    }
}
