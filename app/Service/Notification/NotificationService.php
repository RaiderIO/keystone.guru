<?php

namespace App\Service\Notification;

use App\Jobs\Notification\FanOutNotification;
use App\Models\Notification\Enums\NotificationAudience;
use App\Models\Notification\Enums\NotificationChannel;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Models\User;
use App\Repositories\Interfaces\Notification\GlobalNotificationReadRepositoryInterface;
use App\Repositories\Interfaces\Notification\NotificationMessageRepositoryInterface;
use App\Repositories\Interfaces\Notification\UserNotificationPreferenceRepositoryInterface;
use App\Repositories\Interfaces\Notification\UserNotificationRepositoryInterface;
use App\Rules\RelativeUrlRule;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Notification\Channel\NotificationChannelInterface;
use App\Service\Notification\Dtos\NotificationPruneResult;
use App\Service\Notification\Dtos\NotificationVisibility;
use App\Service\Notification\Dtos\RenderedNotification;
use App\Service\Notification\Enums\NotificationTargetKind;
use App\Service\Notification\Exceptions\NotificationNotVisibleException;
use App\Service\Notification\Logging\NotificationServiceLoggingInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class NotificationService implements NotificationServiceInterface
{
    private const string ACTIVE_GLOBALS_CACHE_KEY = 'notifications:globals:active';

    private const string UNREAD_COUNT_CACHE_KEY_FORMAT = 'notifications:unread:%d';

    private const int CACHE_TTL_SECONDS = 300;

    /**
     * Above this many recipients the fan-out moves to the queue. Below it the handful of rows is
     * written in the request, so the notification is there the moment the sender is redirected.
     */
    private const int INLINE_DELIVERY_THRESHOLD = 200;

    private const int PRUNE_CHUNK_SIZE = 1000;

    /**
     * @param array<int, NotificationChannelInterface> $channels
     */
    public function __construct(
        private readonly NotificationMessageRepositoryInterface        $notificationMessageRepository,
        private readonly UserNotificationRepositoryInterface           $userNotificationRepository,
        private readonly GlobalNotificationReadRepositoryInterface     $globalNotificationReadRepository,
        private readonly UserNotificationPreferenceRepositoryInterface $userNotificationPreferenceRepository,
        private readonly NotificationRenderServiceInterface            $notificationRenderService,
        private readonly CacheServiceInterface                         $cacheService,
        private readonly NotificationServiceLoggingInterface           $log,
        private readonly array                                         $channels,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function notifyUser(
        User|int         $user,
        NotificationType $type,
        array            $params = [],
        ?string          $url = null,
        ?string          $dedupeKey = null,
    ): NotificationMessage {
        return $this->notifyTarget(NotificationTarget::user($user), $type, $params, $url, $dedupeKey);
    }

    /**
     * {@inheritDoc}
     */
    public function notifyUsers(
        array            $userIds,
        NotificationType $type,
        array            $params = [],
        ?string          $url = null,
        ?string          $dedupeKey = null,
    ): NotificationMessage {
        return $this->notifyTarget(NotificationTarget::userIds($userIds), $type, $params, $url, $dedupeKey);
    }

    /**
     * {@inheritDoc}
     */
    public function notifyTarget(
        NotificationTarget $target,
        NotificationType   $type,
        array              $params = [],
        ?string            $url = null,
        ?string            $dedupeKey = null,
    ): NotificationMessage {
        if ($target->kind === NotificationTargetKind::Everyone) {
            return $this->notifyEveryone($type, $params, null, $url, $dedupeKey);
        }

        return $this->createAndDeliver([
            'type'     => $type,
            'audience' => NotificationAudience::User,
            'params'   => $params === [] ? null : $params,
            'url'      => $url,
        ], $dedupeKey, $target);
    }

    /**
     * {@inheritDoc}
     */
    public function notifyEveryone(
        NotificationType $type,
        array            $params = [],
        ?int             $gameVersionId = null,
        ?string          $url = null,
        ?string          $dedupeKey = null,
    ): NotificationMessage {
        $notificationMessage = $this->createMessage([
            'type'            => $type,
            'audience'        => NotificationAudience::Global,
            'params'          => $params === [] ? null : $params,
            'url'             => $url,
            'game_version_id' => $gameVersionId,
            'delivered_at'    => Carbon::now(),
        ], $dedupeKey);

        $this->refreshActiveGlobalsCache();

        return $notificationMessage;
    }

    /**
     * {@inheritDoc}
     */
    public function sendCustom(
        string             $body,
        NotificationTarget $target,
        int                $createdBy,
        ?string            $url = null,
        ?Carbon            $expiresAt = null,
    ): NotificationMessage {
        $attributes = [
            'type'       => NotificationType::AdminCustom,
            'audience'   => NotificationAudience::User,
            'body'       => $body,
            'url'        => $url,
            'created_by' => $createdBy,
            'expires_at' => $expiresAt,
        ];

        if ($target->kind !== NotificationTargetKind::Everyone) {
            return $this->createAndDeliver($attributes, null, $target);
        }

        // The one stored row is the whole delivery of a site-wide message
        $notificationMessage = $this->createMessage([
            ...$attributes,
            'audience'     => NotificationAudience::Global,
            'delivered_at' => Carbon::now(),
        ], null);

        $this->refreshActiveGlobalsCache();

        return $notificationMessage;
    }

    /**
     * {@inheritDoc}
     */
    public function countTargetedUsers(NotificationTarget $target): int
    {
        return $target->newUserIdQuery()->count();
    }

    /**
     * {@inheritDoc}
     */
    public function deliverToUserIds(NotificationMessage $notificationMessage, array $userIds): void
    {
        $this->forgetUnreadCounts($this->deliverToChannels($notificationMessage, $userIds));
    }

    /**
     * {@inheritDoc}
     */
    public function markDelivered(NotificationMessage $notificationMessage): void
    {
        $deliveredAt = Carbon::now();

        $this->notificationMessageRepository->markDelivered($notificationMessage->id, $deliveredAt);

        $notificationMessage->delivered_at ??= $deliveredAt;
    }

    /**
     * {@inheritDoc}
     */
    public function getDeliverableUserIds(NotificationMessage $notificationMessage, array $userIds): array
    {
        $eligibleUserIds = $this->filterEligibleUserIds($notificationMessage, $userIds);
        if ($eligibleUserIds === []) {
            return [];
        }

        $deliverableUserIds = [];

        foreach ($this->channelsFor($notificationMessage) as $channel) {
            $deliverableUserIds = [
                ...$deliverableUserIds,
                ...$this->filterUserIdsForChannel($notificationMessage, $channel->channel(), $eligibleUserIds),
            ];
        }

        return array_values(array_unique($deliverableUserIds));
    }

    /**
     * {@inheritDoc}
     */
    public function getUnreadCount(User $user): int
    {
        // This runs on every page render: the preferences are only read when the cached targeted
        // count misses or a site-wide message is live, and then once
        $visibility    = null;
        $getVisibility = function () use ($user, &$visibility): NotificationVisibility {
            return $visibility ??= $this->getVisibility($user);
        };

        /** @var mixed $targeted */
        $targeted = $this->cacheService->remember(
            sprintf(self::UNREAD_COUNT_CACHE_KEY_FORMAT, $user->id),
            fn(): int => $this->userNotificationRepository->countUnreadForUser($user->id, $getVisibility()),
            self::CACHE_TTL_SECONDS,
        );

        // A cache handing back something other than the int we wrote must fall back to a direct
        // read rather than report a wrong count
        if (!is_int($targeted)) {
            $targeted = $this->userNotificationRepository->countUnreadForUser($user->id, $getVisibility());
        }

        return $targeted + count($this->getUnreadGlobalMessageIds($user, $getVisibility));
    }

    /**
     * {@inheritDoc}
     */
    public function getFeed(User $user, int $limit = 20, ?int $beforeMessageId = null): Collection
    {
        $visibility = $this->getVisibility($user);

        $cursor = $beforeMessageId === null ? null : $this->notificationMessageRepository->find($beforeMessageId);

        // Targeted and site-wide notifications live in different shapes, so a page is the newest
        // $limit of each, merged and cut back down to $limit
        $messages = $this->notificationMessageRepository->getTargetedFeedPage($user->id, $visibility, $limit, $cursor)
            ->concat($this->notificationMessageRepository->getGlobalFeedPage($user, $visibility, $limit, $cursor))
            ->sortByDesc(static fn(NotificationMessage $message): array => [$message->created_at->getTimestamp(), $message->id])
            ->take($limit)
            ->values();

        $readGlobalIds = $this->globalNotificationReadRepository->getReadMessageIdsForUser(
            $user->id,
            $messages->filter(static fn(NotificationMessage $message): bool => $message->isGlobal())
                ->map(static fn(NotificationMessage $message): int => $message->id)
                ->all(),
        );

        $locale = $user->locale ?? (string)config('app.locale');

        return $messages->map(fn(NotificationMessage $message): RenderedNotification => $this->notificationRenderService->render(
            $message,
            $locale,
            $this->isRead($user, $message, $readGlobalIds),
            $user,
        ));
    }

    /**
     * {@inheritDoc}
     */
    public function markRead(User $user, int $notificationMessageId): void
    {
        $notificationMessage = $this->notificationMessageRepository->find($notificationMessageId);

        if ($notificationMessage === null) {
            throw new NotificationNotVisibleException();
        }

        // An expired notification is not in the feed, so there is nothing of it to mark
        if ($notificationMessage->isExpired()) {
            $this->log->markReadNotVisible(notificationMessageId: $notificationMessageId, userId: $user->id);

            throw new NotificationNotVisibleException();
        }

        if ($notificationMessage->isGlobal()) {
            if (!$this->isGlobalVisibleTo($user, $notificationMessage)) {
                $this->log->markReadNotVisible(notificationMessageId: $notificationMessageId, userId: $user->id);

                throw new NotificationNotVisibleException();
            }

            $this->globalNotificationReadRepository->markRead($user->id, $notificationMessage->id, Carbon::now());
        } else {
            // No delivery row means this notification was never addressed to this user, so there is
            // nothing of theirs to mark - that is how somebody else's notification gets rejected
            if (!$this->userNotificationRepository->existsForUserAndMessage($user->id, $notificationMessage->id)) {
                $this->log->markReadNotVisible(notificationMessageId: $notificationMessageId, userId: $user->id);

                throw new NotificationNotVisibleException();
            }

            $this->userNotificationRepository->markReadForUser($user->id, $notificationMessage->id, Carbon::now());
        }

        $this->forgetUnreadCounts([$user->id]);
    }

    /**
     * {@inheritDoc}
     */
    public function markAllRead(User $user): void
    {
        $now = Carbon::now();

        $this->userNotificationRepository->markAllReadForUser($user->id, $now);

        // The high-water mark covers every site-wide message up to now in one write, so marking all
        // as read never scales with the number of announcements
        User::query()->whereKey($user->id)->update(['global_notifications_read_at' => $now]);
        $user->global_notifications_read_at = $now;

        $this->forgetUnreadCounts([$user->id]);
    }

    /**
     * {@inheritDoc}
     */
    public function retract(NotificationMessage $notificationMessage): void
    {
        $notificationMessageId = $notificationMessage->id;
        $wasGlobal             = $notificationMessage->isGlobal();

        $userIds = $this->userNotificationRepository->getUserIdsForMessage($notificationMessageId);

        $this->userNotificationRepository->deleteForMessage($notificationMessageId);
        $this->globalNotificationReadRepository->deleteForMessage($notificationMessageId);
        $this->notificationMessageRepository->delete($notificationMessage);

        if ($wasGlobal) {
            $this->refreshActiveGlobalsCache();
        }

        $this->forgetUnreadCounts($userIds);

        $this->log->retract(notificationMessageId: $notificationMessageId, deliveryCount: count($userIds));
    }

    /**
     * {@inheritDoc}
     */
    public function getPreferences(User $user): array
    {
        $stored = [];
        foreach ($this->userNotificationPreferenceRepository->getForUser($user->id) as $preference) {
            $stored[$preference->type->value][$preference->channel->value] = $preference->enabled;
        }

        $preferences = [];
        foreach (NotificationType::cases() as $type) {
            foreach ($type->supportedChannels() as $channel) {
                $preferences[$type->value][$channel->value] = $stored[$type->value][$channel->value] ?? $channel->isEnabledByDefault();
            }
        }

        return $preferences;
    }

    /**
     * {@inheritDoc}
     */
    public function isChannelAvailable(NotificationChannel $notificationChannel): bool
    {
        foreach ($this->channels as $channel) {
            if ($channel->channel() === $notificationChannel) {
                return true;
            }
        }

        return false;
    }

    /**
     * {@inheritDoc}
     */
    public function updatePreferences(User $user, bool $notificationsEnabled, array $preferences): void
    {
        DB::transaction(function () use ($user, $notificationsEnabled, $preferences): void {
            User::query()->whereKey($user->id)->update(['notifications_enabled' => $notificationsEnabled]);

            foreach ($preferences as $typeValue => $channelPreferences) {
                $type = NotificationType::tryFrom($typeValue);
                if ($type === null) {
                    continue;
                }

                foreach ($channelPreferences as $channelValue => $enabled) {
                    $channel = NotificationChannel::tryFrom($channelValue);
                    if ($channel === null || !$this->isChannelAvailable($channel) || !in_array($channel, $type->supportedChannels(), true)) {
                        continue;
                    }

                    // Sparse: only a divergence from the channel's default is stored
                    if ($enabled === $channel->isEnabledByDefault()) {
                        $this->userNotificationPreferenceRepository->deleteForUser($user->id, $type, $channel);
                    } else {
                        $this->userNotificationPreferenceRepository->setForUser($user->id, $type, $channel, $enabled);
                    }
                }
            }
        });

        $user->notifications_enabled = $notificationsEnabled;

        $this->forgetUnreadCounts([$user->id]);
    }

    /**
     * {@inheritDoc}
     */
    public function prune(Carbon $now, int $readRetentionDays, int $unreadRetentionDays): NotificationPruneResult
    {
        $expiredMessages = $this->notificationMessageRepository->deleteExpired($now, self::PRUNE_CHUNK_SIZE);

        // The orphan sweeps run after the expired messages are gone, so their deliveries and read
        // markers go in the same run
        $result = new NotificationPruneResult(
            $expiredMessages,
            $this->userNotificationRepository->deleteOrphaned(self::PRUNE_CHUNK_SIZE),
            $this->globalNotificationReadRepository->deleteOrphaned(self::PRUNE_CHUNK_SIZE),
            $this->userNotificationRepository->deleteReadBefore($now->copy()->subDays($readRetentionDays), self::PRUNE_CHUNK_SIZE),
            $this->userNotificationRepository->deleteUnreadCreatedBefore($now->copy()->subDays($unreadRetentionDays), self::PRUNE_CHUNK_SIZE),
        );

        $this->log->prune(
            expiredMessages: $result->expiredMessages,
            orphanedDeliveries: $result->orphanedDeliveries,
            orphanedGlobalReads: $result->orphanedGlobalReads,
            readDeliveries: $result->readDeliveries,
            unreadDeliveries: $result->unreadDeliveries,
        );

        return $result;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createMessage(array $attributes, ?string $dedupeKey): NotificationMessage
    {
        $attributes['url'] = $this->toSiteRelativeUrl($attributes['url'] ?? null);

        if ($dedupeKey === null) {
            return $this->notificationMessageRepository->create($attributes);
        }

        $notificationMessage = $this->notificationMessageRepository->firstOrCreateByDedupeKey(
            $dedupeKey,
            [...$attributes, 'dedupe_key' => $dedupeKey],
        );

        if (!$notificationMessage->wasRecentlyCreated) {
            $this->log->createMessageDeduplicated(dedupeKey: $dedupeKey, notificationMessageId: $notificationMessage->id);
        }

        return $notificationMessage;
    }

    /**
     * Reduces an absolute url on this site to its path, query and fragment, since following a
     * notification only redirects to a relative url. Any other url is returned unchanged.
     */
    private function toSiteRelativeUrl(?string $url): ?string
    {
        if ($url === null || RelativeUrlRule::isRelativeUrl($url)) {
            return $url;
        }

        $urlParts = parse_url($url);
        $siteHost = parse_url((string)config('app.url'), PHP_URL_HOST);

        if (!is_array($urlParts) || !isset($urlParts['host']) || !is_string($siteHost) || strcasecmp($urlParts['host'], $siteHost) !== 0) {
            return $url;
        }

        $relativeUrl = sprintf(
            '%s%s%s',
            $urlParts['path'] ?? '/',
            isset($urlParts['query']) ? sprintf('?%s', $urlParts['query']) : '',
            isset($urlParts['fragment']) ? sprintf('#%s', $urlParts['fragment']) : '',
        );

        return RelativeUrlRule::isRelativeUrl($relativeUrl) ? $relativeUrl : $url;
    }

    /**
     * Creates a message and delivers it to a target. Inline, the message and its deliveries commit
     * together, so a failure leaves no message behind that claims to have been sent. Queued, the
     * message stays undelivered until the fan-out writes its last chunk.
     *
     * @param array<string, mixed> $attributes
     */
    private function createAndDeliver(array $attributes, ?string $dedupeKey, NotificationTarget $target): NotificationMessage
    {
        $userCount = $this->countTargetedUsers($target);

        if ($userCount > self::INLINE_DELIVERY_THRESHOLD) {
            $notificationMessage = $this->createMessage($attributes, $dedupeKey);

            FanOutNotification::dispatch($notificationMessage->id, $target)->afterCommit();

            $this->log->deliverDispatchedToQueue(notificationMessageId: $notificationMessage->id, userCount: $userCount);

            return $notificationMessage;
        }

        $deliveredUserIds = [];

        $notificationMessage = DB::transaction(function () use ($attributes, $dedupeKey, $target, $userCount, &$deliveredUserIds): NotificationMessage {
            $notificationMessage = $this->createMessage($attributes, $dedupeKey);

            $this->log->deliverInline(notificationMessageId: $notificationMessage->id, userCount: $userCount);

            $deliveredUserIds = $this->deliverToChannels(
                $notificationMessage,
                $target->newUserIdQuery()->pluck('users.id')->map(static fn($id): int => (int)$id)->all(),
            );

            $this->markDelivered($notificationMessage);

            return $notificationMessage;
        });

        // Only after the commit: a count recomputed before it would cache the old number
        $this->forgetUnreadCounts($deliveredUserIds);

        return $notificationMessage;
    }

    /**
     * @param  array<int, int> $userIds
     * @return array<int, int> The users it was delivered to, whose unread counts are now stale.
     */
    private function deliverToChannels(NotificationMessage $notificationMessage, array $userIds): array
    {
        $eligibleUserIds = $this->filterEligibleUserIds($notificationMessage, $userIds);

        if ($eligibleUserIds === []) {
            return [];
        }

        foreach ($this->channelsFor($notificationMessage) as $channel) {
            $channelUserIds = $this->filterUserIdsForChannel($notificationMessage, $channel->channel(), $eligibleUserIds);

            if ($channelUserIds !== []) {
                $channel->deliver($notificationMessage, $channelUserIds);
            }
        }

        return $eligibleUserIds;
    }

    /**
     * Drops the users who have switched notifications off entirely, unless this message overrides
     * preferences.
     *
     * @param  array<int, int> $userIds
     * @return array<int, int>
     */
    private function filterEligibleUserIds(NotificationMessage $notificationMessage, array $userIds): array
    {
        if ($userIds === [] || $notificationMessage->bypasses_preferences) {
            return $userIds;
        }

        return User::query()
            ->whereIn('id', $userIds)
            ->where('notifications_enabled', true)
            ->pluck('id')
            ->map(static fn($id): int => (int)$id)
            ->all();
    }

    /**
     * Narrows the users to those who want this message's type on this channel: on an opt-out channel
     * everybody but those who switched it off, on an opt-in channel only those who switched it on.
     *
     * @param  array<int, int> $userIds
     * @return array<int, int>
     */
    private function filterUserIdsForChannel(NotificationMessage $notificationMessage, NotificationChannel $channel, array $userIds): array
    {
        if ($notificationMessage->bypasses_preferences) {
            return $userIds;
        }

        if ($channel->isEnabledByDefault()) {
            return array_values(array_diff($userIds, $this->userNotificationPreferenceRepository->getUserIdsWithPreference(
                $userIds,
                $notificationMessage->type,
                $channel,
                false,
            )));
        }

        return array_values(array_intersect($userIds, $this->userNotificationPreferenceRepository->getUserIdsWithPreference(
            $userIds,
            $notificationMessage->type,
            $channel,
            true,
        )));
    }

    private function getVisibility(User $user): NotificationVisibility
    {
        if (!$user->hasNotificationsEnabled()) {
            return new NotificationVisibility(true, []);
        }

        return new NotificationVisibility(
            false,
            $this->userNotificationPreferenceRepository->getTypeValuesForUser($user->id, NotificationChannel::Internal, false),
        );
    }

    /**
     * The channels this message may actually go out on: the ones its type allows that are also
     * registered in this application.
     *
     * @return array<int, NotificationChannelInterface>
     */
    private function channelsFor(NotificationMessage $notificationMessage): array
    {
        $supportedChannels = $notificationMessage->type->supportedChannels();

        return array_values(array_filter(
            $this->channels,
            static fn(NotificationChannelInterface $channel): bool => in_array($channel->channel(), $supportedChannels, true),
        ));
    }

    /**
     * @param array<int, int> $userIds
     */
    private function forgetUnreadCounts(array $userIds): void
    {
        foreach ($userIds as $userId) {
            $this->cacheService->set(sprintf(self::UNREAD_COUNT_CACHE_KEY_FORMAT, $userId), null, self::CACHE_TTL_SECONDS);
        }
    }

    private function refreshActiveGlobalsCache(): void
    {
        $this->cacheService->set(
            self::ACTIVE_GLOBALS_CACHE_KEY,
            $this->notificationMessageRepository->getActiveGlobalMessages(),
            self::CACHE_TTL_SECONDS,
        );
    }

    /**
     * The site-wide messages a user can still see, wants to see and has not read.
     *
     * @param  callable(): NotificationVisibility $getVisibility
     * @return array<int, int>
     */
    private function getUnreadGlobalMessageIds(User $user, callable $getVisibility): array
    {
        $candidateIds = [];

        foreach ($this->getActiveGlobalMessages() as $globalMessage) {
            // The cached list was unexpired when it was built, not necessarily now
            if ($globalMessage['expires_at'] !== null && Carbon::parse($globalMessage['expires_at'])->isPast()) {
                continue;
            }

            if (!$this->isGlobalVisible($user, Carbon::parse($globalMessage['created_at']), $globalMessage['game_version_id'], true)) {
                continue;
            }

            if ($getVisibility()->isVisible($globalMessage['type'], $globalMessage['bypasses_preferences'])) {
                $candidateIds[] = (int)$globalMessage['id'];
            }
        }

        if ($candidateIds === []) {
            return [];
        }

        return array_values(array_diff(
            $candidateIds,
            $this->globalNotificationReadRepository->getReadMessageIdsForUser($user->id, $candidateIds),
        ));
    }

    /**
     * @param array<int, int> $readGlobalIds
     */
    private function isRead(User $user, NotificationMessage $notificationMessage, array $readGlobalIds): bool
    {
        if (!$notificationMessage->isGlobal()) {
            return $notificationMessage->getAttribute('delivery_read_at') !== null;
        }

        if (in_array($notificationMessage->id, $readGlobalIds, true)) {
            return true;
        }

        return $user->global_notifications_read_at !== null
            && $notificationMessage->created_at->lessThanOrEqualTo($user->global_notifications_read_at);
    }

    private function isGlobalVisibleTo(User $user, NotificationMessage $notificationMessage): bool
    {
        return $this->isGlobalVisible($user, $notificationMessage->created_at, $notificationMessage->game_version_id, false);
    }

    private function isGlobalVisible(User $user, Carbon $createdAt, ?int $gameVersionId, bool $unreadOnly): bool
    {
        // A site-wide announcement is news, not history: an account created after it was sent never
        // sees it. Timestamps are second-precision, so the boundary is inclusive - signing up in
        // the same second an announcement goes out must not hide it
        if ($createdAt->lessThan($user->created_at)) {
            return false;
        }

        if ($gameVersionId !== null && $gameVersionId !== (int)$user->game_version_id) {
            return false;
        }

        return !($unreadOnly
            && $user->global_notifications_read_at !== null
            && $createdAt->lessThanOrEqualTo($user->global_notifications_read_at));
    }

    /**
     * @return array<int, array{id: int, type: string, bypasses_preferences: bool, created_at: string, game_version_id: int|null, expires_at: string|null}>
     */
    private function getActiveGlobalMessages(): array
    {
        /** @var mixed $globalMessages */
        $globalMessages = $this->cacheService->remember(
            self::ACTIVE_GLOBALS_CACHE_KEY,
            fn(): array => $this->notificationMessageRepository->getActiveGlobalMessages(),
            self::CACHE_TTL_SECONDS,
        );

        return is_array($globalMessages) ? $globalMessages : $this->notificationMessageRepository->getActiveGlobalMessages();
    }
}
