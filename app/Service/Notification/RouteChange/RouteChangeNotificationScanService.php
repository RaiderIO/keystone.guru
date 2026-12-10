<?php

namespace App\Service\Notification\RouteChange;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteFavoriteRepositoryInterface;
use App\Repositories\Interfaces\Notification\NotificationMessageRepositoryInterface;
use App\Service\Notification\NotificationServiceInterface;
use App\Service\Notification\RouteChange\Dtos\RouteChangeCandidate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class RouteChangeNotificationScanService implements RouteChangeNotificationScanServiceInterface
{
    /** The message param holding the settle cutoff the message was sent under. */
    private const string PARAM_CHANGED_BEFORE = 'changed_before';

    public function __construct(
        private readonly NotificationServiceInterface            $notificationService,
        private readonly NotificationMessageRepositoryInterface  $notificationMessageRepository,
        private readonly DungeonRouteFavoriteRepositoryInterface $dungeonRouteFavoriteRepository,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function scan(RouteChangeScanSourceInterface $source, Carbon $now): int
    {
        $settleMinutes    = (int)config('keystoneguru.notifications.route_change_settle_minutes');
        $changedBefore    = $now->copy()->subMinutes($settleMinutes);
        $cooldownStartsAt = $source->getCooldownStartsAt($now);
        // Reaching back over the cooldown keeps a change made while the subject was cooling down in the window once it ends
        $changedAfter = $cooldownStartsAt->copy()->subHours((int)config('keystoneguru.notifications.route_change_lookback_hours'));

        $candidates = $source->getCandidates($changedAfter, $changedBefore);
        if ($candidates->isEmpty()) {
            return 0;
        }

        $type              = $source->getType();
        $latestBySubjectId = $this->notificationMessageRepository->getLatestBySubjectId(
            $type,
            $source->getSubjectParamKey(),
            $changedAfter,
            true,
        );
        $suppressedUserIdsByDungeonRouteId = $this->getSuppressedUserIdsByDungeonRouteId($source, $candidates, $settleMinutes);
        $pendingDedupeKeyBySubjectId       = $this->notificationMessageRepository->getPendingDedupeKeyBySubjectId($type, $source->getSubjectParamKey(), $changedAfter);

        $notifiedSubjectCount = 0;
        foreach ($candidates as $candidate) {
            $latestNotificationMessage = $latestBySubjectId[$candidate->subjectId] ?? null;
            if ($latestNotificationMessage?->delivered_at?->greaterThanOrEqualTo($cooldownStartsAt)) {
                continue;
            }

            $coveredUntil  = $latestNotificationMessage === null ? null : $this->getCoveredUntil($latestNotificationMessage, $settleMinutes);
            $dungeonRoutes = $candidate->dungeonRoutes
                ->filter(static fn(DungeonRoute $dungeonRoute): bool => $coveredUntil === null || $dungeonRoute->content_updated_at?->greaterThanOrEqualTo($coveredUntil) === true)
                ->values();
            if ($dungeonRoutes->isEmpty()) {
                continue;
            }

            $recipientUserIds = array_values(array_filter(
                $candidate->recipientUserIds,
                fn(int $userId): bool => $this->hasRouteNewTo(
                    $userId,
                    $candidate->recipientSinceByUserId[$userId] ?? null,
                    $dungeonRoutes,
                    $suppressedUserIdsByDungeonRouteId,
                ),
            ));
            if ($recipientUserIds === []) {
                continue;
            }

            $this->notificationService->notifyUsers(
                $recipientUserIds,
                $type,
                [
                    ...$source->getParams($candidate, $dungeonRoutes),
                    self::PARAM_CHANGED_BEFORE => $changedBefore->toIso8601String(),
                ],
                $source->getUrl($candidate, $dungeonRoutes),
                $pendingDedupeKeyBySubjectId[$candidate->subjectId] ?? $this->getDedupeKey($type, $candidate->subjectId, $now),
            );

            $notifiedSubjectCount++;
        }

        return $notifiedSubjectCount;
    }

    /**
     * The settle cutoff a message was sent under: every change before it was either announced or
     * already covered, every change at or after it was not seen yet. A message without the param
     * was created by a scan that ran right then, so its cutoff lies one settle window earlier.
     */
    private function getCoveredUntil(NotificationMessage $notificationMessage, int $settleMinutes): Carbon
    {
        $changedBefore = $notificationMessage->params[self::PARAM_CHANGED_BEFORE] ?? null;

        return is_string($changedBefore) ?
            Carbon::parse($changedBefore) :
            $notificationMessage->created_at->copy()->subMinutes($settleMinutes);
    }

    /**
     * Whether the message covering $dungeonRoutes tells the user about at least one change they have not
     * heard of: one made at or after $since, and not already announced to them through the suppressing type.
     *
     * @param Collection<int, DungeonRoute> $dungeonRoutes
     * @param array<int, array<int, true>>  $suppressedUserIdsByDungeonRouteId Keyed by dungeon route id, then user id.
     */
    private function hasRouteNewTo(int $userId, ?Carbon $since, Collection $dungeonRoutes, array $suppressedUserIdsByDungeonRouteId): bool
    {
        return $dungeonRoutes->contains(static fn(DungeonRoute $dungeonRoute): bool => !isset($suppressedUserIdsByDungeonRouteId[$dungeonRoute->id][$userId])
            && ($since === null || $dungeonRoute->content_updated_at?->greaterThanOrEqualTo($since) === true));
    }

    /**
     * Who a message of the suppressing type already covers each route's current change for. That is
     * read from the message and the route's favorites rather than from its deliveries, which a large
     * audience only gets once the queued fan-out has run. A user who favorited the route after that
     * message favorited it after the change, so they have seen it too.
     *
     * @param  Collection<int, RouteChangeCandidate> $candidates
     * @return array<int, array<int, true>>          Keyed by dungeon route id, then user id.
     */
    private function getSuppressedUserIdsByDungeonRouteId(RouteChangeScanSourceInterface $source, Collection $candidates, int $settleMinutes): array
    {
        $suppressingType = $source->getSuppressingType();
        if ($suppressingType === null) {
            return [];
        }

        $changedAtByDungeonRouteId = [];
        foreach ($candidates as $candidate) {
            foreach ($candidate->dungeonRoutes as $dungeonRoute) {
                $changedAtByDungeonRouteId[$dungeonRoute->id] = $dungeonRoute->content_updated_at;
            }
        }

        /** @var Carbon $earliestChangedAt */
        $earliestChangedAt      = collect($changedAtByDungeonRouteId)->min();
        $latestByDungeonRouteId = $this->notificationMessageRepository->getLatestBySubjectId($suppressingType, 'dungeon_route_id', $earliestChangedAt);

        $coveringByDungeonRouteId = [];
        foreach ($latestByDungeonRouteId as $dungeonRouteId => $notificationMessage) {
            $changedAt = $changedAtByDungeonRouteId[$dungeonRouteId] ?? null;
            if ($changedAt !== null && $this->getCoveredUntil($notificationMessage, $settleMinutes)->greaterThan($changedAt)) {
                $coveringByDungeonRouteId[$dungeonRouteId] = $notificationMessage;
            }
        }

        $favoriteUserIdsByDungeonRouteId   = $this->dungeonRouteFavoriteRepository->getUserIdsByDungeonRouteId(array_keys($coveringByDungeonRouteId));
        $suppressedUserIdsByDungeonRouteId = [];
        foreach ($coveringByDungeonRouteId as $dungeonRouteId => $notificationMessage) {
            $suppressedUserIdsByDungeonRouteId[$dungeonRouteId] = array_fill_keys(
                $this->notificationService->getDeliverableUserIds($notificationMessage, $favoriteUserIdsByDungeonRouteId[$dungeonRouteId] ?? []),
                true,
            );
        }

        return $suppressedUserIdsByDungeonRouteId;
    }

    private function getDedupeKey(NotificationType $type, int $subjectId, Carbon $now): string
    {
        return sprintf('%s:%d:%s', $type->value, $subjectId, $now->format('Y-m-d'));
    }
}
