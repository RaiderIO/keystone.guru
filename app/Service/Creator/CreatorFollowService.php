<?php

namespace App\Service\Creator;

use App\Models\Creator\CreatorFollow;
use App\Models\User;
use App\Repositories\Interfaces\Creator\CreatorFollowRepositoryInterface;
use Illuminate\Support\Collection;

class CreatorFollowService implements CreatorFollowServiceInterface
{
    public function __construct(
        private readonly CreatorFollowRepositoryInterface $creatorFollowRepository,
    ) {
    }

    public function follow(User $follower, User $creator): CreatorFollow
    {
        return $this->creatorFollowRepository->firstOrCreateFollow($follower->id, $creator->id);
    }

    public function unfollow(User $follower, User $creator): void
    {
        $this->creatorFollowRepository->deleteFollow($follower->id, $creator->id);
    }

    public function isFollowing(?User $follower, User $creator): bool
    {
        return $follower !== null && $this->creatorFollowRepository->isFollowing($follower->id, $creator->id);
    }

    /**
     * {@inheritDoc}
     */
    public function getFollows(User $follower): Collection
    {
        return $this->creatorFollowRepository->getFollowsWithCreatorForUser($follower->id);
    }
}
