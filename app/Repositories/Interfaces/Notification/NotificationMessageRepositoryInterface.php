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

    /**
     * Each subject's most recent message of this type, counting only messages created at or after
     * $since. A subject is identified by the integer the message carries in its $subjectParamKey
     * param, e.g. `dungeon_route_id`.
     *
     * @return array<int, NotificationMessage> Keyed by subject id.
     */
    public function getLatestBySubjectId(NotificationType $type, string $subjectParamKey, Carbon $since): array;

    /**
     * Who received a message of this type about a route's current change: a message whose
     * `dungeon_route_id` param is the route and that was created at or after the route's change.
     * Only actual deliveries count, so a user whose preferences dropped the message is not listed.
     *
     * @param  array<int, Carbon>          $changedAtByDungeonRouteId
     * @return array<int, array<int, int>> User ids, keyed by dungeon route id.
     */
    public function getRecipientUserIdsOfCurrentChange(NotificationType $type, array $changedAtByDungeonRouteId): array;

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
}
