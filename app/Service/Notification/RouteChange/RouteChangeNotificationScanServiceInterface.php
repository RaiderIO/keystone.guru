<?php

namespace App\Service\Notification\RouteChange;

use App\Service\Notification\RouteChange\Dtos\RouteChangeScanResult;
use Illuminate\Support\Carbon;

/**
 * Notifies users about routes that changed, from a scheduled scan rather than from the places that
 * write to a route.
 *
 * A source supplies the candidate subjects, their routes and recipients and the notification type;
 * this applies the guards every route-change notification shares:
 * - only changes inside the lookback window and older than the settle window are considered;
 * - a subject that notified since the source's cooldown start is skipped, and of the rest only the
 *   routes that changed after the subject's last notification count;
 * - each subject gets one message fanned out to all of its recipients, under a per-subject, per-day
 *   dedupe key.
 */
interface RouteChangeNotificationScanServiceInterface
{
    /**
     * @param RouteChangeScanResult|null $previousScan A scan of this same pass whose recipients must not hear about
     *                                                 the same route twice: a user that scan's message reached about
     *                                                 any route a message of this scan covers is left out of it.
     */
    public function scan(RouteChangeScanSourceInterface $source, Carbon $now, ?RouteChangeScanResult $previousScan = null): RouteChangeScanResult;
}
