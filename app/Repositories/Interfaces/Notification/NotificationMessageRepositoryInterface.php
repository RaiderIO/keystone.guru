<?php

namespace App\Repositories\Interfaces\Notification;

use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Models\User;
use App\Repositories\BaseRepositoryInterface;
use App\Service\Notification\Dtos\NotificationVisibility;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @method NotificationMessage                  create(array<string, mixed> $attributes)
 * @method NotificationMessage|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method NotificationMessage                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method NotificationMessage                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                                 save(NotificationMessage $model)
 * @method bool                                 update(NotificationMessage $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                                 delete(NotificationMessage $model)
 * @method Collection<int, NotificationMessage> all()
 * @method bool                                 exists(array<int, string> $columns)
 */
interface NotificationMessageRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Creates a message, or returns the existing one carrying the same dedupe key. This is what
     * makes a repeated trigger - the same mapping version imported twice, a command re-run -
     * produce one notification rather than two.
     *
     * @param array<string, mixed> $attributes
     */
    public function firstOrCreateByDedupeKey(string $dedupeKey, array $attributes): NotificationMessage;

    public function findByDedupeKey(string $dedupeKey): ?NotificationMessage;

    /**
     * Records when a message reached all of its recipients. A message that already has a delivery
     * time keeps it, so re-delivering a deduplicated message does not move it.
     */
    public function markDelivered(int $notificationMessageId, Carbon $deliveredAt): void;

    /**
     * Each subject's most recent message of this type, counting only messages created at or after
     * $since. A subject is identified by the integer the message carries in its $subjectParamKey
     * param, e.g. `dungeon_route_id`. With $deliveredOnly, both the $since cut and "most recent" go by
     * when the message was delivered instead, and a message whose delivery never completed does not
     * count, so it cannot hold back a retry.
     *
     * @return array<int, NotificationMessage> Keyed by subject id.
     */
    public function getLatestBySubjectId(NotificationType $type, string $subjectParamKey, Carbon $since, bool $deliveredOnly = false): array;

    /**
     * The dedupe key of each subject's newest message of this type whose delivery never completed,
     * counting only messages created at or after $since; subjects as in getLatestBySubjectId().
     * Re-sending with that key resumes the message instead of starting a second one its partial
     * recipients would see twice.
     *
     * @return array<int, string> Keyed by subject id.
     */
    public function getPendingDedupeKeyBySubjectId(NotificationType $type, string $subjectParamKey, Carbon $since): array;

    /**
     * Every site-wide message that has not expired, newest first, as plain arrays so the result can
     * be cached.
     *
     * @return array<int, array{id: int, type: string, bypasses_preferences: bool, created_at: string, game_version_id: int|null, expires_at: string|null}>
     */
    public function getActiveGlobalMessages(): array;

    /**
     * One page of the messages addressed to a user that their preferences let through, newest first.
     * Each model carries the user's own read state as a `delivery_read_at` attribute.
     *
     * @return EloquentCollection<int, NotificationMessage>
     */
    public function getTargetedFeedPage(int $userId, NotificationVisibility $visibility, int $limit, ?NotificationMessage $cursor): EloquentCollection;

    /**
     * One page of the site-wide messages a user can see and their preferences let through, newest first.
     *
     * @return EloquentCollection<int, NotificationMessage>
     */
    public function getGlobalFeedPage(User $user, NotificationVisibility $visibility, int $limit, ?NotificationMessage $cursor): EloquentCollection;

    /**
     * The most recently sent messages, with their delivery and read counts, for the admin overview.
     *
     * @return EloquentCollection<int, NotificationMessage>
     */
    public function getRecentWithDeliveryCounts(int $limit): EloquentCollection;

    /**
     * Deletes, in chunks, every message that expired at or before the given moment. Its deliveries
     * and read markers are left behind as orphans. Returns the number deleted.
     */
    public function deleteExpired(Carbon $now, int $chunkSize): int;

    /**
     * Per day (by the message's created_at, in the database's time zone) and type: how many targeted messages
     * were created at or after $from and before $until, how many deliveries they were written to, and how many of
     * those deliveries have been read.
     *
     * @return array<int, array{date: string, type: string, messages: int, deliveries: int, reads: int}>
     */
    public function getTargetedVolumeByDay(Carbon $from, Carbon $until, ?NotificationType $type): array;

    /**
     * Per day (as getTargetedVolumeByDay()) and type: how many site-wide messages were created at or after $from
     * and before $until, and the summed number of users that can see them today - every user for an unscoped
     * message, only that game version's users for a scoped one.
     *
     * @return array<int, array{date: string, type: string, messages: int, audience: int}>
     */
    public function getGlobalVolumeByDay(Carbon $from, Carbon $until, ?NotificationType $type): array;
}
