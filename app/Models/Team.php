<?php

namespace App\Models;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Laratrust\Role;
use App\Models\Tags\Tag;
use App\Models\Tags\TagCategory;
use App\Models\Team\TeamAssignedRoute;
use App\Models\Team\TeamLineup;
use App\Models\Team\TeamLineupSlot;
use App\Models\Team\TeamUserRole;
use App\Models\Traits\GeneratesPublicKey;
use App\Models\Traits\HasIconFile;
use App\Models\Traits\HasTags;
use App\Service\Cache\CacheServiceInterface;
use Eloquent;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Override;

/**
 * @property int         $id
 * @property string      $public_key
 * @property string|null $vanity_key
 * @property string      $name
 * @property string      $description
 * @property string      $invite_code
 *
 * @property Carbon $updated_at
 * @property Carbon $created_at
 *
 * @property EloquentCollection<int, TeamUser>          $teamUsers
 * @property EloquentCollection<int, User>              $members
 * @property EloquentCollection<int, DungeonRoute>      $dungeonRoutes
 * @property EloquentCollection<int, TeamLineup>        $lineups
 * @property EloquentCollection<int, TeamAssignedRoute> $assignedRoutes
 *
 * @mixin Eloquent
 */
class Team extends Model
{
    use HasIconFile;
    use GeneratesPublicKey;
    use HasTags;

    /**
     * Keys a team may not claim as its vanity key, because a static route of the same name matches first.
     */
    public const RESERVED_VANITY_KEYS = [
        'invite',
        'new',
    ];

    protected $visible = [
        'name',
        'description',
        'public_key',
    ];

