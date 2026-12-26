<?php

namespace App\Console\Commands\Scheduler\Notification;

use App\Console\Commands\Scheduler\SchedulerCommand;
use App\Service\Notification\AdFreeGiveaway\AdFreeGiveawayNotificationServiceInterface;

class ScanAdFreeGiveaways extends SchedulerCommand
{
    protected $signature = 'notification:scanadfreegiveaways';

    protected $description = 'Notifies the receivers of ad-free giveaways that have paused, or are active again, since the giver lost or regained the benefit.';

    public function handle(AdFreeGiveawayNotificationServiceInterface $adFreeGiveawayNotificationService): int
    {
        return $this->trackTime(function () use ($adFreeGiveawayNotificationService): void {
            $this->info(sprintf('Sent notifications for %d ad-free giveaway(s)', $adFreeGiveawayNotificationService->notifyChanges(now())));
        });
    }
}
