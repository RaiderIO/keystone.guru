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
use UnexpectedValueException;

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
            ->filter(static fn(DungeonRoute $dungeonRoute): bool => $dungeonRoute->author !== null)
            ->groupBy('author_id');

        $followedAtByCreatorUserId = $this->creatorFollowRepository->getFollowedAtByCreatorUserId(
            $dungeonRoutesByAuthorId->keys()->map(static fn($authorId): int => (int)$authorId)->all(),
        );

        return $dungeonRoutesByAuthorId
            ->map(static function (Collection $dungeonRoutes, int $authorId) use ($followedAtByCreatorUserId): RouteChangeCandidate {
                $followedAtByUserId = $followedAtByCreatorUserId[$authorId] ?? [];
                unset($followedAtByUserId[$authorId]);

                return new RouteChangeCandidate(
                    $authorId,
                    $dungeonRoutes->values(),
                    array_keys($followedAtByUserId),
                    array_filter($followedAtByUserId, static fn(?Carbon $followedAt): bool => $followedAt !== null),
                );
            })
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

        return $dungeonRoute->author
            ?? throw new UnexpectedValueException(sprintf('Followed-creator route %d has no author', $dungeonRoute->id));
    }
}