    /**
     * A team has no icon until one is uploaded, and icon_file_id has no database default.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'icon_file_id' => -1,
    ];

    protected $fillable = [
        'public_key',
        'vanity_key',
        'name',
        'description',
        'invite_code',
    ];

    protected $with = ['iconFile'];

    #[Override]
    public function getRouteKey(): string
    {
        return $this->vanity_key ?? sprintf('%s-%s', $this->public_key, Str::slug($this->name));
    }

    #[Override]
    public function resolveRouteBinding($value, $field = null): ?static
    {
        if ($field !== null) {
            /** @var static|null */
            return parent::resolveRouteBinding($value, $field);
        }

        $team = $this->where('vanity_key', $value)->first();

        if ($team === null) {
            // The name is only there to make the URL readable, the public key in front of it identifies the team
            $publicKey = explode('-', (string)$value, 2)[0];

            $team = $this->where('public_key', $publicKey)->first();
        }

        /** @var static|null */
        return $team;
    }

    /**
     * @return HasMany<TeamUser, $this>
     */
    public function teamUsers(): HasMany
    {
        return $this->hasMany(TeamUser::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'team_users');
    }

    /**
     * @return HasMany<DungeonRoute, $this>
     */
    public function dungeonRoutes(): HasMany
    {
        return $this->hasMany(DungeonRoute::class);
    }

    /**
     * @return HasMany<TeamLineup, $this>
     */
    public function lineups(): HasMany
    {
        return $this->hasMany(TeamLineup::class);
    }

    /**
     * Every assigned route, those the members cannot open at the moment included. TeamAssignedRouteServiceInterface
     * answers which route to run.
     *
     * @return HasMany<TeamAssignedRoute, $this>
     */
    public function assignedRoutes(): HasMany
    {
        return $this->hasMany(TeamAssignedRoute::class);
    }

    /**
     * Get the amount of routes that are visible for everyone in the team
     */
    public function getVisibleRouteCount(): int
    {
        return $this->dungeonRoutes()->whereIn('published_state_id', PublishedState::whereIn('key', [
            PublishedState::TEAM,
            PublishedState::WORLD,
            PublishedState::WORLD_WITH_LINK,
        ])->get()->pluck('id'))->count();
    }

    /**
     * Checks if a user can add a route to this team: a collaborator or higher. Being a site admin is
     * deliberately not enough - their own routes do not belong on a team they are not part of.
     */
    public function canAddRoute(User $user): bool
    {
        return $this->hasUserRoleOrHigher($user, TeamUserRole::Collaborator);
    }

    /**
     * Checks if a user can remove any member's route from this team: a moderator or higher, or a site admin.
     */
    public function canRemoveAnyRoute(User $user): bool
    {
        return $user->hasRole(Role::ROLE_ADMIN) || $this->hasUserRoleOrHigher($user, TeamUserRole::Moderator);
    }

    /**
     * Checks if a user can remove the routes they wrote themselves from this team: any member, whatever their
     * role. A member demoted below collaborator may still hold routes they added earlier.
     */
    public function canRemoveOwnRoute(User $user): bool
    {
        return $this->hasUserRoleOrHigher($user, TeamUserRole::Member);
    }

    /**
     * Checks if a user can remove a specific route from this team: any route for those who may remove any
     * route, otherwise only a route they wrote themselves.
     */
    public function canRemoveRoute(User $user, DungeonRoute $dungeonRoute): bool
    {
        return $this->canRemoveAnyRoute($user) ||
            ($dungeonRoute->author_id === $user->id && $this->canRemoveOwnRoute($user));
    }

    /**
     * Checks if a user can create, rename, recolour and delete this team's tags: a moderator or higher, or a site
     * admin. Putting an existing tag on a route, or taking it off, only takes the right to edit that route.
     */
    public function canManageTags(User $user): bool
    {
        return $user->hasRole(Role::ROLE_ADMIN) || $this->hasUserRoleOrHigher($user, TeamUserRole::Moderator);
    }

    /**
     * Adds a route to this Team.
     *
     * @param  DungeonRoute $dungeonRoute The route to add.
     * @return bool         True if successful, false if not (already assigned, or the save failed).
     */
    public function addRoute(DungeonRoute $dungeonRoute): bool
    {
        $result = false;
        // Not set
        if ($dungeonRoute->team_id === null) {
            $dungeonRoute->team_id = $this->id;
            // Joining a team is not an edit of the route
            $result = DungeonRoute::withoutTimestamps(static fn(): bool => $dungeonRoute->save());
        }

        return $result;
    }

    /**
     * Removes a route from this Team.
     *
     * @param  DungeonRoute $dungeonRoute The route to remove.
     * @return bool         True if successful, false if not (already removed, for example).
     */
    public function removeRoute(DungeonRoute $dungeonRoute): bool
    {
        $result = false;
        // Set already
        if ($dungeonRoute->team_id !== null) {
            // Delete all existing team tags from this route
            $dungeonRoute->tags(TagCategory::ALL[TagCategory::DUNGEON_ROUTE_TEAM])->delete();

            $dungeonRoute->team_id = null;
            // A route published to the team it just left can be seen by nobody at all - no
            // membership check can be satisfied when there is no team to be a member of
            if ($dungeonRoute->published_state_id === PublishedState::ALL[PublishedState::TEAM]) {
                $dungeonRoute->published_state_id = PublishedState::ALL[PublishedState::UNPUBLISHED];
            }
            DungeonRoute::withoutTimestamps(static fn(): bool => $dungeonRoute->save());
            $result = true;
        }

        return $result;
    }

    /**
     * Get the role of a user in this team, or false if the user does not exist in this team.
     *
     * @param  User              $user
     * @return TeamUserRole|null
     */
    public function getUserRole(User $user): ?TeamUserRole
    {
        /** @var TeamUser|null $teamUser */
        $teamUser = $this->teamUsers()->where('user_id', $user->id)->first();

        return $teamUser?->role;
    }

    /**
     * Get the roles that a user may assign to other users in this team.
     *
     * @param  User               $user       The user attempting to change roles.
     * @param  User               $targetUser The user that is targeted for a role change.
     * @return list<TeamUserRole> Highest rank first.
     */
    public function getAssignableRoles(User $user, User $targetUser): array
    {
        $userRole       = $this->getUserRole($user);
        $targetUserRole = $this->getUserRole($targetUser);
        $result         = [];

        if ($targetUserRole !== null && $user->hasRole(Role::ROLE_ADMIN)) {
            return array_values(array_filter(
                TeamUserRole::casesByRankDescending(),
                fn(TeamUserRole $role): bool => $this->canSiteAdminChangeRole($targetUser, $targetUserRole, $role),
            ));
        }

        // If both users have a valid role (should always be the case)
        if ($userRole !== null && $targetUserRole !== null) {
            // For now, admins cannot be demoted to anything else
            if ($targetUserRole !== TeamUserRole::Admin) {
                // If the current user is a moderator or admin, and (if user is admin or the current user outranks the other user)
                if ($userRole->isAtLeast(TeamUserRole::Moderator) && ($userRole === TeamUserRole::Admin || $userRole->outranks($targetUserRole))) {
                    // All roles that exist, starting by the role the user currently has
                    $result = array_values(array_filter(
                        TeamUserRole::casesByRankDescending(),
                        static fn(TeamUserRole $role): bool => $userRole->isAtLeast($role),
                    ));
                }
            }
        }

        return $result;
    }

    /**
     * Checks if a specific user may change the role of another user into a specific other role.
     *
     * @param  User         $user
     * @param  User         $targetUser
     * @param  TeamUserRole $role
     * @return bool
     */
    public function canChangeRole(User $user, User $targetUser, TeamUserRole $role): bool
    {
        $result = false;

        $userRole       = $this->getUserRole($user);
        $targetUserRole = $this->getUserRole($targetUser);

        if ($targetUserRole !== null && $user->hasRole(Role::ROLE_ADMIN)) {
            $result = $this->canSiteAdminChangeRole($targetUser, $targetUserRole, $role);
        } elseif ($userRole !== null && $targetUserRole !== null) {
            // User has a bigger role, and then only up to where the current user is (no promotions past their own
            // rank) the person, and only users who are currently a moderator or admin may change roles
            $result = $userRole->outranks($targetUserRole) && $userRole->isAtLeast($role) && $userRole->isAtLeast(TeamUserRole::Moderator);
        }

        return $result;
    }

    /**
     * Changes the role of a user in this team.
     *
     * @param User         $user The user of which the role should be changed.
     * @param TeamUserRole $role The new role of the user.
     */
    public function changeRole(User $user, TeamUserRole $role): void
    {
        /** @var TeamUser|null $teamUser */
        $teamUser = $this->teamUsers()->where('user_id', $user->id)->first();
        // Only when user is part of the team
        if ($teamUser !== null) {
            // Update the role with the new one
            $teamUser->role = $role;
            $teamUser->save();
        }
    }

    /**
     * Gets if a user is an admin and may perform admin actions.
     *
     * @param User $user
     */
    public function isUserAdmin(User $user): bool
    {
        $userRole = $this->getUserRole($user);

        return $userRole === TeamUserRole::Admin;
    }

    /**
     * Checks if the user is a collaborator or higher.
     *
     * @param  User $user
     * @return bool True if the user is, false if not.
     */
    public function isUserCollaborator(User $user): bool
    {
        $userRole = $this->getUserRole($user);

        return $userRole !== null && $userRole !== TeamUserRole::Member;
    }

    /**
     * Gets if a user is a moderator and may perform moderation actions.
     *
     * @param User $user
     */
    public function isUserModerator(User $user): bool
    {
        $userRole = $this->getUserRole($user);

        return $userRole === TeamUserRole::Moderator || $userRole === TeamUserRole::Admin;
    }

    /**
     * The members who may perform moderation actions, admins first.
     *
     * @return EloquentCollection<int, User>
     */
    public function getModerators(): EloquentCollection
    {
        return $this->members()
            ->wherePivotIn('role', [TeamUserRole::Admin->value, TeamUserRole::Moderator->value])
            ->orderByRaw('team_users.role = ? DESC', [TeamUserRole::Admin->value])
            ->orderBy('team_users.id')
            ->get();
    }

    /**
     * Checks if a user is a member of this team or not.
     *
     * @param  User|null $user
     * @return bool
     */
    public function isUserMember(?User $user): bool
    {
        return $user !== null && $this->members()->where('user_id', $user->id)->exists();
    }

    /**
     * Checks if a user can remove another user from the team. Site admins may remove any member.
     *
     * @param User $targetUser The user that's to be removed.
     */
    public function canRemoveMember(User $user, User $targetUser): bool
    {
        $result = false;

        $userRole       = $this->getUserRole($user);
        $targetUserRole = $this->getUserRole($targetUser);

        if ($targetUserRole !== null && $user->hasRole(Role::ROLE_ADMIN)) {
            $result = true;
        } elseif ($userRole !== null && $targetUserRole !== null) {
            // Be admin, or moderator that's removing normal users
            $result = $userRole === TeamUserRole::Admin ||
                ($userRole === TeamUserRole::Moderator && $userRole->outranks($targetUserRole)) ||
                $user->id === $targetUser->id;
        }

        return $result;
    }

    /**
     * Removes a member from this Team.
     *
     * @param  User $member The user to remove.
     * @return bool True if successful, false if not (already removed, for example).
     */
    public function removeMember(User $member): bool
    {
        $result = false;
        // Only if the user could be found..
        if ($this->isUserMember($member)) {
            try {
                // If the user has a ad-free giveaway, see if we need to revoke it because they got removed from this team
                if ($member->patreonAdFreeGiveaway !== null && $this->members->contains('id', $member->patreonAdFreeGiveaway->giver_user_id)) {
                    $member->patreonAdFreeGiveaway->delete();
                }

                // Unassigning the routes and dropping their tags has to be all-or-nothing: this used
                // to be a single UPDATE, and the catch below swallows failures, so without a
                // transaction a throw partway through would leave the tags permanently deleted
                // while the routes stayed on the team - a state nothing else can repair
                $result = DB::transaction(function () use ($member): bool {
                    // Resolve the routes before unassigning them - once team_id is nulled they can
                    // no longer be found by this query
                    $dungeonRouteIds = $this->dungeonRoutes()
                        ->where('team_id', $this->id)
                        ->where('author_id', $member->id)
                        ->pluck('dungeon_routes.id')
                        ->toArray();

                    self::unpublishTeamPublishedRoutes($dungeonRouteIds);

                    // Leaving a team is not an edit of the route
                    DungeonRoute::withoutTimestamps(static fn() => DungeonRoute::whereIn('id', $dungeonRouteIds)->update(['team_id' => null]));

                    // A route leaving the team loses that team's tags with it, the same way
                    // removeRoute() drops them. The update() above bypasses model events, so
                    // nothing else cleans these up and they would be stranded on a route that is no
                    // longer part of this team. Scoped to this team's own tags so a tag belonging
                    // to a different team is left alone.
                    Tag::where('tag_category_id', TagCategory::ALL[TagCategory::DUNGEON_ROUTE_TEAM])
                        ->where('context_class', self::class)
                        ->where('context_id', $this->id)
                        ->whereIn('model_id', $dungeonRouteIds)
                        ->delete();

                    // The update() above bypasses DungeonRoute::updated as well
                    $this->assignedRoutes()->whereIn('dungeon_route_id', $dungeonRouteIds)->delete();

                    $removed = (bool)TeamUser::where('team_id', $this->id)->where('user_id', $member->id)->delete();

                    // After the membership, whose row lock a moderator saving a lineup with this member holds
                    TeamLineupSlot::query()
                        ->where('user_id', $member->id)
                        ->whereIn('team_lineup_id', $this->lineups()->select('id'))
                        ->update(['user_id' => null]);

                    return $removed;
                });
            } catch (Exception) {
                logger()->error('Unable to remove member from team', [
                    'team' => $this,
                    'user' => $member,
                ]);
            }
        }

        return $result;
    }

    /**
     * Adds a member to this team.
     *
     * @param User         $user
     * @param TeamUserRole $role
     */
    public function addMember(User $user, TeamUserRole $role): void
    {
        // Prevent duplicate member listings
        if (!$this->isUserMember($user)) {
            TeamUser::create([
                'team_id' => $this->id,
                'user_id' => $user->id,
                'role'    => $role,
            ]);
        }
    }

    /**
     * Get the new owner of this team should a user decide to delete their account.
     *
     * @return User|null Null returned if there was no change in owner.
     *
     * @throws Exception
     */
    public function getNewAdminUponAdminAccountDeletion(User $user): ?User
    {
        if ($this->getUserRole($user) !== TeamUserRole::Admin) {
            throw new Exception(
                sprintf(
                    'User %d is not an admin itself - cannot fetch new admin for team %d!',
                    $user->id,
                    $this->id,
                ),
            );
        }

        /** @var TeamUser|null $newOwner */
        $newOwner = $this->teamUsers->where('user_id', '!=', $user->id)
            ->sortByDesc(static fn(TeamUser $teamUser): int => $teamUser->role->rank())
            ->first();

        return $newOwner?->user;
    }

    /**
     * @return Team|null Gets the team assigned to Raider.IO
     */
    public static function getRaiderIOTeam(): ?Team
    {
        /** @var CacheServiceInterface $cacheService */
        $cacheService = App::make(CacheServiceInterface::class);

        return $cacheService->remember(
            'raider_io_team',
            static fn() => Team::where('id', config('keystoneguru.raider_io.team_id'))->first(),
            config('keystoneguru.cache.raider_io_team.ttl'),
        );
    }

    /**
     * Gets all tags available for routes in this team, including tag definitions not yet applied
     * to any route.
     *
     * @return EloquentCollection<int, Tag>
     */
    public function getAvailableTags(): EloquentCollection
    {
        return Tag::where('tag_category_id', TagCategory::ALL[TagCategory::DUNGEON_ROUTE_TEAM])
            ->where('context_class', self::class)
            ->where('context_id', $this->id)
            ->where(function (Builder $query) {
                $query->whereNull('model_id')
                    ->orWhereIn('model_id', $this->dungeonRoutes->pluck('id'));
            })
            ->get();
    }

    /**
     * A site admin may give any member any role, except that the team's last admin cannot be demoted:
     * that would leave the team without an admin of its own.
     */
    private function canSiteAdminChangeRole(User $targetUser, TeamUserRole $targetUserRole, TeamUserRole $role): bool
    {
        if ($targetUserRole !== TeamUserRole::Admin || $role === TeamUserRole::Admin) {
            return true;
        }

        return $this->teamUsers()
            ->where('role', TeamUserRole::Admin->value)
            ->where('user_id', '!=', $targetUser->id)
            ->exists();
    }

    private function hasUserRoleOrHigher(User $user, TeamUserRole $role): bool
    {
        return $this->getUserRole($user)?->isAtLeast($role) === true;
    }

    /**
     * Reverts routes that were published to a team back to unpublished, for routes that are about to
     * leave that team. A team-published route without a team satisfies no membership check, which
     * leaves it invisible to everyone - its own author included.
     *
     * @param  array<int, int> $dungeonRouteIds
     * @return void
     */
    private static function unpublishTeamPublishedRoutes(array $dungeonRouteIds): void
    {
        DungeonRoute::withoutTimestamps(static fn() => DungeonRoute::whereIn('id', $dungeonRouteIds)
            ->where('published_state_id', PublishedState::ALL[PublishedState::TEAM])
            ->update(['published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED]]));
    }

    #[Override]
    protected static function boot(): void
    {
        parent::boot();

        // Delete team properly if it gets deleted
        static::deleting(static function (Team $team) {
            // Delete icons
            $team->iconFile?->delete();
            // Remove any ad-free giveaways if the giver was part of this team
            $team->loadMissing('members.patreonAdFreeGiveaway');
            foreach ($team->members->filter(fn(User $member) => $member->patreonAdFreeGiveaway !== null) as $teamMember) {
                /** @var User $teamMember */
                // If the giver of the patreon ad-free giveaway was part of this team
                if ($team->members->contains('id', $teamMember->patreonAdFreeGiveaway?->giver_user_id)) {
                    // The team connection no longer exists, and this user LOSES their ad-free giveaway connection
                    $teamMember->patreonAdFreeGiveaway?->delete();
                }
            }
            // Delete this team's tags by context rather than by the routes it currently holds: a
            // route that an earlier removeMember() unassigned is no longer in dungeonRoutes, so
            // filtering on that left its tag behind pointing at a team row about to disappear
            Tag::where('tag_category_id', TagCategory::ALL[TagCategory::DUNGEON_ROUTE_TEAM])
                ->where('context_class', self::class)
                ->where('context_id', $team->id)
                ->delete();
            // Remove all users associated with this team
            TeamUser::where('team_id', $team->id)->delete();
            // Unassign all routes from this team
            $dungeonRouteIds = DungeonRoute::where('team_id', $team->id)->pluck('id')->toArray();

            self::unpublishTeamPublishedRoutes($dungeonRouteIds);

            DungeonRoute::withoutTimestamps(static fn() => DungeonRoute::whereIn('id', $dungeonRouteIds)->update(['team_id' => null]));
        });

        // Once the row is gone rather than in deleting(): a moderator changing these holds the team's row lock, so what
        // they wrote is there to be deleted by now
        static::deleted(static function (Team $team): void {
            TeamAssignedRoute::query()->where('team_id', $team->id)->delete();
            TeamLineupSlot::query()->whereIn('team_lineup_id', $team->lineups()->select('id'))->delete();
            TeamLineup::query()->where('team_id', $team->id)->delete();
        });
    }
}
