<?php

namespace App\Repositories\Database\Notification;

use App\Models\Notification\Enums\NotificationAudience;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Models\User;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Notification\NotificationMessageRepositoryInterface;
use App\Service\Notification\Dtos\NotificationVisibility;
use Illuminate\Contracts\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;

class NotificationMessageRepository extends DatabaseRepository implements NotificationMessageRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(NotificationMessage::class);
    }

    /**
     * {@inheritDoc}
     */
    public function firstOrCreateByDedupeKey(string $dedupeKey, array $attributes): NotificationMessage
    {
        return NotificationMessage::query()->firstOrCreate(['dedupe_key' => $dedupeKey], $attributes);
    }

    /**
     * {@inheritDoc}
     */
    public function getPendingDedupeKeyBySubjectId(NotificationType $type, string $subjectParamKey, Carbon $since): array
    {
        $dedupeKeyBySubjectId = [];

        $notificationMessages = NotificationMessage::query()
            ->where('type', $type)
            ->where('created_at', '>=', $since)
            ->whereNull('delivered_at')
            ->whereNotNull('dedupe_key')
            ->orderBy('id')
            ->get(['id', 'params', 'dedupe_key']);

        foreach ($notificationMessages as $notificationMessage) {
            $subjectId = (int)($notificationMessage->params[$subjectParamKey] ?? 0);
            if ($subjectId !== 0) {
                $dedupeKeyBySubjectId[$subjectId] = (string)$notificationMessage->dedupe_key;
            }
        }

        return $dedupeKeyBySubjectId;
    }

    public function findByDedupeKey(string $dedupeKey): ?NotificationMessage
    {
        return NotificationMessage::query()->where('dedupe_key', $dedupeKey)->first();
    }

    /**
     * {@inheritDoc}
     */
    public function markDelivered(int $notificationMessageId, Carbon $deliveredAt): void
    {
        NotificationMessage::query()
            ->whereKey($notificationMessageId)
            ->whereNull('delivered_at')
            ->update(['delivered_at' => $deliveredAt]);
    }

    /**
     * {@inheritDoc}
     */
    public function getLatestBySubjectId(NotificationType $type, string $subjectParamKey, Carbon $since, bool $deliveredOnly = false): array
    {
        $latestBySubjectId = [];

        $timeColumn = $deliveredOnly ? 'delivered_at' : 'created_at';

        $notificationMessages = NotificationMessage::query()
            ->where('type', $type)
            ->where($timeColumn, '>=', $since)
            ->get(['id', 'type', 'params', 'bypasses_preferences', 'created_at', 'delivered_at']);

        foreach ($notificationMessages as $notificationMessage) {
            $subjectId = (int)($notificationMessage->params[$subjectParamKey] ?? 0);
            if ($subjectId === 0) {
                continue;
            }

            /** @var Carbon|null $time */
            $time = $notificationMessage->{$timeColumn};
            if ($time === null) {
                continue;
            }

            /** @var Carbon|null $latestTime */
            $latestTime = ($latestBySubjectId[$subjectId] ?? null)?->{$timeColumn};
            if ($latestTime === null || $time->greaterThan($latestTime)) {
                $latestBySubjectId[$subjectId] = $notificationMessage;
            }
        }

        return $latestBySubjectId;
    }

    /**
     * {@inheritDoc}
     */
    public function getActiveGlobalMessages(): array
    {
        return NotificationMessage::query()
            ->where('audience', NotificationAudience::Global)
            ->where($this->unexpired())
            ->orderByDesc('created_at')
            ->get(['id', 'type', 'bypasses_preferences', 'created_at', 'game_version_id', 'expires_at'])
            ->map(static fn(NotificationMessage $message): array => [
                'id'                   => $message->id,
                'type'                 => $message->type->value,
                'bypasses_preferences' => $message->bypasses_preferences,
                'created_at'           => $message->created_at->toIso8601String(),
                'game_version_id'      => $message->game_version_id,
                'expires_at'           => $message->expires_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /**
     * {@inheritDoc}
     */
    public function getTargetedFeedPage(int $userId, NotificationVisibility $visibility, int $limit, ?NotificationMessage $cursor): EloquentCollection
    {
        $query = NotificationMessage::query()
            ->join('user_notifications', 'user_notifications.notification_message_id', '=', 'notification_messages.id')
            ->where('user_notifications.user_id', $userId)
            ->where($this->unexpired('notification_messages.expires_at'))
            ->select('notification_messages.*', 'user_notifications.read_at as delivery_read_at');

        return $this->applyCursor($visibility->applyTo($query), $cursor)
            ->orderByDesc('notification_messages.created_at')
            ->orderByDesc('notification_messages.id')
            ->limit($limit)
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function getGlobalFeedPage(User $user, NotificationVisibility $visibility, int $limit, ?NotificationMessage $cursor): EloquentCollection
    {
        $query = NotificationMessage::query()
            ->select('notification_messages.*')
            ->where('notification_messages.audience', NotificationAudience::Global)
            ->where($this->unexpired('notification_messages.expires_at'))
            // A site-wide announcement is news, not history: an account created after it was sent
            // never sees it. Second-precision timestamps make the boundary inclusive, matching
            // NotificationService's unread check
            ->where('notification_messages.created_at', '>=', $user->created_at)
            ->where(static fn(Builder|QueryBuilder $gameVersionQuery) => $gameVersionQuery
                ->whereNull('notification_messages.game_version_id')
                ->orWhere('notification_messages.game_version_id', $user->game_version_id));

        return $this->applyCursor($visibility->applyTo($query), $cursor)
            ->orderByDesc('notification_messages.created_at')
            ->orderByDesc('notification_messages.id')
            ->limit($limit)
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function getRecentWithDeliveryCounts(int $limit): EloquentCollection
    {
        return NotificationMessage::query()
            ->with('createdBy')
            ->withCount([
                'userNotifications as delivered_count',
                'userNotifications as read_count' => static fn(Builder|QueryBuilder $query) => $query->whereNotNull('read_at'),
            ])
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function deleteExpired(Carbon $now, int $chunkSize): int
    {
        return $this->deleteInChunks(NotificationMessage::query()->where('expires_at', '<=', $now), $chunkSize);
    }

    /**
     * {@inheritDoc}
     */
    public function getTargetedVolumeByDay(Carbon $from, Carbon $until, ?NotificationType $type): array
    {
        return NotificationMessage::query()
            ->leftJoin('user_notifications', 'user_notifications.notification_message_id', '=', 'notification_messages.id')
            ->where('notification_messages.audience', NotificationAudience::User)
            ->where($this->createdWithin($from, $until, $type))
            ->selectRaw('DATE(notification_messages.created_at) AS day')
            ->addSelect('notification_messages.type')
            ->selectRaw('COUNT(DISTINCT notification_messages.id) AS message_count')
            ->selectRaw('COUNT(user_notifications.id) AS delivery_count')
            ->selectRaw('COUNT(user_notifications.read_at) AS read_count')
            ->groupByRaw('DATE(notification_messages.created_at), notification_messages.type')
            ->toBase()
            ->get()
            ->map(static fn(object $row): array => [
                'date'       => (string)$row->day,
                'type'       => (string)$row->type,
                'messages'   => (int)$row->message_count,
                'deliveries' => (int)$row->delivery_count,
                'reads'      => (int)$row->read_count,
            ])
            ->values()
            ->all();
    }

    /**
     * {@inheritDoc}
     */
    public function getGlobalVolumeByDay(Carbon $from, Carbon $until, ?NotificationType $type): array
    {
        $userCount = User::query()->count();

        $userCountByGameVersion = User::query()
            ->select('game_version_id')
            ->selectRaw('COUNT(*) AS user_count')
            ->groupBy('game_version_id');

        return NotificationMessage::query()
            ->leftJoinSub($userCountByGameVersion, 'game_version_users', 'game_version_users.game_version_id', '=', 'notification_messages.game_version_id')
            ->where('notification_messages.audience', NotificationAudience::Global)
            ->where($this->createdWithin($from, $until, $type))
            ->selectRaw('DATE(notification_messages.created_at) AS day')
            ->addSelect('notification_messages.type')
            ->selectRaw('COUNT(*) AS message_count')
            ->selectRaw(
                'SUM(CASE WHEN notification_messages.game_version_id IS NULL THEN ? ELSE COALESCE(game_version_users.user_count, 0) END) AS audience_count',
                [$userCount],
            )
            ->groupByRaw('DATE(notification_messages.created_at), notification_messages.type')
            ->toBase()
            ->get()
            ->map(static fn(object $row): array => [
                'date'     => (string)$row->day,
                'type'     => (string)$row->type,
                'messages' => (int)$row->message_count,
                'audience' => (int)$row->audience_count,
            ])
            ->values()
            ->all();
    }

    /**
     * @return \Closure(Builder<NotificationMessage>|QueryBuilder): void
     */
    private function createdWithin(Carbon $from, Carbon $until, ?NotificationType $type): \Closure
    {
        return static function (Builder|QueryBuilder $query) use ($from, $until, $type): void {
            if ($type !== null) {
                $query->where('notification_messages.type', $type);
            }

            $query->where('notification_messages.created_at', '>=', $from)
                ->where('notification_messages.created_at', '<', $until);
        };
    }

    /**
     * @param  Builder<NotificationMessage> $query
     * @return Builder<NotificationMessage>
     */
    private function applyCursor(Builder $query, ?NotificationMessage $cursor): Builder
    {
        if ($cursor === null) {
            return $query;
        }

        return $query->where(static fn(Builder|QueryBuilder $cursorQuery) => $cursorQuery
            ->where('notification_messages.created_at', '<', $cursor->created_at)
            ->orWhere(static fn(Builder|QueryBuilder $tieQuery) => $tieQuery
                ->where('notification_messages.created_at', $cursor->created_at)
                ->where('notification_messages.id', '<', $cursor->id)));
    }

    /**
     * @return \Closure(Builder<NotificationMessage>|QueryBuilder): void
     */
    private function unexpired(string $column = 'expires_at'): \Closure
    {
        return static function (Builder|QueryBuilder $query) use ($column): void {
            $query->whereNull($column)->orWhere($column, '>', Carbon::now());
        };
    }
}
