<?php

namespace App\Service\Notification\FavoriteRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteFavorite;
use App\Models\Notification\Enums\FavoriteRouteUnavailableReason;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Models\PublishedState;
use App\Models\User;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteFavoriteRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\Notification\NotificationMessageRepositoryInterface;
use App\Repositories\Interfaces\TeamUserRepositoryInterface;
use App\Service\Notification\NotificationServiceInterface;
use Illuminate\Support\Carbon;

class FavoriteRouteUnavailableNotificationService implements FavoriteRouteUnavailableNotificationServiceInterface
{
    public function __construct(
        private readonly NotificationServiceInterface            $notificationService,
        private readonly NotificationMessageRepositoryInterface  $notificationMessageRepository,
        private readonly DungeonRouteRepositoryInterface         $dungeonRouteRepository,
        private readonly DungeonRouteFavoriteRepositoryInterface $dungeonRouteFavoriteRepository,
        private readonly TeamUserRepositoryInterface             $teamUserRepository,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function notifyDeleted(DungeonRoute $dungeonRoute, ?User $deletedBy): ?NotificationMessage
    {
        if ($dungeonRoute->expires_at !== null || (bool)$dungeonRoute->demo) {
            return null;
        }

        $favoriterUserIds = $this->dungeonRouteFavoriteRepository->getUserIdsByDungeonRouteId([$dungeonRoute->id])[$dungeonRoute->id] ?? [];

        $isOpenToAnyone = in_array((int)$dungeonRoute->published_state_id, DungeonRoute::OPEN_TO_ANYONE_PUBLISHED_STATE_IDS, true)
            || $this->isUnpublishNoticePending($dungeonRoute);

        if (!$isOpenToAnyone) {
            if (!$this->isSharedWithTeam($dungeonRoute)) {
                return null;
            }

            $favoriterUserIds = array_intersect($favoriterUserIds, $this->teamUserRepository->getUserIdsByTeamId((int)$dungeonRoute->team_id));
        }

        $recipientUserIds = $this->withoutUsers($favoriterUserIds, [$dungeonRoute->author_id, $deletedBy?->id]);
        if ($recipientUserIds === []) {
            return null;
        }

        return $this->notify(
            $dungeonRoute,
            $recipientUserIds,
            FavoriteRouteUnavailableReason::Deleted,
            sprintf('%s:%d:%s', NotificationType::FavoriteRouteUnavailable->value, $dungeonRoute->id, FavoriteRouteUnavailableReason::Deleted->value),
        );
    }

    /**
     * {@inheritDoc}
     */
    public function notifyMadePrivate(Carbon $now): int
    {
        $madePrivateBefore = $now->copy()->subMinutes((int)config('keystoneguru.notifications.route_change_settle_minutes'));
        $madePrivateAfter  = $this->getLookbackStartsAt($now);

        $notifiedRouteCount = 0;
        foreach ($this->dungeonRouteRepository->getFavoritedRoutesMadePrivateBetween($madePrivateAfter, $madePrivateBefore) as $dungeonRoute) {
            /** @var Carbon $madePrivateAt */
            $madePrivateAt = $dungeonRoute->made_private_at;
            $dedupeKey     = $this->getUnpublishedDedupeKey($dungeonRoute->id, $madePrivateAt);

            // Every run inside the lookback sees the route again; it is announced once per day it was made private
            if ($this->notificationMessageRepository->findByDedupeKey($dedupeKey) !== null) {
                continue;
            }

            $favoriterUserIds = $dungeonRoute->favorites
                ->map(static fn(DungeonRouteFavorite $dungeonRouteFavorite): int => $dungeonRouteFavorite->user_id)
                ->all();

            if ($this->isSharedWithTeam($dungeonRoute)) {
                $favoriterUserIds = array_diff($favoriterUserIds, $this->teamUserRepository->getUserIdsByTeamId((int)$dungeonRoute->team_id));
            }

            $recipientUserIds = $this->withoutUsers($favoriterUserIds, [$dungeonRoute->author_id]);
            if ($recipientUserIds === []) {
                continue;
            }

            $this->notify($dungeonRoute, $recipientUserIds, FavoriteRouteUnavailableReason::Unpublished, $dedupeKey);

            $notifiedRouteCount++;
        }

        return $notifiedRouteCount;
    }

    /**
     * @param array<int, int> $recipientUserIds
     */
    private function notify(
        DungeonRoute                   $dungeonRoute,
        array                          $recipientUserIds,
        FavoriteRouteUnavailableReason $reason,
        string                         $dedupeKey,
    ): NotificationMessage {
        return $this->notificationService->notifyUsers(
            $recipientUserIds,
            NotificationType::FavoriteRouteUnavailable,
            [
                'dungeon_route_id' => $dungeonRoute->id,
                'title'            => $dungeonRoute->title,
                'reason'           => $reason->value,
            ],
            null,
            $dedupeKey,
        );
    }

    private function isSharedWithTeam(DungeonRoute $dungeonRoute): bool
    {
        return (int)$dungeonRoute->published_state_id === PublishedState::ALL[PublishedState::TEAM] && $dungeonRoute->team_id !== null;
    }

    /**
     * @param  array<int, int>      $userIds
     * @param  array<int, int|null> $excludedUserIds
     * @return array<int, int>
     */
    private function withoutUsers(array $userIds, array $excludedUserIds): array
    {
        return array_values(array_unique(array_diff($userIds, array_filter($excludedUserIds, static fn(?int $userId): bool => $userId !== null))));
    }

    /**
     * Whether the scan would still announce the route's last unpublish: it lies inside the scan's lookback and no
     * notice went out for it yet. Deleting the route takes it out of the scan, so the delete has to tell those favoriters.
     */
    private function isUnpublishNoticePending(DungeonRoute $dungeonRoute): bool
    {
        $madePrivateAt = $dungeonRoute->made_private_at;
        if ($madePrivateAt === null || $madePrivateAt->lessThan($this->getLookbackStartsAt(now()))) {
            return false;
        }

        return $this->notificationMessageRepository->findByDedupeKey($this->getUnpublishedDedupeKey($dungeonRoute->id, $madePrivateAt)) === null;
    }

    private function getUnpublishedDedupeKey(int $dungeonRouteId, Carbon $madePrivateAt): string
    {
        return sprintf(
            '%s:%d:%s:%s',
            NotificationType::FavoriteRouteUnavailable->value,
            $dungeonRouteId,
            FavoriteRouteUnavailableReason::Unpublished->value,
            $madePrivateAt->format('Y-m-d'),
        );
    }

    private function getLookbackStartsAt(Carbon $now): Carbon
    {
        return $now->copy()->subHours((int)config('keystoneguru.notifications.route_change_lookback_hours'));
    }
}
