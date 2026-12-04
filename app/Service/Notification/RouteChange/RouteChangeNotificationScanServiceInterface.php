<?php

namespace App\Service\Notification\RouteChange;

use Illuminate\Support\Carbon;

/**
 * Notifies users about routes that changed, from a scheduled scan rather than from the places that
 * write to a route.
 *
 * A source supplies the candidate routes, their recipients and the notification type; this applies
 * the guards every route-change notification shares:
 * - only changes older than the settle window and newer than the cooldown plus the lookback are
 *   considered, so a change held back by the cooldown is announced once the cooldown ends;
 * - a route that notified within the source's cooldown, or already notified since its last change,
 *   is skipped;
 * - each route gets one message fanned out to all of its recipients, under a per-route, per-day
 *   dedupe key.
 */
interface RouteChangeNotificationScanServiceInterface
{
    /**
     * @return int The number of routes a notification was sent for.
     */
    public function scan(RouteChangeScanSourceInterface $source, Carbon $now): int;
}
