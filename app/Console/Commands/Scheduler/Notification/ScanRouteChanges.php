<?php

namespace App\Console\Commands\Scheduler\Notification;

use App\Console\Commands\Scheduler\SchedulerCommand;
use App\Service\Notification\RouteChange\CreatorRouteChangeScanSource;
use App\Service\Notification\RouteChange\FavoriteRouteChangeScanSource;
use App\Service\Notification\RouteChange\RouteChangeNotificationScanServiceInterface;
use Exception;

class ScanRouteChanges extends SchedulerCommand
{
    protected $signature = 'notification:scanroutechanges';

    protected $description = 'Notifies users about recent changes to publicly listed routes they favorited, or whose creator they follow.';

    /**
     * The favorites scan runs first, so a follower it tells about one of a creator's routes is left
     * out of that creator's message in the same pass.
     *
     * @throws Exception
     */
    public function handle(
        RouteChangeNotificationScanServiceInterface $routeChangeNotificationScanService,
        FavoriteRouteChangeScanSource               $favoriteRouteChangeScanSource,
        CreatorRouteChangeScanSource                $creatorRouteChangeScanSource,
    ): int {
        return $this->trackTime(function () use ($routeChangeNotificationScanService, $favoriteRouteChangeScanSource, $creatorRouteChangeScanSource) {
            $now = now();

            $notifiedRouteCount   = $routeChangeNotificationScanService->scan($favoriteRouteChangeScanSource, $now);
            $notifiedCreatorCount = $routeChangeNotificationScanService->scan($creatorRouteChangeScanSource, $now);

            $this->info(sprintf('Sent change notifications for %d favorited route(s)', $notifiedRouteCount));
            $this->info(sprintf('Sent change notifications for %d followed creator(s)', $notifiedCreatorCount));
        });
    }
}
