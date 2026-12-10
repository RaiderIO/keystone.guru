<?php

namespace App\Service\Notification\RouteChange;

use Illuminate\Support\Carbon;

/**
 * Notifies users about routes that changed, from a scheduled scan rather than from the places that
 * write to a route.
 *
 * A source supplies the candidate subjects, their routes and recipients and the notification type;
 * this applies the guards every route-change notification shares:
 * - only changes older than the settle window and no older than the lookback before the source's
 *   cooldown start are considered, so a change made during a cooldown is still seen once it ends;
 * - a subject that notified since the source's cooldown start is skipped, and of the rest only the
 *   routes changed at or after the settle cutoff its previous message was sent under count, so a
 *   change that was still settling then is announced later rather than lost;
 * - recipients the source's suppressing type already reached about a covered route's current change
 *   are left out;
 * - each subject gets one message fanned out to all of its recipients, under a per-subject, per-day
 *   dedupe key.
 */
interface RouteChangeNotificationScanServiceInterface
{
    /**
     * @return int The number of subjects a notification was sent for.
     */
    public function scan(RouteChangeScanSourceInterface $source, Carbon $now): int;
}
