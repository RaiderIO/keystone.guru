<?php

namespace App\Service\Notification\RouteChange;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Notification\Enums\NotificationType;
use App\Repositories\Interfaces\Notification\NotificationMessageRepositoryInterface;
use App\Service\Notification\NotificationServiceInterface;
use Illuminate\Support\Carbon;

class RouteChangeNotificationScanService implements RouteChangeNotificationScanServiceInterface
{
    public function __construct(
        private readonly NotificationServiceInterface           $notificationService,
        private readonly NotificationMessageRepositoryInterface $notificationMessageRepository,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function scan(RouteChangeScanSourceInterface $source, Carbon $now): int
    {
        $cooldownStartsAt = $now->copy()->subDays($source->getCooldownDays());
        $changedBefore    = $now->copy()->subMinutes((int)config('keystoneguru.notifications.route_change_settle_minutes'));
        // A change made right after a notification is held back by the cooldown, so it must still be in
        // the window once the cooldown ends
        $changedAfter = $cooldownStartsAt->copy()->subHours((int)config('keystoneguru.notifications.route_change_lookback_hours'));

        $candidates = $source->getCandidates($changedAfter, $changedBefore);
        if ($candidates->isEmpty()) {
            return 0;
        }

        $type               = $source->getType();
        $lastNotifiedAtById = $this->notificationMessageRepository->getLastCreatedAtByDungeonRouteId($type, $changedAfter);

        $notifiedRouteCount = 0;
        foreach ($candidates as $candidate) {
            $dungeonRoute   = $candidate->dungeonRoute;
            $lastNotifiedAt = $lastNotifiedAtById[$dungeonRoute->id] ?? null;

            if ($candidate->recipientUserIds === [] || $this->isAlreadyNotified($dungeonRoute, $lastNotifiedAt, $cooldownStartsAt)) {
                continue;
            }

            $this->notificationService->notifyUsers(
                $candidate->recipientUserIds,
                $type,
                [
                    'dungeon_route_id' => $dungeonRoute->id,
                    'title'            => $dungeonRoute->title,
                ],
                route('dungeonroute.view', [
                    'dungeon'      => $dungeonRoute->dungeon,
                    'dungeonroute' => $dungeonRoute,
                    'title'        => $dungeonRoute->getTitleSlug(),
                ]),
                $this->getDedupeKey($type, $dungeonRoute->id, $now),
            );

            $notifiedRouteCount++;
        }

        return $notifiedRouteCount;
    }

    /**
     * Whether the route notified inside the cooldown, or notified after its latest change, which the
     * window reaching back past the cooldown would otherwise announce a second time.
     */
    private function isAlreadyNotified(DungeonRoute $dungeonRoute, ?Carbon $lastNotifiedAt, Carbon $cooldownStartsAt): bool
    {
        return $lastNotifiedAt !== null
            && ($lastNotifiedAt->greaterThanOrEqualTo($cooldownStartsAt) || $lastNotifiedAt->greaterThanOrEqualTo($dungeonRoute->content_updated_at));
    }

    private function getDedupeKey(NotificationType $type, int $dungeonRouteId, Carbon $now): string
    {
        return sprintf('%s:%d:%s', $type->value, $dungeonRouteId, $now->format('Y-m-d'));
    }
}
