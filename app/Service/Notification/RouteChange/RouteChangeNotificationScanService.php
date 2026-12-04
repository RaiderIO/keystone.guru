<?php

namespace App\Service\Notification\RouteChange;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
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
        private readonly NotificationServiceInterface           $notificationService,
        private readonly NotificationMessageRepositoryInterface $notificationMessageRepository,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function scan(RouteChangeScanSourceInterface $source, Carbon $now): int
    {
        $settleMinutes = (int)config('keystoneguru.notifications.route_change_settle_minutes');
        $changedBefore = $now->copy()->subMinutes($settleMinutes);
        $changedAfter  = $now->copy()->subHours((int)config('keystoneguru.notifications.route_change_lookback_hours'));

        $candidates = $source->getCandidates($changedAfter, $changedBefore);
        if ($candidates->isEmpty()) {
            return 0;
        }

        $type              = $source->getType();
        $cooldownStartsAt  = $source->getCooldownStartsAt($now);
        $latestBySubjectId = $this->notificationMessageRepository->getLatestBySubjectId(
            $type,
            $source->getSubjectParamKey(),
            $cooldownStartsAt->lessThan($changedAfter) ? $cooldownStartsAt : $changedAfter,
        );
        $suppressedUserIdsByDungeonRouteId = $this->getSuppressedUserIdsByDungeonRouteId($source, $candidates);

        $notifiedSubjectCount = 0;
        foreach ($candidates as $candidate) {
            $latestNotificationMessage = $latestBySubjectId[$candidate->subjectId] ?? null;
            if ($latestNotificationMessage?->created_at->greaterThanOrEqualTo($cooldownStartsAt)) {
                continue;
            }

            $coveredUntil  = $latestNotificationMessage === null ? null : $this->getCoveredUntil($latestNotificationMessage, $settleMinutes);
            $dungeonRoutes = $candidate->dungeonRoutes
                ->filter(static fn(DungeonRoute $dungeonRoute): bool => $coveredUntil === null || $dungeonRoute->content_updated_at->greaterThanOrEqualTo($coveredUntil))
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
                $this->getDedupeKey($type, $candidate->subjectId, $now),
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
     * @param  Collection<int, RouteChangeCandidate> $candidates
     * @return array<int, array<int, true>>          Keyed by dungeon route id, then user id.
     */
    private function getSuppressedUserIdsByDungeonRouteId(RouteChangeScanSourceInterface $source, Collection $candidates): array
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

        return array_map(
            static fn(array $userIds): array => array_fill_keys($userIds, true),
            $this->notificationMessageRepository->getRecipientUserIdsOfCurrentChange($suppressingType, $changedAtByDungeonRouteId),
        );
    }

    private function getDedupeKey(NotificationType $type, int $subjectId, Carbon $now): string
    {
        return sprintf('%s:%d:%s', $type->value, $subjectId, $now->format('Y-m-d'));
    }
}
