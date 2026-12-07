<?php

namespace App\Service\Notification\FavoriteRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Notification\NotificationMessage;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Tells the users who favorited a route that they cannot open it any more: it was deleted, or unpublished or
 * shared with its team only. The author never hears about their own route.
 */
interface FavoriteRouteUnavailableNotificationServiceInterface
{
    /**
     * Notifies the favoriters who can open $dungeonRoute that it is deleted. Call it right before the delete, in
     * the same transaction where there is one: the delete removes the favorites this reads. A route that stopped
     * being open to anyone within the settle window still counts as open, since the unpublish notice for it would
     * otherwise never go out. Sandbox and demo routes notify nobody, and neither does a delete by a system clean-up,
     * which simply does not call this.
     *
     * @param User|null $deletedBy The user deleting the route, who is not told about it; null when that is the
     *                             route's author deleting their account.
     */
    public function notifyDeleted(DungeonRoute $dungeonRoute, ?User $deletedBy): ?NotificationMessage;

    /**
     * Notifies the favoriters of every route that stopped being open to anyone between the lookback and the settle
     * window before $now and is still unpublished or team-only. A route shared with its team only notifies the
     * favoriters outside that team. Every such change is announced once.
     *
     * @return int The number of routes a notification was sent for.
     */
    public function notifyMadePrivate(Carbon $now): int;
}
