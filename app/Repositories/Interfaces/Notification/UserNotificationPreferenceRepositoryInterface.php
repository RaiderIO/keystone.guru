<?php

namespace App\Repositories\Interfaces\Notification;

use App\Models\Notification\Enums\NotificationChannel;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\UserNotificationPreference;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method UserNotificationPreference                  create(array<string, mixed> $attributes)
 * @method UserNotificationPreference|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method UserNotificationPreference                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method UserNotificationPreference                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                                        save(UserNotificationPreference $model)
 * @method bool                                        update(UserNotificationPreference $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                                        delete(UserNotificationPreference $model)
 * @method Collection<int, UserNotificationPreference> all()
 * @method bool                                        exists(array<int, string> $columns)
 */
interface UserNotificationPreferenceRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * @return Collection<int, UserNotificationPreference>
     */
    public function getForUser(int $userId): Collection;

    /**
     * The types this user has a stored preference of $enabled for on the given channel.
     *
     * @return array<int, string>
     */
    public function getTypeValuesForUser(int $userId, NotificationChannel $channel, bool $enabled): array;

    /**
     * Which of the given users have a stored preference of $enabled for this type on this channel.
     *
     * @param  array<int, int> $userIds
     * @return array<int, int>
     */
    public function getUserIdsWithPreference(array $userIds, NotificationType $type, NotificationChannel $channel, bool $enabled): array;

    public function setForUser(int $userId, NotificationType $type, NotificationChannel $channel, bool $enabled): void;

    public function deleteForUser(int $userId, NotificationType $type, NotificationChannel $channel): int;
}
