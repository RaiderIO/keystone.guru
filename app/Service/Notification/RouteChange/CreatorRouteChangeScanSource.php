<?php

namespace App\Service\Notification\RouteChange;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Notification\Enums\NotificationType;
use App\Models\User;
use App\Repositories\Interfaces\Creator\CreatorFollowRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Service\Notification\RouteChange\Dtos\RouteChangeCandidate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Changed publicly listed routes grouped by their author: each creator is one subject, addressed to
 * everyone following them, and notifies at most once per calendar day however many routes changed.
 */
class CreatorRouteChangeScanSource implements RouteChangeScanSourceInterface
{
    public function __construct(
        private readonly DungeonRouteRepositoryInterface  $dungeonRouteRepository,
        private readonly CreatorFollowRepositoryInterface $creatorFollowRepository,
    ) {
    }

    public function getType(): NotificationType
    {
        return NotificationType::CreatorRouteChanged;
    }

    public function getSubjectParamKey(): string
    {
        return 'creator_user_id';
    }

    public function getSuppressingType(): ?NotificationType
    {
        return NotificationType::FavoriteRouteChanged;
    }

    public function getCooldownStartsAt(Carbon $now): Carbon
    {
        return $now->copy()->startOfDay();
    }

    /**
     * {@inheritDoc}
     */
    public function getCandidates(Carbon $changedAfter, Carbon $changedBefore): Collection
    {
        $dungeonRoutesByAuthorId = $this->dungeonRouteRepository->getFollowedCreatorPublicRoutesChangedBetween($changedAfter, $changedBefore)
            ->groupBy('author_id');

        $followerUserIdsByCreatorUserId = $this->creatorFollowRepository->getFollowerUserIdsByCreatorUserId(
            $dungeonRoutesByAuthorId->keys()->map(static fn($authorId): int => (int)$authorId)->all(),
        );

        return $dungeonRoutesByAuthorId
            ->map(static fn(Collection $dungeonRoutes, int $authorId): RouteChangeCandidate => new RouteChangeCandidate(
                $authorId,
                $dungeonRoutes->values(),
                collect($followerUserIdsByCreatorUserId[$authorId] ?? [])
                    ->reject(static fn(int $userId): bool => $userId === $authorId)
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
        return [
            'creator_user_id' => $candidate->subjectId,
            'name'            => $this->getCreator($dungeonRoutes)->name,
            'route_count'     => $dungeonRoutes->count(),
        ];
    }

    /**
     * {@inheritDoc}
     */
    public function getUrl(RouteChangeCandidate $candidate, Collection $dungeonRoutes): string
    {
        return route('profile.view', ['user' => $this->getCreator($dungeonRoutes)]);
    }

    /**
     * @param Collection<int, DungeonRoute> $dungeonRoutes
     */
    private function getCreator(Collection $dungeonRoutes): User
    {
        /** @var DungeonRoute $dungeonRoute */
        $dungeonRoute = $dungeonRoutes->first();

        return $dungeonRoute->author;
    }
}
