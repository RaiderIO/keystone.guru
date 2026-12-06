<?php

namespace App\Console\Commands\Notification;

use App\Service\Notification\MappingVersion\MappingVersionNotificationServiceInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Runs once after every production deploy, once the release's seeded mapping versions are live.
 */
class NotifyUpgradableRouteOwners extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'notification:notifyupgradablerouteowners';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Notifies the owners of recently edited routes once per new mapping version that their routes can be upgraded.';

    public function handle(MappingVersionNotificationServiceInterface $mappingVersionNotificationService): int
    {
        $notifiedMappingVersionIds = $mappingVersionNotificationService->notifyUpgradableRouteOwners(Carbon::now());

        $this->info(sprintf('Notified route owners for %d new mapping version(s)', count($notifiedMappingVersionIds)));

        return self::SUCCESS;
    }
}
