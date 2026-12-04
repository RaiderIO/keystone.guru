<?php

namespace App\Service\Notification\RouteChange;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteFavorite;
use App\Models\Notification\Enums\NotificationType;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Service\Notification\RouteChange\Dtos\RouteChangeCandidate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Changed publicly listed routes, each addressed to everyone who favorited it before its latest change,
 * except its author.
 */
class FavoriteRouteChangeScanSource implements RouteChangeScanSourceInterface
{
    public function __construct(
        private readonly DungeonRouteRepositoryInterface $dungeonRouteRepository,
    ) {
    }

    public function getType(): NotificationType
    {
        return NotificationType::FavoriteRouteChanged;
    }

    public function getCooldownDays(): int
    {
        return (int)config('keystoneguru.notifications.favorite_route_cooldown_days');
    }

    /**
     * {@inheritDoc}
     */
    public function getCandidates(Carbon $changedAfter, Carbon $changedBefore): Collection
    {
        return $this->dungeonRouteRepository->getFavoritedPublicRoutesChangedBetween($changedAfter, $changedBefore)
            ->map(static fn(DungeonRoute $dungeonRoute): RouteChangeCandidate => new RouteChangeCandidate(
                $dungeonRoute,
                $dungeonRoute->favorites
                    ->filter(static fn(DungeonRouteFavorite $dungeonRouteFavorite): bool => $dungeonRouteFavorite->created_at === null
                        || $dungeonRouteFavorite->created_at->lessThan($dungeonRoute->content_updated_at))
                    ->map(static fn(DungeonRouteFavorite $dungeonRouteFavorite): int => $dungeonRouteFavorite->user_id)
                    ->reject(static fn(int $userId): bool => $userId === $dungeonRoute->author_id)
                    ->unique()
                    ->values()
                    ->all(),
            ))
            ->values();
    }
}
