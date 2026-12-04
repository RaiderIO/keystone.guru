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
 * Changed publicly listed routes, each its own subject, addressed to everyone who favorited it except
 * its author.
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

    public function getSubjectParamKey(): string
    {
        return 'dungeon_route_id';
    }

    public function getSuppressingType(): ?NotificationType
    {
        return null;
    }

    public function getCooldownStartsAt(Carbon $now): Carbon
    {
        return $now->copy()->subDays((int)config('keystoneguru.notifications.favorite_route_cooldown_days'));
    }

    /**
     * {@inheritDoc}
     */
    public function getCandidates(Carbon $changedAfter, Carbon $changedBefore): Collection
    {
        return $this->dungeonRouteRepository->getFavoritedPublicRoutesChangedBetween($changedAfter, $changedBefore)
            ->map(static fn(DungeonRoute $dungeonRoute): RouteChangeCandidate => new RouteChangeCandidate(
                $dungeonRoute->id,
                collect([$dungeonRoute]),
                $dungeonRoute->favorites
                    ->map(static fn(DungeonRouteFavorite $dungeonRouteFavorite): int => $dungeonRouteFavorite->user_id)
                    ->reject(static fn(int $userId): bool => $userId === $dungeonRoute->author_id)
                    ->unique()
                    ->values()
                    ->all(),
            ))
            ->values();
    }

    /**
     * {@inheritDoc}
     */
    public function getParams(RouteChangeCandidate $candidate, Collection $dungeonRoutes): array
    {
        /** @var DungeonRoute $dungeonRoute */
        $dungeonRoute = $dungeonRoutes->first();

        return [
            'dungeon_route_id' => $dungeonRoute->id,
            'title'            => $dungeonRoute->title,
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function getUrl(RouteChangeCandidate $candidate, Collection $dungeonRoutes): string
    {
        /** @var DungeonRoute $dungeonRoute */
        $dungeonRoute = $dungeonRoutes->first();

        return route('dungeonroute.view', [
            'dungeon'      => $dungeonRoute->dungeon,
            'dungeonroute' => $dungeonRoute,
            'title'        => $dungeonRoute->getTitleSlug(),
        ]);
    }
}
