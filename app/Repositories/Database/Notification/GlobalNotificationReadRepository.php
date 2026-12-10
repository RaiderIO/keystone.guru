<?php

namespace App\Repositories\Database\Notification;

use App\Models\Notification\Enums\NotificationAudience;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\GlobalNotificationRead;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Notification\GlobalNotificationReadRepositoryInterface;
use Illuminate\Support\Carbon;

class GlobalNotificationReadRepository extends DatabaseRepository implements GlobalNotificationReadRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(GlobalNotificationRead::class);
    }

    /**
     * {@inheritDoc}
     */
    public function markRead(int $userId, int $notificationMessageId, Carbon $readAt): void
    {
        GlobalNotificationRead::query()->updateOrCreate([
            'user_id'                 => $userId,
            'notification_message_id' => $notificationMessageId,
        ], [
            'read_at' => $readAt,
        ]);
    }

    /**
     * {@inheritDoc}
     */
    public function getReadMessageIdsForUser(int $userId, array $notificationMessageIds): array
    {
        if ($notificationMessageIds === []) {
            return [];
        }

        return GlobalNotificationRead::query()
            ->where('user_id', $userId)
            ->whereIn('notification_message_id', $notificationMessageIds)
            ->pluck('notification_message_id')
            ->map(static fn($id): int => (int)$id)
            ->all();
    }

    /**
     * {@inheritDoc}
     */
    public function deleteForMessage(int $notificationMessageId): int
    {
        return GlobalNotificationRead::query()
            ->where('notification_message_id', $notificationMessageId)
            ->delete();
    }

    /**
     * {@inheritDoc}
     */
    public function deleteOrphaned(int $chunkSize): int
    {
        return $this->deleteInChunks(GlobalNotificationRead::query()->whereDoesntHave('notificationMessage'), $chunkSize);
    }

    /**
     * {@inheritDoc}
     */
    public function getReadCountsByDay(Carbon $from, Carbon $until, ?NotificationType $type): array
    {
        $query = GlobalNotificationRead::query()
            ->join('notification_messages', 'notification_messages.id', '=', 'global_notification_reads.notification_message_id')
            ->where('notification_messages.audience', NotificationAudience::Global)
            ->where('notification_messages.created_at', '>=', $from)
            ->where('notification_messages.created_at', '<', $until)
            ->whereNotNull('global_notification_reads.read_at');

        if ($type !== null) {
            $query->where('notification_messages.type', $type);
        }

        return $query
            ->selectRaw('DATE(notification_messages.created_at) AS day')
            ->addSelect('notification_messages.type')
            ->selectRaw('COUNT(*) AS read_count')
            ->groupByRaw('DATE(notification_messages.created_at), notification_messages.type')
            ->toBase()
            ->get()
            ->map(static fn(object $row): array => [
                'date'  => (string)$row->day,
                'type'  => (string)$row->type,
                'reads' => (int)$row->read_count,
            ])
            ->values()
            ->all();
    }
}
