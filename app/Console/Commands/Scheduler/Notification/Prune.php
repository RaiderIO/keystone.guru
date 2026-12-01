<?php

namespace App\Console\Commands\Scheduler\Notification;

use App\Console\Commands\Scheduler\SchedulerCommand;
use App\Service\Notification\NotificationServiceInterface;
use Illuminate\Support\Carbon;

class Prune extends SchedulerCommand
{
    protected $signature = 'notifications:prune';

    protected $description = 'Deletes expired notifications, the deliveries and read markers left without a notification, and old delivered notifications past the configured retention';

    public function handle(NotificationServiceInterface $notificationService): int
    {
        return $this->trackTime(function () use ($notificationService): void {
            $readRetentionDays   = (int)config('keystoneguru.notifications.read_retention_days');
            $unreadRetentionDays = (int)config('keystoneguru.notifications.unread_retention_days');

            $result = $notificationService->prune(Carbon::now(), $readRetentionDays, $unreadRetentionDays);

            $this->info(sprintf(
                'Pruned %d expired notification messages, %d orphaned deliveries, %d orphaned global read markers, %d deliveries read more than %d days ago and %d unread deliveries older than %d days.',
                $result->expiredMessages,
                $result->orphanedDeliveries,
                $result->orphanedGlobalReads,
                $result->readDeliveries,
                $readRetentionDays,
                $result->unreadDeliveries,
                $unreadRetentionDays,
            ));
        });
    }
}
