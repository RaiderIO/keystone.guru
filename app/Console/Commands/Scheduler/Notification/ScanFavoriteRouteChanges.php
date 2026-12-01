<?php

namespace App\Console\Commands\Scheduler\Notification;

use App\Console\Commands\Scheduler\SchedulerCommand;
use App\Service\Notification\RouteChange\FavoriteRouteChangeScanSource;
use App\Service\Notification\RouteChange\RouteChangeNotificationScanServiceInterface;
use Exception;

class ScanFavoriteRouteChanges extends SchedulerCommand
{
    protected $signature = 'notification:scanfavoriteroutechanges';

    protected $description = 'Notifies users about recent changes to publicly listed routes they favorited.';

    /**
     * @throws Exception
     */
    public function handle(
        RouteChangeNotificationScanServiceInterface $routeChangeNotificationScanService,
        FavoriteRouteChangeScanSource               $favoriteRouteChangeScanSource,
    ): int {
        return $this->trackTime(function () use ($routeChangeNotificationScanService, $favoriteRouteChangeScanSource) {
            $notifiedRouteCount = $routeChangeNotificationScanService->scan($favoriteRouteChangeScanSource, now());

            $this->info(sprintf('Sent change notifications for %d favorited route(s)', $notifiedRouteCount));
        });
    }
}
