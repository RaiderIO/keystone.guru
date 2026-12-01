<?php

namespace App\Repositories\Database\Notification;

use App\Models\Notification\Enums\NotificationChannel;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\UserNotificationPreference;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Notification\UserNotificationPreferenceRepositoryInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class UserNotificationPreferenceRepository extends DatabaseRepository implements UserNotificationPreferenceRepositoryInterface
{
    private const int USER_ID_CHUNK_SIZE = 1000;

    public function __construct()
    {
        parent::__construct(UserNotificationPreference::class);
    }

    /**
     * {@inheritDoc}
     */
    public function getForUser(int $userId): Collection
    {
        return UserNotificationPreference::query()
            ->where('user_id', $userId)
            ->get();
    }

    /**
     * {@inheritDoc}
     */
    public function getTypeValuesForUser(int $userId, NotificationChannel $channel, bool $enabled): array
    {
        return UserNotificationPreference::query()
            ->where('user_id', $userId)
            ->where('channel', $channel)
            ->where('enabled', $enabled)
            ->pluck('type')
            ->map(static fn(NotificationType $type): string => $type->value)
            ->values()
            ->all();
    }

    /**
     * {@inheritDoc}
     */
    public function getUserIdsWithPreference(array $userIds, NotificationType $type, NotificationChannel $channel, bool $enabled): array
    {
        $result = [];

        foreach (array_chunk($userIds, self::USER_ID_CHUNK_SIZE) as $chunk) {
            array_push($result, ...UserNotificationPreference::query()
                ->whereIn('user_id', $chunk)
                ->where('type', $type)
                ->where('channel', $channel)
                ->where('enabled', $enabled)
                ->pluck('user_id')
                ->map(static fn($userId): int => (int)$userId)
                ->all());
        }

        return $result;
    }

    /**
     * {@inheritDoc}
     */
    public function setForUser(int $userId, NotificationType $type, NotificationChannel $channel, bool $enabled): void
    {
        $now = Carbon::now();

        UserNotificationPreference::query()->upsert(
            [[
                'user_id'    => $userId,
                'type'       => $type->value,
                'channel'    => $channel->value,
                'enabled'    => $enabled,
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['user_id', 'type', 'channel'],
            ['enabled', 'updated_at'],
        );
    }

    /**
     * {@inheritDoc}
     */
    public function deleteForUser(int $userId, NotificationType $type, NotificationChannel $channel): int
    {
        return UserNotificationPreference::query()
            ->where('user_id', $userId)
            ->where('type', $type)
            ->where('channel', $channel)
            ->delete();
    }
}
