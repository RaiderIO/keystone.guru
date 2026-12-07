<?php

namespace App\Repositories\Interfaces\Notification;

use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\GlobalNotificationRead;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @method GlobalNotificationRead                  create(array<string, mixed> $attributes)
 * @method GlobalNotificationRead|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method GlobalNotificationRead                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method GlobalNotificationRead                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                                    save(GlobalNotificationRead $model)
 * @method bool                                    update(GlobalNotificationRead $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                                    delete(GlobalNotificationRead $model)
 * @method Collection<int, GlobalNotificationRead> all()
 * @method bool                                    exists(array<int, string> $columns)
 */
interface GlobalNotificationReadRepositoryInterface extends BaseRepositoryInterface
{
    public function markRead(int $userId, int $notificationMessageId, Carbon $readAt): void;

    /**
     * Which of the given site-wide messages this user has already read.
     *
     * @param  array<int, int> $notificationMessageIds
     * @return array<int, int>
     */
    public function getReadMessageIdsForUser(int $userId, array $notificationMessageIds): array;

    public function deleteForMessage(int $notificationMessageId): int;

    /**
     * Deletes, in chunks, every read marker whose message does not exist. Returns the number deleted.
     */
    public function deleteOrphaned(int $chunkSize): int;

    /**
     * Per day (by the message's created_at, in the database's time zone) and type: how many read markers exist
     * for the site-wide messages created at or after $from and before $until.
     *
     * @return array<int, array{date: string, type: string, reads: int}>
     */
    public function getReadCountsByDay(Carbon $from, Carbon $until, ?NotificationType $type): array;
}
