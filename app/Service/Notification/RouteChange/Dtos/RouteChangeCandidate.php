<?php

namespace App\Service\Notification\RouteChange\Dtos;

use App\Models\DungeonRoute\DungeonRoute;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * One subject of a route-change notification - a route, or a creator and their routes - with the
 * changed routes it covers and the users who should hear about it.
 */
readonly class RouteChangeCandidate
{
    /**
     * @param int                           $subjectId              The id a message carries in the source's subject param.
     * @param Collection<int, DungeonRoute> $dungeonRoutes
     * @param array<int, int>               $recipientUserIds
     * @param array<int, Carbon>            $recipientSinceByUserId A recipient listed here only hears about routes whose content changed at or after their moment.
     */
    public function __construct(
        public int        $subjectId,
        public Collection $dungeonRoutes,
        public array      $recipientUserIds,
        public array      $recipientSinceByUserId = [],
    ) {
    }
}
