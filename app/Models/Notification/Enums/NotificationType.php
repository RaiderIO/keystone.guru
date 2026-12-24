<?php

namespace App\Models\Notification\Enums;

/**
 * The kind of a notification, which decides how it is rendered and which channels may carry it.
 *
 * Every case needs a `notifications.<value>` entry in the language files and a renderer that
 * supports it; NotificationTypeTest asserts both for every case.
 */
enum NotificationType: string
{
    /** A free-text message composed by an admin, shown verbatim in the language it was typed in. */
    case AdminCustom = 'admin_custom';

    /** A new major version of Keystone.guru was released; params: `version` (the release tag). */
    case MajorRelease = 'major_release';

    /** Edits landed on a publicly listed route the recipient favorited; params: `dungeon_route_id`, `title`. */
    case FavoriteRouteChanged = 'favorite_route_changed';

    /**
     * A route the recipient favorited was deleted, or unpublished so that the recipient cannot open it; params: `dungeon_route_id`, `title`, `reason` (a {@see FavoriteRouteUnavailableReason} value).
     */
    case FavoriteRouteUnavailable = 'favorite_route_unavailable';

    /** A creator the recipient follows published or edited publicly listed routes; params: `creator_user_id`, `name`, `route_count`. */
    case CreatorRouteChanged = 'creator_route_changed';

    /**
     * A newer mapping version of a dungeon makes some of the recipient's routes upgradable; params:
     * `dungeon_id`, `game_version_id`, `version`.
     */
    case MappingVersionUpgradable = 'mapping_version_upgradable';

    /** The ad-free giveaway the recipient was given has paused, or is active again; params: `active`. */
    case AdFreeGiveawayChanged = 'ad_free_giveaway_changed';

    public function titleLangKey(): string
    {
        return sprintf('notifications.%s.title', $this->value);
    }

    /**
     * The label of this type's row in the user's notification preferences.
     */
    public function preferenceLangKey(): string
    {
        return sprintf('notifications.%s.preference', $this->value);
    }

    public function bodyLangKey(): string
    {
        return sprintf('notifications.%s.body', $this->value);
    }

    public function icon(): string
    {
        return match ($this) {
            self::AdminCustom              => 'fa-bullhorn',
            self::MajorRelease             => 'fa-rocket',
            self::FavoriteRouteChanged     => 'fa-star',
            self::FavoriteRouteUnavailable => 'fa-heart-broken',
            self::CreatorRouteChanged      => 'fa-user-check',
            self::MappingVersionUpgradable => 'fa-sync',
            self::AdFreeGiveawayChanged    => 'fa-gift',
        };
    }

    /**
     * Whether the message carries its own literal body text instead of a translatable language key.
     */
    public function isPlainText(): bool
    {
        return match ($this) {
            self::AdminCustom              => true,
            self::MajorRelease             => false,
            self::FavoriteRouteChanged     => false,
            self::FavoriteRouteUnavailable => false,
            self::CreatorRouteChanged      => false,
            self::MappingVersionUpgradable => false,
            self::AdFreeGiveawayChanged    => false,
        };
    }

    /**
     * The channels this type may ever be delivered on.
     *
     * {@see self::AdminCustom} lists only {@see NotificationChannel::Internal}: an admin writing an
     * announcement must not be able to turn it into mail to the entire user base, so that is a
     * property of the type rather than something a preference or a form field can widen.
     *
     * @return array<int, NotificationChannel>
     */
    public function supportedChannels(): array
    {
        return match ($this) {
            self::AdminCustom, self::MajorRelease, self::FavoriteRouteChanged, self::FavoriteRouteUnavailable, self::CreatorRouteChanged, self::MappingVersionUpgradable, self::AdFreeGiveawayChanged => [NotificationChannel::Internal],
        };
    }
}
