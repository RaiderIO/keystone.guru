<?php

namespace App\Models;

use App\Email\CustomPasswordResetEmail;
use App\Logic\Utils\HtmlSanitizer;
use App\Models\Creator\CreatorFollow;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteCollection;
use App\Models\DungeonRoute\DungeonRouteFavorite;
use App\Models\DungeonRoute\DungeonRouteRating;
use App\Models\DungeonRoute\DungeonRouteScheduledPublish;
use App\Models\Feature\Feature;
use App\Models\Floor\Floor;
use App\Models\GameVersion\GameVersion;
use App\Models\Laratrust\Role;
use App\Models\LiveSession\LiveSession;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MappingVersion;
use App\Models\Notification\GlobalNotificationRead;
use App\Models\Notification\UserNotification;
use App\Models\Notification\UserNotificationPreference;
use App\Models\Patreon\PatreonAdFreeGiveaway;
use App\Models\Patreon\PatreonBenefit;
use App\Models\Patreon\PatreonUserBenefit;
use App\Models\Patreon\PatreonUserLink;
use App\Models\SimulationCraft\SimulationCraftRaidEventsOptions;
use App\Models\Tags\Tag;
use App\Models\Team\TeamUserRole;
use App\Models\Traits\GeneratesPublicKey;
use App\Models\Traits\HasIconFile;
use App\Models\Traits\HasTags;
use App\Models\Traits\LoadsMissingRelations;
use App\Service\Notification\FavoriteRoute\FavoriteRouteUnavailableNotificationServiceInterface;
use App\Service\User\UserSlugServiceInterface;
use BackedEnum;
use Eloquent;
use Exception;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Laratrust\Contracts\LaratrustUser;
use Laratrust\Traits\HasRolesAndPermissions;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;
use Laravel\Passport\Passport;
use Override;
use UnexpectedValueException;

/**
 * @property int            $id
 * @property string         $public_key
 * @property int            $game_server_region_id
 * @property int|null       $patreon_user_link_id
 * @property int            $game_version_id
 * @property int            $dungeon_id                   The dungeon context this user is in.
 * @property string         $name
 * @property string|null    $slug                         URL-safe, unique handle derived from the name; the public profile lives at /user/{slug}.
 * @property string|null    $bio                          Free-form biography shown on the public creator profile.
 * @property bool           $hide_from_creator_directory  Whether the user opted out of the creator directory.
 * @property string         $initials                     The initials (two letters) of a user so we can display it as the connected user in case of no avatar
 * @property string         $email
 * @property string         $locale
 * @property string         $theme
 * @property string         $echo_color
 * @property bool           $echo_anonymous
 * @property bool           $changed_username
 * @property string         $timezone
 * @property MapFacadeStyle $map_facade_style
 * @property int            $kill_zone_path_weight
 * @property bool           $kill_zone_path_walked
 * @property string         $password
 * @property string         $raw_patreon_response_data
 * @property bool           $legal_agreed
 * @property bool           $analytics_cookie_opt_out
 * @property bool           $dungeon_view_weeks_opt_out   Whether the user does not want {@see UserDungeonViewWeek} rows to be kept.
 * @property bool           $notifications_enabled
 * @property Carbon|null    $global_notifications_read_at
 *
 * @property PatreonUserLink|null       $patreonUserLink
 * @property GameServerRegion|null      $gameServerRegion
 * @property GameVersion|null           $gameVersion
 * @property Dungeon|null               $dungeon
 * @property PatreonAdFreeGiveaway|null $patreonAdFreeGiveaway
 * @property PatreonAdFreeGiveaway|null $activePatreonAdFreeGiveaway
 * @property UserBattleNetAccount|null  $battleNetAccount
 * @property UserCharacter|null         $publicCharacter
 *
 * @property bool $is_admin
 *
 * The creator figures below are only present when hydrated through UserRepository's
 * buildListedCreatorsQuery() or buildListedCreatorsForDungeonQuery(); MySQL returns the sums as
 * numeric strings.
 * @property int|null        $published_route_count
 * @property int|string|null $total_views
 * @property int|string|null $season_route_count
 * @property int|string|null $season_views
 * @property int|string|null $season_popularity
 * @property int|string|null $rating_weighted_sum
 * @property int|string|null $rating_count
 * @property string|null     $last_published_at
 * @property int|null        $dungeon_route_count
 * @property int|string|null $dungeon_popularity
 *
 * @property EloquentCollection<int, DungeonRoute>                     $dungeonRoutes
 * @property EloquentCollection<int, UserReport>                       $reports
 * @property EloquentCollection<int, Team>                             $teams
 * @property EloquentCollection<int, Role>                             $roles
 * @property EloquentCollection<int, Tag>                              $tags
 * @property EloquentCollection<int, UserIpAddress>                    $ipAddresses
 * @property EloquentCollection<int, UserSocialLink>                   $socialLinks
 * @property EloquentCollection<int, UserCharacter>                    $characters
 * @property EloquentCollection<int, UserPinnedDungeonRoute>           $pinnedDungeonRoutes
 * @property EloquentCollection<int, UserPinnedDungeonRouteCollection> $pinnedDungeonRouteCollections
 * @property EloquentCollection<int, DungeonRouteCollection>           $dungeonRouteCollections
 * @property EloquentCollection<int, UserNotificationPreference>       $notificationPreferences
 *
 * @mixin Eloquent
 */
