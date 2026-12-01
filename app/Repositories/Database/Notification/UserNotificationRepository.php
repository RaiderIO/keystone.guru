<?php

namespace App\Repositories\Database\Notification;

use App\Models\Notification\UserNotification;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Notification\UserNotificationRepositoryInterface;
use App\Service\Notification\Dtos\NotificationVisibility;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;

class UserNotificationRepository extends DatabaseRepository implements UserNotificationRepositoryInterface
{
    private const int INSERT_CHUNK_SIZE = 1000;

    public function __construct()
    {
        parent::__construct(UserNotification::class);
    }

    /**
     * {@inheritDoc}
     */
    public function insertDeliveries(int $notificationMessageId, array $userIds, Carbon $createdAt): void
    {
        foreach (array_chunk($userIds, self::INSERT_CHUNK_SIZE) as $chunk) {
            UserNotification::query()->insertOrIgnore(array_map(static fn(int $userId): array => [
                'user_id'                 => $userId,
                'notification_message_id' => $notificationMessageId,
                'read_at'                 => null,
                'created_at'              => $createdAt,
            ], $chunk));
        }
    }

    /**
     * {@inheritDoc}
     */
    public function countUnreadForUser(int $userId, NotificationVisibility $visibility): int
    {
        return $visibility->applyTo(UserNotification::query())
            ->join('notification_messages', 'notification_messages.id', '=', 'user_notifications.notification_message_id')
            ->where('user_notifications.user_id', $userId)
            ->whereNull('user_notifications.read_at')
            // Keeping the count in step with what the feed shows: an expired notification is not
            // listed, and a delivery whose message was retracted mid-fan-out would otherwise leave
            // a badge the reader can never clear
            ->where(static fn(Builder|QueryBuilder $query) => $query
                ->whereNull('notification_messages.expires_at')
                ->orWhere('notification_messages.expires_at', '>', Carbon::now()))
            ->count();
    }

    /**
     * {@inheritDoc}
     */
    public function existsForUserAndMessage(int $userId, int $notificationMessageId): bool
    {
        return UserNotification::query()
            ->where('user_id', $userId)
            ->where('notification_message_id', $notificationMessageId)
            ->exists();
    }

    /**
     * {@inheritDoc}
     */
    public function markReadForUser(int $userId, int $notificationMessageId, Carbon $readAt): int
    {
        return UserNotification::query()
            ->where('user_id', $userId)
            ->where('notification_message_id', $notificationMessageId)
            ->whereNull('read_at')
            ->update(['read_at' => $readAt]);
    }

    /**
     * {@inheritDoc}
     */
    public function markAllReadForUser(int $userId, Carbon $readAt): int
    {
        return UserNotification::query()
            ->where('user_id', $userId)
            ->whereNull('read_at')
            ->update(['read_at' => $readAt]);
    }

    /**
     * {@inheritDoc}
     */
    public function getUserIdsForMessage(int $notificationMessageId): array
    {
        return UserNotification::query()
            ->where('notification_message_id', $notificationMessageId)
            ->pluck('user_id')
            ->map(static fn($userId): int => (int)$userId)
            ->all();
    }

    /**
     * {@inheritDoc}
     */
    public function deleteForMessage(int $notificationMessageId): int
    {
        return UserNotification::query()
            ->where('notification_message_id', $notificationMessageId)
            ->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function deleteReadBefore(Carbon $cutoff, int $chunkSize): int
    {
        return $this->deleteInChunks(
            UserNotification::query()->where('read_at', '<', $cutoff),
            $chunkSize,
        );
    }

    /**
     * {@inheritDoc}
     */
    public function deleteUnreadCreatedBefore(Carbon $cutoff, int $chunkSize): int
    {
        return $this->deleteInChunks(
            UserNotification::query()->whereNull('read_at')->where('created_at', '<', $cutoff),
            $chunkSize,
        );
    }

    /**
     * {@inheritDoc}
     */
    public function deleteOrphaned(int $chunkSize): int
    {
        return $this->deleteInChunks(
            UserNotification::query()->whereDoesntHave('notificationMessage'),
            $chunkSize,
        );
    }

    /**
     * Neither read_at nor created_at leads an index, so the matching ids are found with a plain
     * read walking the primary key and each delete only locks the rows it removes. The delete
     * re-applies the query's own conditions, so a delivery read between the two statements
     * survives.
     *
     * @param Builder<UserNotification> $query
     */
    private function deleteInChunks(Builder $query, int $chunkSize): int
    {
        $totalDeleted = 0;

        $query->clone()
            ->select(['id'])
            ->chunkById($chunkSize, static function (EloquentCollection $userNotifications) use ($query, &$totalDeleted): void {
                $totalDeleted += $query->clone()
                    ->whereIn('id', $userNotifications->pluck('id'))
                    ->delete();
            });

        return $totalDeleted;
    }
}
