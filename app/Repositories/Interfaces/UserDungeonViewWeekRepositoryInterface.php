<?php

namespace App\Repositories\Interfaces;

use App\Models\User;
use App\Models\UserDungeonViewWeek;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @method UserDungeonViewWeek                  create(array<string, mixed> $attributes)
 * @method UserDungeonViewWeek|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method UserDungeonViewWeek                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method UserDungeonViewWeek                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                                 save(UserDungeonViewWeek $model)
 * @method bool                                 update(UserDungeonViewWeek $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                                 delete(UserDungeonViewWeek $model)
 * @method Collection<int, UserDungeonViewWeek> all()
 * @method bool                                 exists(array<int, string> $columns)
 */
interface UserDungeonViewWeekRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Counts the page views of the week starting on $weekStart per user and dungeon, replacing any earlier count of
     * that week. Guests, deleted users, users who opted out, embeds and views of deleted routes are left out.
     *
     * @param  Carbon $weekStart A Monday
     * @return int    The number of (user, dungeon) counts written
     */
    public function aggregateWeek(Carbon $weekStart): int;

    /**
     * The start of the most recent week that has been aggregated, or null when nothing is stored.
     */
    public function getLatestWeekStart(): ?Carbon;

    public function deleteForUser(User $user): void;

    /**
     * Deletes the rows of users who opted out and of deleted users.
     *
     * @return int The number of rows deleted
     */
    public function deleteForOptedOutAndDeletedUsers(): int;

    /**
     * @return int The number of rows deleted
     */
    public function deleteWeeksBefore(Carbon $date): int;
}
