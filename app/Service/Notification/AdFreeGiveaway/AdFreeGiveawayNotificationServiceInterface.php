<?php

namespace App\Service\Notification\AdFreeGiveaway;

use Illuminate\Support\Carbon;

/**
 * Tells the receiver of an ad-free giveaway that it has paused, and that it is active again.
 */
interface AdFreeGiveawayNotificationServiceInterface
{
    /**
     * Compares every giveaway with the state it last had for long enough to count, and notifies the receivers of those
     * that have been in the other state for the settle period. A giveaway seen for the first time only has its state
     * recorded. A receiver who is ad-free another way is not notified, since nothing changes for them. A giveaway that
     * fails does not keep the others from being compared: the first failure is thrown once all had their turn.
     *
     * @return int The number of giveaways a notification was sent for.
     */
    public function notifyChanges(Carbon $now): int;
}
