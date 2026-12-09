<?php

namespace App\Repositories\Database\Creator;

use App\Models\Creator\CreatorFollow;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Creator\CreatorFollowRepositoryInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

class CreatorFollowRepository extends DatabaseRepository implements CreatorFollowRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(CreatorFollow::class);
    }

    /**
     * {@inheritDoc}
     */
    public function firstOrCreateFollow(int $userId, int $creatorUserId): CreatorFollow
    {
        return CreatorFollow::query()->firstOrCreate([
            'user_id'         => $userId,
            'creator_user_id' => $creatorUserId,
        ]);
    }

    /**
     * {@inheritDoc}
     */
    public function deleteFollow(int $userId, int $creatorUserId): int
    {
        return CreatorFollow::query()
            ->where('user_id', $userId)
            ->where('creator_user_id', $creatorUserId)
            ->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function getFollowsWithCreatorForUser(int $userId): EloquentCollection
    {
        return CreatorFollow::query()
            ->where('user_id', $userId)
            ->whereHas('creator')
            ->with(['creator.iconFile', 'creator.roles'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    public function isFollowing(int $userId, int $creatorUserId): bool
    {
        return CreatorFollow::query()
            ->where('user_id', $userId)
            ->where('creator_user_id', $creatorUserId)
            ->exists();
    }

    /**
     * {@inheritDoc}
     */
    public function getFollowedAtByCreatorUserId(array $creatorUserIds): array
    {
        if ($creatorUserIds === []) {
            return [];
        }

        $followedAtByCreatorUserId = [];
        CreatorFollow::query()
            ->whereIn('creator_user_id', $creatorUserIds)
            ->get(['user_id', 'creator_user_id', 'created_at'])
            ->each(static function (CreatorFollow $creatorFollow) use (&$followedAtByCreatorUserId): void {
                $followedAtByCreatorUserId[$creatorFollow->creator_user_id][$creatorFollow->user_id] = $creatorFollow->created_at;
            });

        return $followedAtByCreatorUserId;
    }
}
