<?php

namespace App\Service\Notification\RouteChange;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Notification\Enums\NotificationType;
use App\Repositories\Interfaces\Notification\NotificationMessageRepositoryInterface;
use App\Service\Notification\NotificationServiceInterface;
use App\Service\Notification\RouteChange\Dtos\RouteChangeScanResult;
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
    public function scan(RouteChangeScanSourceInterface $source, Carbon $now, ?RouteChangeScanResult $previousScan = null): RouteChangeScanResult
    {
        $type          = $source->getType();
        $changedBefore = $now->copy()->subMinutes((int)config('keystoneguru.notifications.route_change_settle_minutes'));
        $changedAfter  = $now->copy()->subHours((int)config('keystoneguru.notifications.route_change_lookback_hours'));

        $candidates = $source->getCandidates($changedAfter, $changedBefore);
        if ($candidates->isEmpty()) {
            return new RouteChangeScanResult($type, 0, []);
        }

        $cooldownStartsAt          = $source->getCooldownStartsAt($now);
        $lastNotifiedAtBySubjectId = $this->notificationMessageRepository->getLastCreatedAtBySubjectId(
            $type,
            $source->getSubjectParamKey(),
            $cooldownStartsAt->lessThan($changedAfter) ? $cooldownStartsAt : $changedAfter,
        );

        $notifiedSubjectCount             = 0;
        $recipientUserIdsByDungeonRouteId = [];
        foreach ($candidates as $candidate) {
            $lastNotifiedAt = $lastNotifiedAtBySubjectId[$candidate->subjectId] ?? null;
            if ($lastNotifiedAt !== null && $lastNotifiedAt->greaterThanOrEqualTo($cooldownStartsAt)) {
                continue;
            }

            // A cooldown shorter than the lookback would otherwise announce the same change a second time
            $dungeonRoutes = $candidate->dungeonRoutes
                ->filter(static fn(DungeonRoute $dungeonRoute): bool => $lastNotifiedAt === null || $dungeonRoute->updated_at->greaterThan($lastNotifiedAt))
                ->values();
            if ($dungeonRoutes->isEmpty()) {
                continue;
            }

            /** @var array<int, int> $dungeonRouteIds */
            $dungeonRouteIds  = $dungeonRoutes->pluck('id')->all();
            $recipientUserIds = $this->withoutPreviouslyReached($candidate->recipientUserIds, $dungeonRouteIds, $previousScan);
            if ($recipientUserIds === []) {
                continue;
            }

            $this->notificationService->notifyUsers(
                $recipientUserIds,
                $type,
                $source->getParams($candidate, $dungeonRoutes),
                $source->getUrl($candidate, $dungeonRoutes),
                $this->getDedupeKey($type, $candidate->subjectId, $now),
            );

            foreach ($dungeonRouteIds as $dungeonRouteId) {
                $recipientUserIdsByDungeonRouteId[$dungeonRouteId] = [
                    ...($recipientUserIdsByDungeonRouteId[$dungeonRouteId] ?? []),
                    ...$recipientUserIds,
                ];
            }

            $notifiedSubjectCount++;
        }

        return new RouteChangeScanResult($type, $notifiedSubjectCount, $recipientUserIdsByDungeonRouteId);
    }

    /**
     * Drops the users whom the previous scan's message actually reached - after their preferences -
     * about any of these routes.
     *
     * @param  array<int, int> $recipientUserIds
     * @param  array<int, int> $dungeonRouteIds
     * @return array<int, int>
     */
    private function withoutPreviouslyReached(array $recipientUserIds, array $dungeonRouteIds, ?RouteChangeScanResult $previousScan): array
    {
        if ($previousScan === null) {
            return $recipientUserIds;
        }

        $previouslyAddressedUserIds = array_values(array_intersect($recipientUserIds, $previousScan->getRecipientUserIds($dungeonRouteIds)));
        if ($previouslyAddressedUserIds === []) {
            return $recipientUserIds;
        }

        return array_values(array_diff(
            $recipientUserIds,
            $this->notificationService->getReachableUserIds($previousScan->type, $previouslyAddressedUserIds),
        ));
    }

    private function getDedupeKey(NotificationType $type, int $subjectId, Carbon $now): string
    {
        return sprintf('%s:%d:%s', $type->value, $subjectId, $now->format('Y-m-d'));
    }
}
