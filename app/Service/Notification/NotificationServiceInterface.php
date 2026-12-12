<?php

namespace App\Service\Notification;

use App\Models\Notification\Enums\NotificationChannel;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Models\User;
use App\Service\Notification\Dtos\NotificationPruneResult;
use App\Service\Notification\Dtos\RenderedNotification;
use App\Service\Notification\Exceptions\NotificationNotVisibleException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Sending and reading notifications.
 *
 * Sending is meant to be a one-liner from anywhere:
 * `$notificationService->notifyUser($user, NotificationType::AdminCustom);`
 */
interface NotificationServiceInterface
{
    /**
     * @param array<string, mixed> $params
     */
    public function notifyUser(
        User|int         $user,
        NotificationType $type,
        array            $params = [],
        ?string          $url = null,
        ?string          $dedupeKey = null,
    ): NotificationMessage;

    /**
     * @param array<int, int>      $userIds
     * @param array<string, mixed> $params
     */
    public function notifyUsers(
        array            $userIds,
        NotificationType $type,
        array            $params = [],
        ?string          $url = null,
        ?string          $dedupeKey = null,
    ): NotificationMessage;

    /**
     * @param array<string, mixed> $params
     */
    public function notifyTarget(
        NotificationTarget $target,
        NotificationType   $type,
        array              $params = [],
        ?string            $url = null,
        ?string            $dedupeKey = null,
    ): NotificationMessage;

    /**
     * Notifies every registered user with a single stored row, optionally limited to the users who
     * play one game version. No delivery rows are written, so the cost does not grow with the
     * number of accounts.
     *
     * @param array<string, mixed> $params
     */
    public function notifyEveryone(
        NotificationType $type,
        array            $params = [],
        ?int             $gameVersionId = null,
        ?string          $url = null,
        ?string          $dedupeKey = null,
    ): NotificationMessage;

    /**
     * Sends an admin's free-text announcement, shown verbatim in the language it was typed in.
     *
     * Internal-only by construction: {@see NotificationType::supportedChannels()} does not list the
     * mail channel for this type, so this can never turn into mail to the whole user base.
     */
    public function sendCustom(
        string             $body,
        NotificationTarget $target,
        int                $createdBy,
        ?string            $url = null,
        ?Carbon            $expiresAt = null,
    ): NotificationMessage;

    /**
     * How many users a target covers right now, before notification preferences drop anyone. The
     * same query decides who a send reaches, so a preview of this number matches the send it precedes
     * as long as nobody's account changes in between.
     */
    public function countTargetedUsers(NotificationTarget $target): int;

    /**
     * Delivers an existing message to a known set of users over every channel its type allows.
     * Called directly by the fan-out job, chunk by chunk.
     *
     * @param array<int, int> $userIds
     */
    public function deliverToUserIds(NotificationMessage $notificationMessage, array $userIds): void;

    /**
     * The users who receive the message on at least one channel when it is delivered to $userIds,
     * whether that delivery has happened yet or not.
     *
     * @param  array<int, int> $userIds
     * @return array<int, int>
     */
    public function getDeliverableUserIds(NotificationMessage $notificationMessage, array $userIds): array;

    /**
     * Records that a message reached every recipient it was meant for. Until then, anything that
     * dedupes or cools down on "already notified" must not count it. Called by the fan-out job once
     * its last chunk is written.
     */
    public function markDelivered(NotificationMessage $notificationMessage): void;

    /**
     * The number of notifications a user has not read yet, counting both the ones addressed to them
     * and the site-wide ones they can still see. Safe to call on every page render.
     */
    public function getUnreadCount(User $user): int;

    /**
     * One page of a user's notifications, newest first, rendered in their locale.
     *
     * @return Collection<int, RenderedNotification>
     */
    public function getFeed(User $user, int $limit = 20, ?int $beforeMessageId = null): Collection;

    /**
     * Marks one notification as read.
     *
     * @throws NotificationNotVisibleException When the user cannot see that notification at all, which is how an
     *                                         attempt to touch somebody else's notification is rejected
     */
    public function markRead(User $user, int $notificationMessageId): void;

    public function markAllRead(User $user): void;

    /**
     * Withdraws a notification: deletes it along with every delivery and read record of it.
     */
    public function retract(NotificationMessage $notificationMessage): void;

    /**
     * The user's effective preference for every type on every channel that type supports: what
     * they stored, or the channel's default where they stored nothing.
     *
     * @return array<string, array<string, bool>> Keyed by type value, then channel value.
     */
    public function getPreferences(User $user): array;

    /**
     * Whether a channel is registered in this application, i.e. whether anything can go out on it yet.
     */
    public function isChannelAvailable(NotificationChannel $notificationChannel): bool;

    /**
     * Stores the master switch and the given per-type, per-channel choices. Cells left out are
     * not touched, and cells for an unsupported or unavailable channel are ignored.
     *
     * @param array<string, array<string, bool>> $preferences Keyed by type value, then channel value.
     */
    public function updatePreferences(User $user, bool $notificationsEnabled, array $preferences): void;

    /**
     * Keeps the notification tables bounded: deletes the messages that expired by `$now` together
     * with every delivery and read marker left without a message, then the deliveries read more
     * than `$readRetentionDays` ago and the unread ones older than `$unreadRetentionDays`.
     */
    public function prune(Carbon $now, int $readRetentionDays, int $unreadRetentionDays): NotificationPruneResult;
}
