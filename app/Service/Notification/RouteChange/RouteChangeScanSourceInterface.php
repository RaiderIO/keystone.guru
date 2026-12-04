<?php

namespace App\Service\Notification\RouteChange;

use App\Models\Notification\Enums\NotificationType;
use App\Service\Notification\RouteChange\Dtos\RouteChangeCandidate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Decides which changed routes a route-change scan looks at, who hears about each, and what kind of
 * notification they get. {@see RouteChangeNotificationScanServiceInterface} does the rest.
 */
interface RouteChangeScanSourceInterface
{
    public function getType(): NotificationType;

    /**
     * The number of days after a route's notification of this type before that route may notify again.
     */
    public function getCooldownDays(): int;

    /**
     * The routes whose `content_updated_at` lies in [$changedAfter, $changedBefore), each with its recipients.
     * The route's `dungeon` relation must be loaded.
     *
     * @return Collection<int, RouteChangeCandidate>
     */
    public function getCandidates(Carbon $changedAfter, Carbon $changedBefore): Collection;
}