class User extends Authenticatable implements LaratrustUser, OAuthenticatable
{
    use GeneratesPublicKey;
    use HasApiTokens;
    use HasIconFile;
    use HasRolesAndPermissions {
        hasRole as private traitHasRole;
        hasPermission as private traitHasPermission;
    }
    use Notifiable;
    use HasTags;
    use LoadsMissingRelations;
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory;

    public const MapFacadeStyle DEFAULT_MAP_FACADE_STYLE = MapFacadeStyle::Facade;

    public const int DEFAULT_KILL_ZONE_PATH_WEIGHT = 5;

    private const int SLUG_SAVE_ATTEMPTS = 3;

    public const string THEME_DARKLY   = 'darkly';
    public const string THEME_LUX      = 'lux';
    public const string THEME_XALATATH = 'vapor';
    public const string DEFAULT_THEME  = self::THEME_DARKLY;

    public const array THEME_ALL = [
        self::THEME_DARKLY,
        self::THEME_LUX,
        self::THEME_XALATATH,
    ];

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'game_server_region_id',
        'patreon_user_link_id',
        'game_version_id',
        'dungeon_id',
        'public_key',
        'oauth_id',
        'name',
        'bio',
        'hide_from_creator_directory',
        'email',
        'echo_color',
        'map_facade_style',
        'kill_zone_path_weight',
        'kill_zone_path_walked',
        'password',
        'legal_agreed',
    ];

    /**
     * The attributes that should be visible for outsiders.
     *
     * @var list<string>
     */
    protected $visible = [
        'id',
        'public_key',
        'name',
        'echo_color',
    ];

    protected $appends = [
        'initials',
    ];

    /**
     * Only the creator-profile column is cast here. The model's other booleans
     * (echo_anonymous, legal_agreed, analytics_cookie_opt_out) have always been read back as ints
     * despite their bool docblocks; casting them now would change behaviour well outside this
     * feature, so that is left alone deliberately.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'hide_from_creator_directory'  => 'bool',
            'dungeon_view_weeks_opt_out'   => 'bool',
            'notifications_enabled'        => 'bool',
            'kill_zone_path_walked'        => 'bool',
            'global_notifications_read_at' => 'datetime',
            'map_facade_style'             => MapFacadeStyle::class,
        ];
    }

    /**
     * Whether this user wants notifications at all. Switching this off suppresses every
     * notification, regardless of the per-type preferences.
     *
     * Absent means enabled, matching the column's default: a model that was not hydrated from the
     * database (a freshly inserted one, for instance) carries no value for it yet.
     */
    public function hasNotificationsEnabled(): bool
    {
        return (bool)($this->getAttribute('notifications_enabled') ?? true);
    }

    public function getInitialsAttribute(): string
    {
        return initials($this->name);
    }

    /**
     * A user the previous release created without a slug gets one the first time it is read, so building a link
     * to them never fails. The write is guarded on the slug still being empty, so a concurrent assignment wins
     * and is read back instead of overwritten.
     */
    public function getSlugAttribute(?string $value): ?string
    {
        if ($value !== null || !$this->exists) {
            return $value;
        }

        $userSlugService = app(UserSlugServiceInterface::class);
        $name            = $this->attributes['name'] ?? User::query()->whereKey($this->id)->value('name');

        for ($attempt = 1; $attempt <= self::SLUG_SAVE_ATTEMPTS; $attempt++) {
            try {
                User::query()
                    ->whereKey($this->id)
                    ->whereNull('slug')
                    ->update(['slug' => $userSlugService->findAvailableSlug((string)$name, $this->id)]);

                break;
            } catch (UniqueConstraintViolationException) {
                continue;
            }
        }

        $slug = User::query()->whereKey($this->id)->value('slug');

        $this->attributes['slug'] = $slug;
        $this->syncOriginalAttribute('slug');

        return $slug;
    }

    public function getIsAdminAttribute(): bool
    {
        return $this->hasRole(Role::ROLE_ADMIN);
    }

    public function setNameAttribute(?string $value): void
    {
        $this->attributes['name'] = new HtmlSanitizer()->stripAllTags($value);
    }

    /**
     * Another save can take the same slug between the saving hook's availability check and the
     * write; the unique index rejects the write, and the retry picks the next free slug.
     *
     * @param array<string, mixed> $options
     */
    #[Override]
    public function save(array $options = []): bool
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return parent::save($options);
            } catch (UniqueConstraintViolationException $exception) {
                if ($attempt >= self::SLUG_SAVE_ATTEMPTS || !str_contains($exception->getMessage(), 'users_slug_unique')) {
                    throw $exception;
                }

                $this->slug = null;
            }
        }
    }

    /** @return HasMany<DungeonRoute, $this> */
    public function dungeonRoutes(): HasMany
    {
        return $this->hasMany(DungeonRoute::class, 'author_id');
    }

    /** @return HasMany<UserReport, $this> */
    public function reports(): HasMany
    {
        return $this->hasMany(UserReport::class);
    }

    /** @return HasOne<PatreonUserLink, $this> */
    public function patreonUserLink(): HasOne
    {
        return $this->hasOne(PatreonUserLink::class);
    }

    /** @return BelongsTo<GameServerRegion, $this> */
    public function gameServerRegion(): BelongsTo
    {
        return $this->belongsTo(GameServerRegion::class);
    }

    /** @return BelongsTo<Dungeon, $this> */
    public function dungeon(): BelongsTo
    {
        return $this->belongsTo(Dungeon::class);
    }

    /** @return BelongsTo<GameVersion, $this> */
    public function gameVersion(): BelongsTo
    {
        return $this->belongsTo(GameVersion::class);
    }

    /** @return BelongsToMany<Team, $this> */
    public function teams(): BelongsToMany
    {
        return $this->belongsToMany(Team::class, 'team_users');
    }

    /** @return HasOne<PatreonAdFreeGiveaway, $this> */
    public function patreonAdFreeGiveaway(): HasOne
    {
        return $this->hasOne(PatreonAdFreeGiveaway::class, 'receiver_user_id');
    }

    /**
     * The giveaway this user benefits from right now: empty while its giver lacks the benefit to give it.
     *
     * @return HasOne<PatreonAdFreeGiveaway, $this>
     */
    public function activePatreonAdFreeGiveaway(): HasOne
    {
        return $this->patreonAdFreeGiveaway()->active();
    }

    /** @return HasMany<UserIpAddress, $this> */
    public function ipAddresses(): HasMany
    {
        return $this->hasMany(UserIpAddress::class);
    }

    /** @return HasMany<UserNotificationPreference, $this> */
    public function notificationPreferences(): HasMany
    {
        return $this->hasMany(UserNotificationPreference::class);
    }

    /** @return HasMany<UserSocialLink, $this> */
    public function socialLinks(): HasMany
    {
        return $this->hasMany(UserSocialLink::class);
    }

    /** @return HasOne<UserBattleNetAccount, $this> */
    public function battleNetAccount(): HasOne
    {
        return $this->hasOne(UserBattleNetAccount::class);
    }

    /** @return HasMany<UserCharacter, $this> */
    public function characters(): HasMany
    {
        return $this->hasMany(UserCharacter::class);
    }

    /**
     * The one character this user chose to show publicly.
     *
     * @return HasOne<UserCharacter, $this>
     */
    public function publicCharacter(): HasOne
    {
        return $this->hasOne(UserCharacter::class, 'public_user_id');
    }

    /** @return HasMany<UserPinnedDungeonRoute, $this> */
    public function pinnedDungeonRoutes(): HasMany
    {
        return $this->hasMany(UserPinnedDungeonRoute::class)->orderBy('order');
    }

    /** @return HasMany<UserPinnedDungeonRouteCollection, $this> */
    public function pinnedDungeonRouteCollections(): HasMany
    {
        return $this->hasMany(UserPinnedDungeonRouteCollection::class)->orderBy('order');
    }

    /** @return HasMany<DungeonRouteCollection, $this> */
    public function dungeonRouteCollections(): HasMany
    {
        return $this->hasMany(DungeonRouteCollection::class)->orderBy('name');
    }

    /**
     * Checks if this user has registered using OAuth or not.
     */
    public function isOAuth(): bool
    {
        return empty($this->password);
    }

    /**
     * Checks if this user is one of the super admins listed by id in keystoneguru.super_admin_user_ids.
     */
    public function isSuperAdmin(): bool
    {
        return in_array($this->id, config('keystoneguru.super_admin_user_ids', []), true);
    }

    /**
     * @return EloquentCollection<int, Team> The teams of this user that it may add routes to.
     */
    public function getTeamsUserCanAddRoutesTo(): EloquentCollection
    {
        return $this->teams->filter(fn(Team $team): bool => $team->canAddRoute($this))->values();
    }

    /**
     * @param string|array<int, string|BackedEnum> $name
     */
    public function hasRole(string|array|BackedEnum $name, mixed $team = null, bool $requireAll = false): bool
    {
        // Explicitly load the relation so this also works on users hydrated in a collection (preventLazyLoading)
        $this->loadMissing('roles');

        return $this->traitHasRole($name, $team, $requireAll);
    }

    /**
     * @param string|array<int, string|BackedEnum> $permission
     */
    public function hasPermission(string|array|BackedEnum $permission, mixed $team = null, bool $requireAll = false): bool
    {
        // Explicitly load the relation so this also works on users hydrated in a collection (preventLazyLoading)
        $this->loadMissing('roles');

        return $this->traitHasPermission($permission, $team, $requireAll);
    }

    /**
     * Checks if this user has paid for a certain tier one way or the other.
     */
    public function hasPatreonBenefit(string $key): bool
    {
        // Explicitly load the relation so this also works on users hydrated in a collection (preventLazyLoading)
        $this->loadMissing('patreonUserLink');

        // True for all admins
        $result = $this->hasRole(Role::ROLE_ADMIN);

        // If we weren't an admin, check patreon data
        if (!$result && $this->patreonUserLink !== null && isset(PatreonBenefit::ALL[$key])) {
            $result = $this->patreonUserLink->patreonBenefits()->where('patreon_benefits.id', PatreonBenefit::ALL[$key])->exists();
        }

        return $result;
    }

    /**
     * Scope a query to the users for whom {@see self::hasPatreonBenefit()} returns true; the two must stay in step.
     *
     * @param  Builder<self> $query
     * @return Builder<self>
     */
    #[Scope]
    protected function withPatreonBenefit(Builder $query, string $key): Builder
    {
        // A user can have more than one link row; the patreonUserLink relation reads the first
        $patreonUserLinkId = PatreonUserLink::query()
            ->select('id')
            ->whereColumn('patreon_user_links.user_id', 'users.id')
            ->orderBy('id')
            ->limit(1);

        return $query->where(
            static fn(Builder $query) => $query
                ->whereHasRole(Role::ROLE_ADMIN)
                ->orWhereExists(
                    PatreonUserBenefit::query()
                        ->where('patreon_benefit_id', PatreonBenefit::ALL[$key] ?? null)
                        ->where('patreon_user_link_id', '=', $patreonUserLinkId),
                ),
        );
    }

    /**
     * Get a list of tiers that this User has access to.
     *
     * @return Collection<int, string>
     */
    public function getPatreonBenefits(): Collection
    {
        // Explicitly load the relation so this also works on users hydrated in a collection (preventLazyLoading)
        $this->loadMissing('patreonUserLink');

        // Admins have all patreon benefits
        if ($this->hasRole(Role::ROLE_ADMIN)) {
            $result = collect(array_keys(PatreonBenefit::ALL));
        } elseif (isset($this->patreonUserLink)) {
            $result = $this->patreonUserLink->patreonBenefits->pluck(['key']);
        } else {
            $result = collect();
        }

        return $result;
    }

    public function hasAdFreeGiveaway(): bool
    {
        return $this->activePatreonAdFreeGiveaway()->exists();
    }

    public function getAdFreeGiveawayUser(): ?User
    {
        /** @var User|null $user */
        $user = $this->activePatreonAdFreeGiveaway()->first()?->giver;

        return $user;
    }

    /**
     * Sends the password reset notification.
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new CustomPasswordResetEmail($token));
    }

    /**
     * Gets a list of consequences that will happen when this user tries to delete their account.
     *
     * @return array<string, array<int|string, mixed>>
     */
    public function getDeleteConsequences(): array
    {
        $teams = ['teams' => []];
        foreach ($this->teams as $team) {
            try {
                $newOwner = $team->getNewAdminUponAdminAccountDeletion($this);
            } catch (Exception) {
                $newOwner = null;
            }

            /** @var Team $team */
            $teams['teams'][$team->name] = [
                'result'    => $team->members()->count() === 1 ? 'deleted' : 'new_owner',
                'new_owner' => $newOwner,
            ];
        }

        return array_merge($teams, [
            'patreon' => [
                'unlinked' => $this->patreonUserLink !== null,
            ],
            'battle_net' => [
                'unlinked'               => $this->battleNetAccount !== null,
                'character_delete_count' => $this->characters()->count(),
            ],
            'dungeonroutes' => [
                'delete_count' => ($this->dungeonRoutes()->count() - $this->dungeonRoutes()->isSandbox()->count()),
            ],
            'reports' => [
                'delete_count' => ($this->reports()->where('status', 0)->count()),
            ],
        ]);
    }

    /**
     * @return string The echo color when it is a hex color, otherwise a hex color derived from the public key so it
     *                stays the same across every payload the user is part of.
     */
    public function getEchoColorForBroadcast(): string
    {
        if (isHexColor($this->echo_color)) {
            return $this->echo_color;
        }

        return sprintf('#%s', substr(md5((string)$this->public_key), 0, 6));
    }

    /**
     * Whether output derived from $mappingVersion should be converted to facade coordinates for a viewer on $mapFacadeStyle.
     * The map itself falls back to the real floors whenever the mapping version has no facade of its own (see
     * Dungeon::floorsForMapFacade()), whatever the viewer's style says - converting onto a facade floor the map
     * never draws would put the result nowhere.
     */
    public static function shouldUseFacadeMapStyle(MappingVersion $mappingVersion, MapFacadeStyle $mapFacadeStyle): bool
    {
        return $mapFacadeStyle === MapFacadeStyle::Facade &&
            $mappingVersion->facade_enabled &&
            $mappingVersion->dungeon->floors->firstWhere('facade', true) !== null;
    }

    /**
     * Whether the facade floor of $mappingVersion lets the viewer hover its floor union areas and click through to
     * the floor behind them. The other floors then stay reachable in facade view instead of redirecting to the facade.
     */
    public static function shouldUseFacadeNavigation(MappingVersion $mappingVersion, MapFacadeStyle $mapFacadeStyle): bool
    {
        return $mapFacadeStyle === MapFacadeStyle::Facade &&
            $mappingVersion->facade_enabled &&
            (bool)$mappingVersion->dungeon->floors->firstWhere('facade', true)?->facade_navigation;
    }

    /**
     * The map facade style that the mapping shown on $floor is converted to. With facade navigation only the facade
     * floor itself shows the facade; a floor behind it shows its own mapping, as it would on split floors.
     */
    public static function getMapFacadeStyleForFloor(MappingVersion $mappingVersion, Floor $floor, MapFacadeStyle $mapFacadeStyle): MapFacadeStyle
    {
        if ($mapFacadeStyle !== MapFacadeStyle::Facade || !$mappingVersion->facade_enabled) {
            return MapFacadeStyle::SplitFloors;
        }

        if (!$floor->facade && self::shouldUseFacadeNavigation($mappingVersion, $mapFacadeStyle)) {
            return MapFacadeStyle::SplitFloors;
        }

        return MapFacadeStyle::Facade;
    }

    public static function isThemeDark(string $theme): bool
    {
        return in_array($theme, [self::THEME_DARKLY, self::THEME_XALATATH]);
    }

    #[Override]
    protected static function boot(): void
    {
        parent::boot();

        static::saving(static function (User $user) {
            if (empty($user->getAttributes()['slug'] ?? null) || $user->isDirty('name')) {
                $user->slug = app(UserSlugServiceInterface::class)->findAvailableSlug($user->name, $user->id);
            }
        });

        // Delete user properly if it gets deleted
        static::deleting(static function (User $user) {
            // Laratrust's own deleting hook clears roles via roles()->detach(), which fires none of its role
            // events, so Feature::forgetAllForUser() never runs - drop the user's stored feature values here
            Feature::forgetAllForUser($user);

            // Deleted one at a time on purpose: a mass delete on the relation goes straight to the query
            // builder and never fires DungeonRoute::deleting, which is what cleans up the route's thumbnails
            // (and their files on disk), thumbnail jobs, challenge mode run, tags and all mapping objects.
            // lazyById() rather than get() so a user at the route cap doesn't hydrate every route at once -
            // it pages on id > lastSeen, which stays correct while the rows are being deleted underneath it
            $favoriteRouteUnavailableNotificationService = app(FavoriteRouteUnavailableNotificationServiceInterface::class);
            foreach ($user->dungeonRoutes()->lazyById() as $dungeonRoute) {
                $favoriteRouteUnavailableNotificationService->notifyDeleted($dungeonRoute, null);
                $dungeonRoute->delete();
            }

            // Deleted per-model rather than mass-deleted, so DungeonRouteCollection's own
            // deleting() hook fires and cleans up its dungeonRouteCollectionRoutes rows too
            $user->dungeonRouteCollections->each(static fn(DungeonRouteCollection $dungeonRouteCollection) => $dungeonRouteCollection->delete());

            // UserReport has no deleting hook, so a mass delete is fine here
            $user->reports()->delete();
            $user->notificationPreferences()->delete();
            CreatorFollow::query()->where('user_id', $user->id)->orWhere('creator_user_id', $user->id)->delete();

            self::deleteRatingsAndFavorites($user);
            self::deleteProfileData($user);
            self::deleteApiTokens($user);

            // Same as the dungeon routes above - PatreonUserLink::deleting drops the user's patreon benefits. A user
            // can have more than one link row
            $user->patreonUserLink()->get()->each(static fn(PatreonUserLink $patreonUserLink) => $patreonUserLink->delete());
            PatreonAdFreeGiveaway::query()->where('giver_user_id', $user->id)->orWhere('receiver_user_id', $user->id)->delete();
            foreach ($user->teams()->get()->unique('id') as $team) {
                /** @var Team $team */
                self::leaveTeam($user, $team);
            }

            return true;
        });
    }

    /**
     * Removes what the user gave to other people's routes. dungeonroute:updaterating skips a route without any rating
     * left, so each rated route is brought up to date here.
     */
    private static function deleteRatingsAndFavorites(User $user): void
    {
        foreach (DungeonRouteRating::query()->where('user_id', $user->id)->lazyById() as $dungeonRouteRating) {
            $dungeonRouteRating->delete();
            DungeonRoute::query()->find($dungeonRouteRating->dungeon_route_id)?->updateRating();
            DungeonRoute::dropCaches($dungeonRouteRating->dungeon_route_id);
        }

        DungeonRouteFavorite::query()->where('user_id', $user->id)->delete();
    }

    /**
     * A failure is not caught, so the account is only deleted once every team it was in has an admin or is gone.
     */
    private static function leaveTeam(User $user, Team $team): void
    {
        DB::transaction(static function () use ($user, $team): void {
            // The next admin cannot leave or change role until this is done
            TeamUser::query()->where('team_id', $team->id)->lockForUpdate()->pluck('id');
            $team->load('teamUsers.user');

            // Asked before removeMember(): both answer from the membership row it deletes
            $isTeamAdmin = $team->isUserAdmin($user);
            $newAdmin    = $isTeamAdmin ? $team->getNewAdminUponAdminAccountDeletion($user) : null;

            if (!$team->removeMember($user)) {
                throw new UnexpectedValueException(sprintf('User %d could not be removed from team %d', $user->id, $team->id));
            }

            if ($newAdmin !== null) {
                $team->changeRole($newAdmin, TeamUserRole::Admin);
            } elseif ($isTeamAdmin) {
                // There's no new admin to be appointed - delete the team instead
                $team->delete();
            }
        }, 3);
    }

    private static function deleteProfileData(User $user): void
    {
        // Deleted per-model: File::deleting removes the avatar from disk
        $user->iconFile()->get()->each(static fn(File $file) => $file->delete());

        $user->socialLinks()->delete();
        DB::transaction(static function () use ($user): void {
            // Locked before any character goes, so a refresh at the same moment cannot store new ones in between
            $userBattleNetAccount = $user->battleNetAccount()->lockForUpdate()->first();
            // Deleted per-model: UserCharacter::deleting removes the best runs
            foreach ($user->characters()->lockForUpdate()->get() as $userCharacter) {
                $userCharacter->delete();
            }
            // Through the model: UserBattleNetAccount::deleting removes every character on the account, whoever it belongs to
            $userBattleNetAccount?->delete();
        }, 3);
        $user->pinnedDungeonRoutes()->delete();
        $user->pinnedDungeonRouteCollections()->delete();
        $user->ipAddresses()->delete();
        UserDungeonViewWeek::query()->where('user_id', $user->id)->delete();
        $user->tags()->delete();

        UserNotification::query()->where('user_id', $user->id)->delete();
        GlobalNotificationRead::query()->where('user_id', $user->id)->delete();

        // On routes of other people. LiveSession::deleting removes the session's state rows
        foreach (LiveSession::query()->where('user_id', $user->id)->lazyById() as $liveSession) {
            $liveSession->delete();
        }
        DungeonRouteScheduledPublish::query()->where('user_id', $user->id)->delete();
        SimulationCraftRaidEventsOptions::query()->where('user_id', $user->id)->update(['user_id' => null]);

        Password::deleteToken($user);
    }

    private static function deleteApiTokens(User $user): void
    {
        $accessTokens = Passport::token()->newQuery()->where('user_id', $user->id);

        Passport::refreshToken()->newQuery()->whereIn('access_token_id', $accessTokens->clone()->select('id'))->delete();
        $accessTokens->delete();
        Passport::authCode()->newQuery()->where('user_id', $user->id)->delete();
    }
}
