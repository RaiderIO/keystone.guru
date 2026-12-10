<?php

namespace App\Console\Commands\Scheduler\Notification;

use App\Console\Commands\Scheduler\SchedulerCommand;
use App\Service\Notification\FavoriteRoute\FavoriteRouteUnavailableNotificationServiceInterface;
use App\Service\Notification\RouteChange\CreatorRouteChangeScanSource;
use App\Service\Notification\RouteChange\FavoriteRouteChangeScanSource;
use App\Service\Notification\RouteChange\RouteChangeNotificationScanServiceInterface;
use Exception;

class ScanRouteChanges extends SchedulerCommand
{
    protected $signature = 'notification:scanroutechanges';

    protected $description = 'Notifies users about recent changes to publicly listed routes they favorited, or whose creator they follow, and about favorited routes they can no longer open since they were unpublished.';

    /**
     * The favorites scan runs first, so a follower it tells about one of a creator's routes is left
     * out of that creator's message in the same pass.
     *
     * @throws Exception
     */
    public function handle(
        RouteChangeNotificationScanServiceInterface          $routeChangeNotificationScanService,
        FavoriteRouteChangeScanSource                        $favoriteRouteChangeScanSource,
        CreatorRouteChangeScanSource                         $creatorRouteChangeScanSource,
        FavoriteRouteUnavailableNotificationServiceInterface $favoriteRouteUnavailableNotificationService,
    ): int {
        return $this->trackTime(function () use ($routeChangeNotificationScanService, $favoriteRouteChangeScanSource, $creatorRouteChangeScanSource, $favoriteRouteUnavailableNotificationService) {
            $now = now();

            $notifiedRouteCount   = $routeChangeNotificationScanService->scan($favoriteRouteChangeScanSource, $now);
            $notifiedCreatorCount = $routeChangeNotificationScanService->scan($creatorRouteChangeScanSource, $now);
            $madePrivateCount     = $favoriteRouteUnavailableNotificationService->notifyMadePrivate($now);

            $this->info(sprintf('Sent change notifications for %d favorited route(s)', $notifiedRouteCount));
            $this->info(sprintf('Sent change notifications for %d followed creator(s)', $notifiedCreatorCount));
            $this->info(sprintf('Sent unpublished notifications for %d favorited route(s)', $madePrivateCount));
        });
    }
}
