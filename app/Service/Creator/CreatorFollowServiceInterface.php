<?php

namespace App\Service\Creator;

use App\Models\Creator\CreatorFollow;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Users following creators. Whether a user may follow a given creator is the caller's to decide.
 */
interface CreatorFollowServiceInterface
{
    /**
     * Makes $follower follow $creator; following a creator twice keeps the one follow.
     */
    public function follow(User $follower, User $creator): CreatorFollow;

    /**
     * Makes $follower stop following $creator; a no-op when they did not follow them.
     */
    public function unfollow(User $follower, User $creator): void;

    /**
     * Whether $follower follows $creator. A guest follows nobody.
     */
    public function isFollowing(?User $follower, User $creator): bool;

    /**
     * The creators $follower follows, newest follow first.
     *
     * @return Collection<int, CreatorFollow>
     */
    public function getFollows(User $follower): Collection;
}
