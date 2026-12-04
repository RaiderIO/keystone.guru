<?php

namespace App\Repositories\Interfaces\Creator;

use App\Models\Creator\CreatorFollow;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @method CreatorFollow                  create(array<string, mixed> $attributes)
 * @method CreatorFollow|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method CreatorFollow                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method CreatorFollow                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                           save(CreatorFollow $model)
 * @method bool                           update(CreatorFollow $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                           delete(CreatorFollow $model)
 * @method Collection<int, CreatorFollow> all()
 * @method bool                           exists(array<int, string> $columns)
 */
interface CreatorFollowRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * The user's follow of the creator, created when it does not exist yet.
     */
    public function firstOrCreateFollow(int $userId, int $creatorUserId): CreatorFollow;

    /**
     * @return int The number of follows removed: 0 when the user did not follow the creator.
     */
    public function deleteFollow(int $userId, int $creatorUserId): int;

    public function isFollowing(int $userId, int $creatorUserId): bool;

    /**
     * Who follows each of the given creators, and since when. A creator nobody follows has no entry.
     *
     * @param  array<int, int>                     $creatorUserIds
     * @return array<int, array<int, Carbon|null>> Keyed by creator user id, then by follower user id.
     */
    public function getFollowedAtByCreatorUserId(array $creatorUserIds): array;

    /**
     * Every follow of the user whose creator still exists, newest first, with the creator and their
     * avatar loaded.
     *
     * @return EloquentCollection<int, CreatorFollow>
     */
    public function getFollowsWithCreatorForUser(int $userId): EloquentCollection;
}
